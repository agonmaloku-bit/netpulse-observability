from fastapi.testclient import TestClient

from app.config import Settings, get_settings
from app.inventory import DeviceConfigSnapshot, DeviceListItem
from app.main import app, inventory_writer_dependency, snmp_probe_dependency, zabbix_client_dependency
from app.models import DeviceOnboardingRequest, SnmpProbeResult
from app.zabbix import ZabbixClient


class FakeZabbixClient:
    def __init__(self) -> None:
        self.devices = []
        self.templates = ["Template Net Huawei SNMP", "Template Module ICMP Ping", "Template Net Cisco SNMP"]

    def create_host(self, device):
        self.devices.append(device)
        return "12345"

    def list_templates(self, search="", limit=250):
        templates = self.templates
        if search:
            templates = [template for template in templates if search.lower() in template.lower()]
        return templates[:limit]

    def suggest_templates(self, probe, limit=12):
        terms = [probe.vendor, probe.model, probe.device_type, probe.role]
        suggestions = []
        for term in terms:
            if not term:
                continue
            for template in self.list_templates(term):
                if template not in suggestions:
                    suggestions.append(template)
        if not suggestions:
            suggestions.append("Template Module ICMP Ping")
        return suggestions[:limit]


class FakeSnmpProbeClient:
    def probe(self, request):
        return SnmpProbeResult(
            sys_name="olt-01",
            sys_descr="Huawei MA5800 software version V100R020",
            sys_object_id="1.3.6.1.4.1.2011.2.6.7",
            vendor="Huawei",
            model="MA5800",
            device_version="V100R020",
            device_type="olt",
            role="huawei_olt",
        )


class FailingZabbixClient(FakeZabbixClient):
    def create_host(self, device):
        raise RuntimeError('Zabbix API host.create failed: Invalid params.: Cannot inherit items with key "icmpping" of both selected templates')


class FakeInventoryWriter:
    def __init__(self) -> None:
        self.records = []
        self.devices = []
        self.config = None
        self.config_by_host = {}

    def record_onboarding(self, device, zabbix_host_id, status, error_text, created_by):
        self.records.append((device, zabbix_host_id, status, error_text, created_by))

    def list_devices(self, limit=250):
        return self.devices[:limit]

    def get_device_config(self, host_name):
        if host_name in self.config_by_host:
            return self.config_by_host[host_name]
        return self.config


def override_settings() -> Settings:
    return Settings(WEB_ADMIN_USERNAME="admin", WEB_ADMIN_PASSWORD="secret")


def make_client(fake_zabbix=None, fake_inventory=None) -> TestClient:
    fake_zabbix = fake_zabbix or FakeZabbixClient()
    fake_inventory = fake_inventory or FakeInventoryWriter()
    app.dependency_overrides[get_settings] = override_settings
    app.dependency_overrides[zabbix_client_dependency] = lambda: fake_zabbix
    app.dependency_overrides[inventory_writer_dependency] = lambda: fake_inventory
    app.dependency_overrides[snmp_probe_dependency] = lambda: FakeSnmpProbeClient()
    return TestClient(app)


def teardown_function() -> None:
    app.dependency_overrides.clear()


def auth() -> tuple[str, str]:
    return ("admin", "secret")


def test_health_is_public() -> None:
    client = make_client()

    response = client.get("/health")

    assert response.status_code == 200
    assert response.json() == {"status": "ok"}


def test_index_requires_auth() -> None:
    client = make_client()

    response = client.get("/")

    assert response.status_code == 401


def test_index_shows_grafana_link() -> None:
    client = make_client()

    response = client.get("/", auth=auth())

    assert response.status_code == 200
    assert "Grafana" in response.text
    assert "ims.ictility.com" in response.text


def test_device_form_includes_snmp_toggle_script() -> None:
    client = make_client()

    response = client.get("/devices/new", auth=auth())

    assert response.status_code == 200
    assert "data-snmp-version" in response.text
    assert "/static/device-form.js" in response.text
    assert "Probe Device" in response.text


def test_probe_device_renders_config_with_template_suggestions() -> None:
    client = make_client()

    response = client.post(
        "/devices/probe",
        auth=auth(),
        data={
            "mgmt_address": "192.0.2.20",
            "snmp_port": "161",
            "snmp_version": "2c",
            "snmp_community": "private-test",
        },
    )

    assert response.status_code == 200
    assert "Configure Device" in response.text
    assert "olt-01" in response.text
    assert "Huawei MA5800 software version V100R020" in response.text
    assert "Template Net Huawei SNMP" in response.text
    assert 'value=""' in response.text


