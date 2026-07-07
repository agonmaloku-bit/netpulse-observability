import asyncio
import logging
import os
import re
import shutil
import subprocess

from pysnmp.hlapi.asyncio import (
    CommunityData,
    ContextData,
    ObjectIdentity,
    ObjectType,
    SnmpEngine,
    UdpTransportTarget,
    UsmUserData,
    get_cmd,
    usmAesCfb128Protocol,
    usmDESPrivProtocol,
    usmHMACMD5AuthProtocol,
    usmHMACSHAAuthProtocol,
    usmHMAC192SHA256AuthProtocol,
    usmNoAuthProtocol,
    usmNoPrivProtocol,
)

from app.models import SnmpProbeRequest, SnmpProbeResult, SnmpV3SecurityLevel, SnmpVersion


logger = logging.getLogger("netpulse.snmp_probe")

SYS_DESCR_OID = "1.3.6.1.2.1.1.1.0"
SYS_OBJECT_ID_OID = "1.3.6.1.2.1.1.2.0"
SYS_NAME_OID = "1.3.6.1.2.1.1.5.0"

AUTH_PROTOCOLS = {
    "MD5": usmHMACMD5AuthProtocol,
    "SHA1": usmHMACSHAAuthProtocol,
    "SHA256": usmHMAC192SHA256AuthProtocol,
}

PRIV_PROTOCOLS = {
    "DES": usmDESPrivProtocol,
    "AES128": usmAesCfb128Protocol,
}


class SnmpProbeError(RuntimeError):
    pass


