from typing import Any

import httpx

from app.config import Settings
from app.models import DeviceOnboardingRequest, SnmpProbeResult, SnmpV3SecurityLevel, SnmpVersion


SNMP_INTERFACE_TYPE = 2
SNMP_BULK_ENABLED = 1

SNMP_AUTH_PROTOCOLS = {
    "MD5": 0,
    "SHA1": 1,
    "SHA224": 2,
    "SHA256": 3,
    "SHA384": 4,
    "SHA512": 5,
}

SNMP_PRIV_PROTOCOLS = {
    "DES": 0,
    "AES128": 1,
    "AES192": 2,
    "AES256": 3,
    "AES192C": 4,
    "AES256C": 5,
}

SNMP_SECURITY_LEVELS = {
    SnmpV3SecurityLevel.no_auth_no_priv: 0,
    SnmpV3SecurityLevel.auth_no_priv: 1,
    SnmpV3SecurityLevel.auth_priv: 2,
}


class ZabbixApiError(RuntimeError):
    pass


class ZabbixClient:
    def __init__(self, settings: Settings) -> None:
        self.settings = settings
        self.auth_token: str | None = settings.zabbix_api_token or None
        self.request_id = 0

    def call(self, method: str, params: dict[str, Any] | list[Any] | None = None) -> Any:
        self.request_id += 1
        payload: dict[str, Any] = {
            "jsonrpc": "2.0",
            "method": method,
            "params": params or {},
            "id": self.request_id,
        }
        headers = {"Content-Type": "application/json-rpc"}
        if self.auth_token and method != "user.login":
            headers["Authorization"] = f"Bearer {self.auth_token}"

        response = httpx.post(
            self.settings.zabbix_api_url,
            json=payload,
            headers=headers,
            timeout=self.settings.zabbix_request_timeout_seconds,
        )
        response.raise_for_status()
        body = response.json()
        if "error" in body:
            error = body["error"]
            raise ZabbixApiError(f"Zabbix API {method} failed: {error.get('message')}: {error.get('data')}")
        return body.get("result")

    def login(self) -> None:
        if self.auth_token:
            return
        result = self.call(
            "user.login",
            {
                "username": self.settings.zabbix_username,
                "password": self.settings.zabbix_password,
            },
        )
        self.auth_token = str(result)

    def ensure_host_groups(self, group_names: list[str]) -> list[dict[str, str]]:
        self.login()
        existing = self.call(
            "hostgroup.get",
            {
                "output": ["groupid", "name"],
                "filter": {"name": group_names},
            },
        )
        groups_by_name = {group["name"]: group for group in existing}
        missing_names = [name for name in group_names if name not in groups_by_name]
        for name in missing_names:
            created = self.call("hostgroup.create", {"name": name})
            groupid = created["groupids"][0]
            groups_by_name[name] = {"groupid": groupid, "name": name}
        return [{"groupid": groups_by_name[name]["groupid"]} for name in group_names]

    def get_templates(self, template_names: list[str]) -> list[dict[str, str]]:
        self.login()
        if not template_names:
            return []
        templates = self.call(
            "template.get",
            {
                "output": ["templateid", "host"],
                "filter": {"host": template_names},
            },
        )
        templates_by_name = {template["host"]: template for template in templates}
        missing = [name for name in template_names if name not in templates_by_name]
        if missing:
            raise ZabbixApiError("Missing Zabbix template(s): " + ", ".join(missing))
        return [{"templateid": templates_by_name[name]["templateid"]} for name in template_names]

    def list_templates(self, search: str = "", limit: int = 250) -> list[str]:
        self.login()
        params: dict[str, Any] = {
            "output": ["templateid", "host", "name"],
            "sortfield": "host",
            "limit": limit,
        }
        if search:
            params["search"] = {"host": search, "name": search}
            params["searchByAny"] = True
        templates = self.call("template.get", params)
        names = []
        for template in templates:
            names.append(template.get("host") or template.get("name"))
        return [name for name in names if name]

    def suggest_templates(self, probe: SnmpProbeResult, limit: int = 12) -> list[str]:
        terms = [probe.vendor, probe.model, probe.device_type, probe.role]
        found: list[str] = []
        for term in terms:
            if not term:
                continue
            for name in self.list_templates(term, limit=25):
                if name not in found:
                    found.append(name)
                if len(found) >= limit:
                    return found
        return found

    def get_host_by_name(self, host_name: str) -> dict[str, Any] | None:
        self.login()
        hosts = self.call(
            "host.get",
            {
                "output": ["hostid", "host", "name"],
                "filter": {"host": [host_name]},
                "selectInterfaces": ["interfaceid", "type"],
            },
        )
        return hosts[0] if hosts else None

    def delete_host(self, host_id: str) -> None:
        self.login()
        self.call("host.delete", [host_id])

    def create_host(self, device: DeviceOnboardingRequest) -> str:
        self.login()
        existing = self.get_host_by_name(device.host_name)
        if existing:
            return self.update_host(device, str(existing["hostid"]), existing.get("interfaces", []))

        groups = self.ensure_host_groups(device.zabbix_groups)
        templates = self.get_templates(device.zabbix_templates)
        params: dict[str, Any] = {
            "host": device.host_name,
            "name": device.display_name,
            "groups": groups,
            "interfaces": [self._build_snmp_interface(device)],
            "inventory_mode": 0,
            "inventory": self._build_inventory(device),
            "tags": [{"tag": key, "value": value} for key, value in device.tags.items()],
        }
        if templates:
            params["templates"] = templates
        result = self.call("host.create", params)
        return str(result["hostids"][0])

    def update_host(self, device: DeviceOnboardingRequest, host_id: str, interfaces: list[dict[str, Any]] | None = None) -> str:
        self.login()
        groups = self.ensure_host_groups(device.zabbix_groups)
        templates = self.get_templates(device.zabbix_templates)
        params: dict[str, Any] = {
            "hostid": host_id,
            "host": device.host_name,
            "name": device.display_name,
            "groups": groups,
            "inventory_mode": 0,
            "inventory": self._build_inventory(device),
            "tags": [{"tag": key, "value": value} for key, value in device.tags.items()],
        }
        if templates:
            params["templates"] = templates
        self.call("host.update", params)

        snmp_interface = None
        for interface in interfaces or []:
            if str(interface.get("type")) == str(SNMP_INTERFACE_TYPE):
                snmp_interface = interface
                break
        new_interface = self._build_snmp_interface(device)
        if snmp_interface:
            new_interface["interfaceid"] = snmp_interface["interfaceid"]
            self.call("hostinterface.update", new_interface)
        else:
            new_interface["hostid"] = host_id
            self.call("hostinterface.create", new_interface)
        return host_id

    def _build_snmp_interface(self, device: DeviceOnboardingRequest) -> dict[str, Any]:
        interface: dict[str, Any] = {
            "type": SNMP_INTERFACE_TYPE,
            "main": 1,
            "useip": 1 if device.is_ip_address else 0,
            "ip": device.mgmt_address if device.is_ip_address else "",
            "dns": "" if device.is_ip_address else device.mgmt_address,
            "port": str(device.snmp_port),
            "details": self._build_snmp_details(device),
        }
        return interface

    def _build_inventory(self, device: DeviceOnboardingRequest) -> dict[str, str]:
        inventory = {
            "name": device.sys_name or device.display_name,
            "type": device.device_type,
            "vendor": device.vendor,
            "model": device.model,
            "software_full": device.device_version,
            "notes": device.sys_descr,
            "oob_ip": device.mgmt_address if device.is_ip_address else "",
            "site_notes": device.site,
        }
        return {key: value for key, value in inventory.items() if value}

    def _build_snmp_details(self, device: DeviceOnboardingRequest) -> dict[str, Any]:
        if device.snmp_version == SnmpVersion.v1:
            return {"version": 1, "bulk": 0, "community": device.snmp_community}
        if device.snmp_version == SnmpVersion.v2c:
            return {"version": 2, "bulk": SNMP_BULK_ENABLED, "community": device.snmp_community}

        details: dict[str, Any] = {
            "version": 3,
            "bulk": SNMP_BULK_ENABLED,
            "securityname": device.snmpv3_security_name,
            "securitylevel": SNMP_SECURITY_LEVELS[device.snmpv3_security_level],
            "contextname": device.snmpv3_context_name,
        }
        if device.snmpv3_security_level in {SnmpV3SecurityLevel.auth_no_priv, SnmpV3SecurityLevel.auth_priv}:
            details["authprotocol"] = SNMP_AUTH_PROTOCOLS.get(device.snmpv3_auth_protocol.upper(), 3)
            details["authpassphrase"] = device.snmpv3_auth_passphrase
        if device.snmpv3_security_level == SnmpV3SecurityLevel.auth_priv:
            details["privprotocol"] = SNMP_PRIV_PROTOCOLS.get(device.snmpv3_priv_protocol.upper(), 1)
            details["privpassphrase"] = device.snmpv3_priv_passphrase
        return details


def get_zabbix_client(settings: Settings) -> ZabbixClient:
    return ZabbixClient(settings)