def test_device_list_shows_onboarded_devices() -> None:
    fake_inventory = FakeInventoryWriter()
    fake_inventory.devices = [
        DeviceListItem(
            host_name="router-01",
            visible_name="Core Router 01",
            mgmt_address="192.0.2.10",
            snmp_port=161,
            snmp_version="2c",
            vendor="Cisco",
            model="ASR9K",
            device_type="router",
            role="core_router",
            site="Prishtina",
            pop="POP-1",
            zabbix_host_id=12345,
            onboarding_status="created",
            error_text="",
            last_seen="2026-06-17 13:30:00",
        )
    ]
    client = make_client(fake_inventory=fake_inventory)

    response = client.get("/devices", auth=auth())

    assert response.status_code == 200
    assert "Core Router 01" in response.text
    assert "192.0.2.10:161" in response.text
    assert "12345" in response.text
    assert "/devices/router-01/edit" in response.text


def test_edit_device_renders_saved_configuration() -> None:
    fake_inventory = FakeInventoryWriter()
    fake_inventory.config = DeviceConfigSnapshot(
        host_name="olt-01",
        visible_name="OLT 01",
        mgmt_address="192.0.2.20",
        snmp_version="2c",
        sys_name="olt-01",
        sys_descr="Huawei MA5800 software version V100R020",
        sys_object_id="1.3.6.1.4.1.2011.2.6.7",
        vendor="Huawei",
        model="MA5800",
        device_version="V100R020",
        device_type="olt",
        role="huawei_olt",
        zabbix_host_id=12345,
        zabbix_groups=["Huawei OLTs"],
        zabbix_templates=["Template Net Huawei SNMP"],
        template_suggestions=["Template Net Huawei SNMP"],
        tags={"vendor": "Huawei"},
    )
    client = make_client(fake_inventory=fake_inventory)

    response = client.get("/devices/olt-01/edit", auth=auth())

    assert response.status_code == 200
    assert "Edit Device" in response.text
    assert "Huawei MA5800 software version V100R020" in response.text
    assert "Template Net Huawei SNMP" in response.text


def test_edit_device_renders_older_onboarding_configuration() -> None:
    fake_inventory = FakeInventoryWriter()
    fake_inventory.config_by_host["router-01"] = DeviceConfigSnapshot(
        host_name="router-01",
        visible_name="Core Router 01",
        mgmt_address="192.0.2.10",
        snmp_version="2c",
        vendor="Cisco",
        model="ASR1001",
        device_type="router",
        role="core_router",
        zabbix_groups=["Core Routers"],
        zabbix_templates=["Template Net Cisco SNMP"],
    )
    client = make_client(fake_inventory=fake_inventory)

    response = client.get("/devices/router-01/edit", auth=auth())

    assert response.status_code == 200
    assert "Core Router 01" in response.text
    assert "Template Net Cisco SNMP" in response.text


def test_create_snmpv2_device() -> None:
    fake_zabbix = FakeZabbixClient()
    fake_inventory = FakeInventoryWriter()
    client = make_client(fake_zabbix, fake_inventory)

    response = client.post(
        "/devices",
        auth=auth(),
        data={
            "host_name": "router-01",
            "visible_name": "Core Router 01",
            "mgmt_address": "192.0.2.10",
            "snmp_port": "161",
            "snmp_version": "2c",
            "snmp_community": "private-test",
            "vendor": "Cisco",
            "model": "ASR9K",
            "device_type": "router",
            "role": "core_router",
            "site": "Prishtina",
            "pop": "POP-1",
            "zabbix_groups": "Core Routers, ISP Network",
            "zabbix_templates": "Template Net Cisco SNMP",
            "tags": "service=internet",
        },
    )

    assert response.status_code == 200
    assert "Created Zabbix host router-01" in response.text
    assert fake_zabbix.devices[0].snmp_community == "private-test"
    assert fake_inventory.records[0][1] == 12345
    assert fake_inventory.records[0][2] == "created"