class SnmpProbeClient:
    def probe(self, request: SnmpProbeRequest) -> SnmpProbeResult:
        logger.info("SNMP probe starting: target=%s port=%d version=%s", request.mgmt_address, request.snmp_port, request.snmp_version.value)
        oids = [SYS_DESCR_OID, SYS_OBJECT_ID_OID, SYS_NAME_OID]
        if request.snmp_version in {SnmpVersion.v1, SnmpVersion.v2c} and shutil.which("snmpget"):
            values = self._get_oids_net_snmp(request, oids)
        else:
            credentials = self._credentials(request)
            values = self._get_oids(request, credentials, oids)
        logger.info("SNMP probe result: %d OIDs returned for %s", len(values), request.mgmt_address)
        result = SnmpProbeResult(
            sys_descr=values.get(SYS_DESCR_OID, ""),
            sys_object_id=values.get(SYS_OBJECT_ID_OID, ""),
            sys_name=values.get(SYS_NAME_OID, ""),
        )
        return enrich_probe_result(result)

    def _get_oids_net_snmp(self, request: SnmpProbeRequest, oids: list[str]) -> dict[str, str]:
        try:
            logger.info("Trying batch snmpget for %s", request.mgmt_address)
            return self._get_oids_net_snmp_batch(request, oids)
        except SnmpProbeError as exc:
            logger.warning("Batch snmpget failed for %s: %s", request.mgmt_address, exc)

        values = {}
        last_error = None
        for oid in oids:
            try:
                values[oid] = self._get_oid_net_snmp(request, oid)
            except SnmpProbeError as exc:
                logger.warning("Individual snmpget failed for %s OID %s: %s", request.mgmt_address, oid, exc)
                last_error = exc
        if not values and last_error:
            try:
                logger.info("Trying snmpwalk fallback for %s", request.mgmt_address)
                return self._walk_system_oids_net_snmp(request)
            except SnmpProbeError as walk_exc:
                logger.error("All SNMP methods failed for %s: %s", request.mgmt_address, walk_exc)
                raise last_error
        logger.info("Individual snmpget returned %d OIDs for %s", len(values), request.mgmt_address)
        return values

    def _get_oids_net_snmp_batch(self, request: SnmpProbeRequest, oids: list[str]) -> dict[str, str]:
        output = self._run_net_snmp(request, oids, timeout_seconds=6)
        lines = [line for line in output.splitlines() if line.strip()]
        if len(lines) != len(oids):
            raise SnmpProbeError("SNMP probe returned an unexpected system OID response")
        return {oid: clean_net_snmp_value(line) for oid, line in zip(oids, lines)}

    def _get_oid_net_snmp(self, request: SnmpProbeRequest, oid: str) -> str:
        return clean_net_snmp_value(self._run_net_snmp(request, [oid], timeout_seconds=5))

    def _run_net_snmp(self, request: SnmpProbeRequest, oids: list[str], timeout_seconds: int) -> str:
        version = "1" if request.snmp_version == SnmpVersion.v1 else "2c"
        target = self._net_snmp_target(request)
        command = ["snmpget", "-Oqv", "-v", version, "-c", request.snmp_community, "-t", "2", "-r", "1", target, *oids]
        env = os.environ.copy()
        env["MIBS"] = ""
        try:
            result = subprocess.run(command, capture_output=True, text=True, timeout=timeout_seconds, env=env, check=False)
        except subprocess.TimeoutExpired as exc:
            raise SnmpProbeError("SNMP probe timed out before net-snmp returned") from exc
        if result.returncode != 0:
            error_text = (result.stderr or result.stdout or "SNMP probe failed").strip()
            logger.warning("snmpget command failed (rc=%d): %s", result.returncode, error_text)
            raise SnmpProbeError(error_text)
        logger.debug("snmpget raw output: %s", result.stdout[:200])
        return result.stdout

    def _walk_system_oids_net_snmp(self, request: SnmpProbeRequest) -> dict[str, str]:
        version = "1" if request.snmp_version == SnmpVersion.v1 else "2c"
        target = self._net_snmp_target(request)
        command = ["snmpwalk", "-On", "-v", version, "-c", request.snmp_community, "-t", "2", "-r", "1", target, "1.3.6.1.2.1.1"]
        env = os.environ.copy()
        env["MIBS"] = ""
        try:
            result = subprocess.run(command, capture_output=True, text=True, timeout=10, env=env, check=False)
        except subprocess.TimeoutExpired as exc:
            raise SnmpProbeError("SNMP walk timed out before net-snmp returned") from exc
        if result.returncode != 0:
            error_text = (result.stderr or result.stdout or "SNMP walk failed").strip()
            raise SnmpProbeError(error_text)
        values = parse_system_walk_output(result.stdout)
        if not values:
            raise SnmpProbeError("SNMP walk did not return standard system OIDs")
        return values

    def _net_snmp_target(self, request: SnmpProbeRequest) -> str:
        if request.snmp_port == 161:
            return request.mgmt_address
        return f"udp:{request.mgmt_address}:{request.snmp_port}"

    def _credentials(self, request: SnmpProbeRequest):
        if request.snmp_version == SnmpVersion.v1:
            return CommunityData(request.snmp_community, mpModel=0)
        if request.snmp_version == SnmpVersion.v2c:
            return CommunityData(request.snmp_community, mpModel=1)

        auth_protocol = usmNoAuthProtocol
        auth_passphrase = None
        priv_protocol = usmNoPrivProtocol
        priv_passphrase = None
        if request.snmpv3_security_level in {SnmpV3SecurityLevel.auth_no_priv, SnmpV3SecurityLevel.auth_priv}:
            auth_protocol = AUTH_PROTOCOLS.get(request.snmpv3_auth_protocol.upper(), usmHMAC192SHA256AuthProtocol)
            auth_passphrase = request.snmpv3_auth_passphrase
        if request.snmpv3_security_level == SnmpV3SecurityLevel.auth_priv:
            priv_protocol = PRIV_PROTOCOLS.get(request.snmpv3_priv_protocol.upper(), usmAesCfb128Protocol)
            priv_passphrase = request.snmpv3_priv_passphrase
        return UsmUserData(
            request.snmpv3_security_name,
            authKey=auth_passphrase,
            privKey=priv_passphrase,
            authProtocol=auth_protocol,
            privProtocol=priv_protocol,
        )

    def _get_oids(self, request: SnmpProbeRequest, credentials, oids: list[str]) -> dict[str, str]:
        return asyncio.run(self._get_oids_async(request, credentials, oids))

    async def _get_oids_async(self, request: SnmpProbeRequest, credentials, oids: list[str]) -> dict[str, str]:
        values = {}
        last_error = None
        for oid in oids:
            try:
                values.update(await self._get_oid_async(request, credentials, oid))
            except SnmpProbeError as exc:
                last_error = exc
        if not values and last_error:
            raise last_error
        return values

    async def _get_oid_async(self, request: SnmpProbeRequest, credentials, oid: str) -> dict[str, str]:
        transport = await UdpTransportTarget.create((request.mgmt_address, request.snmp_port), timeout=3, retries=1)
        error_indication, error_status, error_index, var_binds = await get_cmd(
            SnmpEngine(),
            credentials,
            transport,
            ContextData(contextName=request.snmpv3_context_name or ""),
            ObjectType(ObjectIdentity(oid)),
        )
        if error_indication:
            raise SnmpProbeError(str(error_indication))
        if error_status:
            raise SnmpProbeError(f"{error_status.prettyPrint()} at {error_index}")
        return {str(name): value.prettyPrint() for name, value in var_binds}


