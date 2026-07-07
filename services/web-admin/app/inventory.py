import clickhouse_connect
from pydantic import BaseModel, Field

from app.config import Settings
from app.models import DeviceOnboardingRequest


class DeviceListItem(BaseModel):
    host_name: str
    visible_name: str
    mgmt_address: str
    snmp_port: int
    snmp_version: str
    vendor: str
    model: str
    device_type: str
    role: str
    site: str
    pop: str
    zabbix_host_id: int
    onboarding_status: str
    error_text: str
    last_seen: str


class DeviceConfigSnapshot(BaseModel):
    host_name: str = ""
    visible_name: str = ""
    mgmt_address: str = ""
    snmp_port: int = 161
    snmp_version: str = "2c"
    sys_name: str = ""
    sys_descr: str = ""
    sys_object_id: str = ""
    device_version: str = ""
    vendor: str = ""
    model: str = ""
    device_type: str = "network"
    role: str = ""
    site: str = ""
    pop: str = ""
    zabbix_host_id: int = 0
    zabbix_groups: list[str] = Field(default_factory=list)
    zabbix_templates: list[str] = Field(default_factory=list)
    template_suggestions: list[str] = Field(default_factory=list)
    tags: dict[str, str] = Field(default_factory=dict)


class ClickHouseInventoryWriter:
    def __init__(self, settings: Settings) -> None:
        self.client = clickhouse_connect.get_client(
            host=settings.clickhouse_host,
            port=settings.clickhouse_port,
            username=settings.clickhouse_user,
            password=settings.clickhouse_password,
            database=settings.clickhouse_database,
        )

    def record_onboarding(
        self,
        device: DeviceOnboardingRequest,
        zabbix_host_id: int,
        status: str,
        error_text: str,
        created_by: str,
    ) -> None:
        self.client.insert(
            "device_onboarding",
            [[
                device.host_name,
                device.display_name,
                device.mgmt_address,
                device.snmp_port,
                device.snmp_version.value,
                device.vendor,
                device.model,
                device.device_type,
                device.role,
                device.site,
                device.pop,
                zabbix_host_id,
                device.zabbix_groups,
                device.zabbix_templates,
                status,
                error_text,
                created_by,
                device.tags,
            ]],
            column_names=[
                "host_name",
                "visible_name",
                "mgmt_address",
                "snmp_port",
                "snmp_version",
                "vendor",
                "model",
                "device_type",
                "role",
                "site",
                "pop",
                "zabbix_host_id",
                "zabbix_groups",
                "zabbix_templates",
                "onboarding_status",
                "error_text",
                "created_by",
                "tags",
            ],
        )
        self.record_config_snapshot(device, zabbix_host_id, device.zabbix_templates, status, error_text, created_by)

    def record_config_snapshot(
        self,
        device: DeviceOnboardingRequest,
        zabbix_host_id: int,
        template_suggestions: list[str],
        status: str,
        error_text: str,
        updated_by: str,
    ) -> None:
        self.client.insert(
            "device_config_snapshots",
            [[
                device.host_name,
                device.display_name,
                device.mgmt_address,
                device.snmp_port,
                device.snmp_version.value,
                device.sys_name,
                device.sys_descr,
                device.sys_object_id,
                device.device_version,
                device.vendor,
                device.model,
                device.device_type,
                device.role,
                device.site,
                device.pop,
                zabbix_host_id,
                device.zabbix_groups,
                device.zabbix_templates,
                template_suggestions,
                status,
                error_text,
                updated_by,
                device.tags,
            ]],
            column_names=[
                "host_name",
                "visible_name",
                "mgmt_address",
                "snmp_port",
                "snmp_version",
                "sys_name",
                "sys_descr",
                "sys_object_id",
                "device_version",
                "vendor",
                "model",
                "device_type",
                "role",
                "site",
                "pop",
                "zabbix_host_id",
                "zabbix_groups",
                "zabbix_templates",
                "template_suggestions",
                "config_status",
                "error_text",
                "updated_by",
                "tags",
            ],
        )

    def list_devices(self, limit: int = 250) -> list[DeviceListItem]:
        result = self.client.query(
            """
            SELECT
                host_name,
                argMax(visible_name, ts) AS visible_name,
                argMax(mgmt_address, ts) AS mgmt_address,
                argMax(snmp_port, ts) AS snmp_port,
                argMax(snmp_version, ts) AS snmp_version,
                argMax(vendor, ts) AS vendor,
                argMax(model, ts) AS model,
                argMax(device_type, ts) AS device_type,
                argMax(role, ts) AS role,
                argMax(site, ts) AS site,
                argMax(pop, ts) AS pop,
                argMax(zabbix_host_id, ts) AS zabbix_host_id,
                argMax(onboarding_status, ts) AS onboarding_status,
                argMax(error_text, ts) AS error_text,
                max(ts) AS last_seen
            FROM device_onboarding
            GROUP BY host_name
            ORDER BY last_seen DESC
            LIMIT {limit:UInt32}
            """,
            parameters={"limit": limit},
        )
        return [
            DeviceListItem(
                host_name=row[0],
                visible_name=row[1],
                mgmt_address=row[2],
                snmp_port=row[3],
                snmp_version=row[4],
                vendor=row[5],
                model=row[6],
                device_type=row[7],
                role=row[8],
                site=row[9],
                pop=row[10],
                zabbix_host_id=row[11],
                onboarding_status=row[12],
                error_text=row[13],
                last_seen=str(row[14]),
            )
            for row in result.result_rows
        ]

    def get_device_config(self, host_name: str) -> DeviceConfigSnapshot | None:
        result = self.client.query(
            """
            SELECT
                host_name,
                visible_name,
                mgmt_address,
                snmp_port,
                snmp_version,
                sys_name,
                sys_descr,
                sys_object_id,
                device_version,
                vendor,
                model,
                device_type,
                role,
                site,
                pop,
                zabbix_host_id,
                zabbix_groups,
                zabbix_templates,
                template_suggestions,
                tags
            FROM device_config_snapshots
            WHERE host_name = {host_name:String}
            ORDER BY ts DESC
            LIMIT 1
            """,
            parameters={"host_name": host_name},
        )
        if not result.result_rows:
            return self._get_device_config_from_onboarding(host_name)
        row = result.result_rows[0]
        return DeviceConfigSnapshot(
            host_name=row[0],
            visible_name=row[1],
            mgmt_address=row[2],
            snmp_port=row[3],
            snmp_version=row[4],
            sys_name=row[5],
            sys_descr=row[6],
            sys_object_id=row[7],
            device_version=row[8],
            vendor=row[9],
            model=row[10],
            device_type=row[11],
            role=row[12],
            site=row[13],
            pop=row[14],
            zabbix_host_id=row[15],
            zabbix_groups=row[16],
            zabbix_templates=row[17],
            template_suggestions=row[18],
            tags=row[19],
        )

    def delete_device(self, host_name: str) -> None:
        self.client.command(
            "ALTER TABLE device_onboarding DELETE WHERE host_name = {host_name:String}",
            parameters={"host_name": host_name},
        )
        self.client.command(
            "ALTER TABLE device_config_snapshots DELETE WHERE host_name = {host_name:String}",
            parameters={"host_name": host_name},
        )

    def _get_device_config_from_onboarding(self, host_name: str) -> DeviceConfigSnapshot | None:
        result = self.client.query(
            """
            SELECT
                host_name,
                visible_name,
                mgmt_address,
                snmp_port,
                snmp_version,
                vendor,
                model,
                device_type,
                role,
                site,
                pop,
                zabbix_host_id,
                zabbix_groups,
                zabbix_templates,
                tags
            FROM device_onboarding
            WHERE host_name = {host_name:String}
            ORDER BY ts DESC
            LIMIT 1
            """,
            parameters={"host_name": host_name},
        )
        if not result.result_rows:
            return None
        row = result.result_rows[0]
        return DeviceConfigSnapshot(
            host_name=row[0],
            visible_name=row[1],
            mgmt_address=row[2],
            snmp_port=row[3],
            snmp_version=row[4],
            vendor=row[5],
            model=row[6],
            device_type=row[7],
            role=row[8],
            site=row[9],
            pop=row[10],
            zabbix_host_id=row[11],
            zabbix_groups=row[12],
            zabbix_templates=row[13],
            tags=row[14],
        )

    # ── MTR Destinations ──────────────────────────────────────────────────

    def add_mtr_destination(self, target: str, description: str) -> None:
        self.client.insert(
            "mtr_destinations",
            [[target, description, True]],
            column_names=["target", "description", "enabled"],
        )

    def list_mtr_destinations(self) -> list[dict]:
        result = self.client.query(
            """
            SELECT target, description, enabled, created_at
            FROM mtr_destinations
            FINAL
            ORDER BY created_at DESC
            """
        )
        return [
            {
                "target": row[0],
                "description": row[1],
                "enabled": row[2],
                "created_at": str(row[3]),
            }
            for row in result.result_rows
        ]

    def delete_mtr_destination(self, target: str) -> None:
        self.client.command(
            "ALTER TABLE mtr_destinations DELETE WHERE target = {target:String}",
            parameters={"target": target},
        )


def get_inventory_writer(settings: Settings) -> ClickHouseInventoryWriter:
    return ClickHouseInventoryWriter(settings)