def test_create_device_requires_snmp_community_for_v2c() -> None:
    client = make_client()

    response = client.post(
        "/devices",
        auth=auth(),
        data={
            "host_name": "switch-01",
            "mgmt_address": "switch-01.example.net",
            "snmp_version": "2c",
        },
    )

    assert response.status_code == 422
    assert "SNMP community is required" in response.text


def test_zabbix_template_conflict_renders_inline_error() -> None:
    fake_inventory = FakeInventoryWriter()
    client = make_client(FailingZabbixClient(), fake_inventory)

    response = client.post(
        "/devices",
        auth=auth(),
        data={
            "host_name": "router-01",
            "visible_name": "Core Router 01",
            "mgmt_address": "192.0.2.10",
            "snmp_port": "161",
            "snmp_version": "2c",
            "snmp_community": "private-test",
            "zabbix_groups": "Core Routers",
            "zabbix_templates": "Cisco Catalyst 3750V2-24FS by SNMP, Cisco Catalyst 3750V2-24PS by SNMP",
        },
    )

    assert response.status_code == 200
    assert "Cannot inherit items with key" in response.text
    assert fake_inventory.records[0][2] == "failed"


def test_create_snmpv3_device() -> None:
    fake_zabbix = FakeZabbixClient()
    client = make_client(fake_zabbix, FakeInventoryWriter())

    response = client.post(
        "/devices",
        auth=auth(),
        data={
            "host_name": "olt-01",
            "mgmt_address": "olt-01.example.net",
            "snmp_version": "3",
            "snmpv3_security_name": "zabbix-snmp",
            "snmpv3_security_level": "authPriv",
            "snmpv3_auth_protocol": "SHA256",
            "snmpv3_auth_passphrase": "authpass",
            "snmpv3_priv_protocol": "AES128",
            "snmpv3_priv_passphrase": "privpass",
            "vendor": "Huawei",
            "device_type": "olt",
            "role": "huawei_olt",
            "zabbix_groups": "Huawei OLTs",
        },
    )

    assert response.status_code == 200
    assert fake_zabbix.devices[0].snmpv3_security_name == "zabbix-snmp"
    assert fake_zabbix.devices[0].zabbix_groups == ["Huawei OLTs"]


def test_zabbix_snmpv2_interface_details() -> None:
    zabbix = ZabbixClient(override_settings())
    device = DeviceOnboardingRequest(
        host_name="router-01",
        mgmt_address="192.0.2.10",
        snmp_version="2c",
        snmp_community="community",
    )

    interface = zabbix._build_snmp_interface(device)

    assert interface["type"] == 2
    assert interface["useip"] == 1
    assert interface["details"] == {"version": 2, "bulk": 1, "community": "community"}


def test_zabbix_snmpv3_authpriv_interface_details() -> None:
    zabbix = ZabbixClient(override_settings())
    device = DeviceOnboardingRequest(
        host_name="olt-01",
        mgmt_address="olt-01.example.net",
        snmp_version="3",
        snmpv3_security_name="zabbix-snmp",
        snmpv3_security_level="authPriv",
        snmpv3_auth_protocol="SHA256",
        snmpv3_auth_passphrase="authpass",
        snmpv3_priv_protocol="AES128",
        snmpv3_priv_passphrase="privpass",
    )

    interface = zabbix._build_snmp_interface(device)

    assert interface["useip"] == 0
    assert interface["dns"] == "olt-01.example.net"
    assert interface["details"]["version"] == 3
    assert interface["details"]["securityname"] == "zabbix-snmp"
    assert interface["details"]["securitylevel"] == 2
    assert interface["details"]["authprotocol"] == 3
    assert interface["details"]["privprotocol"] == 1


def test_zabbix_inventory_includes_probe_metadata() -> None:
    zabbix = ZabbixClient(override_settings())
    device = DeviceOnboardingRequest(
        host_name="olt-01",
        visible_name="OLT 01",
        mgmt_address="192.0.2.20",
        snmp_version="2c",
        snmp_community="community",
        sys_name="olt-01",
        sys_descr="Huawei MA5800 software version V100R020",
        sys_object_id="1.3.6.1.4.1.2011.2.6.7",
        vendor="Huawei",
        model="MA5800",
        device_version="V100R020",
        device_type="olt",
    )

    inventory = zabbix._build_inventory(device)

    assert inventory["name"] == "olt-01"
    assert inventory["vendor"] == "Huawei"
    assert inventory["model"] == "MA5800"
    assert inventory["software_full"] == "V100R020"