def enrich_probe_result(result: SnmpProbeResult) -> SnmpProbeResult:
    text = f"{result.sys_name} {result.sys_descr} {result.sys_object_id}".lower()
    if "huawei" in text or result.sys_object_id.startswith("1.3.6.1.4.1.2011"):
        result.vendor = "Huawei"
        result.device_type = "olt" if "ma5" in text or "gpon" in text else "network"
        result.role = "huawei_olt" if result.device_type == "olt" else "network"
    elif "cisco" in text or result.sys_object_id.startswith("1.3.6.1.4.1.9"):
        result.vendor = "Cisco"
        result.device_type = "router" if any(word in text for word in ["asr", "ios xr", "ios-xr"]) else "switch"
        result.role = "core_router" if result.device_type == "router" else "switch"

    model_match = re.search(
        r"(?<![A-Za-z0-9])(ASR\s?\d+\w*|Nexus\s?\d+\w*|Catalyst\s?\d+\w*|C\d{4}\w*|MA\d{4}\w*)(?![A-Za-z0-9])",
        f"{result.sys_name} {result.sys_descr}",
        re.IGNORECASE,
    )
    if model_match:
        result.model = model_match.group(1).replace(" ", "")

    version_match = re.search(r"(?:version|software)\s+([\w.()\-]+)", result.sys_descr, re.IGNORECASE)
    if version_match:
        result.device_version = version_match.group(1)
    return result


def clean_net_snmp_value(value: str) -> str:
    value = value.strip()
    if " = " in value:
        value = value.split(" = ", 1)[1]
    if ": " in value:
        value = value.split(": ", 1)[1]
    if len(value) >= 2 and value[0] == '"' and value[-1] == '"':
        value = value[1:-1]
    return value.replace('\\"', '"')


def parse_system_walk_output(output: str) -> dict[str, str]:
    values = {}
    wanted = {
        f".{SYS_DESCR_OID}": SYS_DESCR_OID,
        SYS_DESCR_OID: SYS_DESCR_OID,
        f".{SYS_OBJECT_ID_OID}": SYS_OBJECT_ID_OID,
        SYS_OBJECT_ID_OID: SYS_OBJECT_ID_OID,
        f".{SYS_NAME_OID}": SYS_NAME_OID,
        SYS_NAME_OID: SYS_NAME_OID,
    }
    for line in output.splitlines():
        if " = " not in line:
            continue
        oid, value = line.split(" = ", 1)
        oid = oid.strip()
        if oid in wanted:
            values[wanted[oid]] = clean_net_snmp_value(value)
    return values


def get_snmp_probe_client() -> SnmpProbeClient:
    return SnmpProbeClient()
