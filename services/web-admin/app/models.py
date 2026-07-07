import ipaddress
from enum import Enum

from pydantic import BaseModel, Field, field_validator, model_validator


class SnmpVersion(str, Enum):
    v1 = "1"
    v2c = "2c"
    v3 = "3"


class SnmpV3SecurityLevel(str, Enum):
    no_auth_no_priv = "noAuthNoPriv"
    auth_no_priv = "authNoPriv"
    auth_priv = "authPriv"


class DeviceOnboardingRequest(BaseModel):
    host_name: str = Field(min_length=1, max_length=128)
    visible_name: str = ""
    mgmt_address: str = Field(min_length=1, max_length=255)
    snmp_port: int = Field(default=161, ge=1, le=65535)
    snmp_version: SnmpVersion = SnmpVersion.v2c
    snmp_community: str = ""
    snmpv3_security_name: str = ""
    snmpv3_security_level: SnmpV3SecurityLevel = SnmpV3SecurityLevel.no_auth_no_priv
    snmpv3_auth_protocol: str = "SHA256"
    snmpv3_auth_passphrase: str = ""
    snmpv3_priv_protocol: str = "AES128"
    snmpv3_priv_passphrase: str = ""
    snmpv3_context_name: str = ""
    vendor: str = ""
    model: str = ""
    device_version: str = ""
    sys_name: str = ""
    sys_descr: str = ""
    sys_object_id: str = ""
    device_type: str = "network"
    role: str = ""
    site: str = ""
    pop: str = ""
    zabbix_groups: list[str] = Field(default_factory=list)
    zabbix_templates: list[str] = Field(default_factory=list)
    tags: dict[str, str] = Field(default_factory=dict)

    @field_validator(
        "host_name",
        "visible_name",
        "mgmt_address",
        "vendor",
        "model",
        "device_version",
        "sys_name",
        "sys_descr",
        "sys_object_id",
        "device_type",
        "role",
        "site",
        "pop",
    )
    @classmethod
    def strip_text(cls, value: str) -> str:
        return value.strip()

    @field_validator("zabbix_groups", "zabbix_templates")
    @classmethod
    def strip_lists(cls, value: list[str]) -> list[str]:
        return [item.strip() for item in value if item.strip()]

    @model_validator(mode="after")
    def validate_snmp_credentials(self) -> "DeviceOnboardingRequest":
        if self.snmp_version in {SnmpVersion.v1, SnmpVersion.v2c} and not self.snmp_community:
            raise ValueError("SNMP community is required for SNMPv1/SNMPv2c devices")

        if self.snmp_version == SnmpVersion.v3:
            if not self.snmpv3_security_name:
                raise ValueError("SNMPv3 security name is required")
            if self.snmpv3_security_level in {SnmpV3SecurityLevel.auth_no_priv, SnmpV3SecurityLevel.auth_priv}:
                if not self.snmpv3_auth_passphrase:
                    raise ValueError("SNMPv3 auth passphrase is required for auth security levels")
            if self.snmpv3_security_level == SnmpV3SecurityLevel.auth_priv and not self.snmpv3_priv_passphrase:
                raise ValueError("SNMPv3 privacy passphrase is required for authPriv")

        if not self.zabbix_groups:
            self.zabbix_groups = [self.default_group_name]
        if self.role and "role" not in self.tags:
            self.tags["role"] = self.role
        if self.site and "site" not in self.tags:
            self.tags["site"] = self.site
        if self.vendor and "vendor" not in self.tags:
            self.tags["vendor"] = self.vendor
        if self.model and "model" not in self.tags:
            self.tags["model"] = self.model
        if self.device_version and "version" not in self.tags:
            self.tags["version"] = self.device_version
        return self

    @property
    def display_name(self) -> str:
        return self.visible_name or self.host_name

    @property
    def default_group_name(self) -> str:
        if self.role:
            return self.role.replace("_", " ").title()
        if self.device_type:
            return self.device_type.replace("_", " ").title()
        return "Network Devices"

    @property
    def is_ip_address(self) -> bool:
        try:
            ipaddress.ip_address(self.mgmt_address)
        except ValueError:
            return False
        return True


def split_csv(value: str) -> list[str]:
    return [item.strip() for item in value.split(",") if item.strip()]


def parse_tags(value: str) -> dict[str, str]:
    tags: dict[str, str] = {}
    for item in split_csv(value):
        if "=" not in item:
            continue
        key, tag_value = item.split("=", 1)
        key = key.strip()
        tag_value = tag_value.strip()
        if key and tag_value:
            tags[key] = tag_value
    return tags


class SnmpProbeRequest(BaseModel):
    mgmt_address: str = Field(min_length=1, max_length=255)
    snmp_port: int = Field(default=161, ge=1, le=65535)
    snmp_version: SnmpVersion = SnmpVersion.v2c
    snmp_community: str = ""
    snmpv3_security_name: str = ""
    snmpv3_security_level: SnmpV3SecurityLevel = SnmpV3SecurityLevel.no_auth_no_priv
    snmpv3_auth_protocol: str = "SHA256"
    snmpv3_auth_passphrase: str = ""
    snmpv3_priv_protocol: str = "AES128"
    snmpv3_priv_passphrase: str = ""
    snmpv3_context_name: str = ""

    @model_validator(mode="after")
    def validate_probe_credentials(self) -> "SnmpProbeRequest":
        DeviceOnboardingRequest(
            host_name="probe",
            mgmt_address=self.mgmt_address,
            snmp_port=self.snmp_port,
            snmp_version=self.snmp_version,
            snmp_community=self.snmp_community,
            snmpv3_security_name=self.snmpv3_security_name,
            snmpv3_security_level=self.snmpv3_security_level,
            snmpv3_auth_protocol=self.snmpv3_auth_protocol,
            snmpv3_auth_passphrase=self.snmpv3_auth_passphrase,
            snmpv3_priv_protocol=self.snmpv3_priv_protocol,
            snmpv3_priv_passphrase=self.snmpv3_priv_passphrase,
            snmpv3_context_name=self.snmpv3_context_name,
        )
        return self


class SnmpProbeResult(BaseModel):
    sys_name: str = ""
    sys_descr: str = ""
    sys_object_id: str = ""
    vendor: str = ""
    model: str = ""
    device_version: str = ""
    device_type: str = "network"
    role: str = ""
    suggested_templates: list[str] = Field(default_factory=list)

