import pytest

from app.models import SnmpProbeRequest, SnmpProbeResult
from app.snmp_probe import (
    SYS_DESCR_OID,
    SYS_NAME_OID,
    SYS_OBJECT_ID_OID,
    SnmpProbeClient,
    SnmpProbeError,
    clean_net_snmp_value,
    enrich_probe_result,
    parse_system_walk_output,
)


class FakeProbeClient(SnmpProbeClient):
    def __init__(self, responses):
        self.responses = responses

    async def _get_oid_async(self, request, credentials, oid):
        response = self.responses[oid]
        if isinstance(response, Exception):
            raise response
        return {oid: response}

    def _get_oids_net_snmp(self, request, oids):
        values = {}
        last_error = None
        for oid in oids:
            response = self.responses[oid]
            if isinstance(response, Exception):
                last_error = response
                continue
            values[oid] = response
        if not values and last_error:
            raise last_error
        return values

    def _credentials(self, request):
        return object()


def test_huawei_probe_queries_system_oids_individually() -> None:
    client = FakeProbeClient(
        {
            SYS_DESCR_OID: "Huawei Integrated Access Software",
            SYS_OBJECT_ID_OID: "1.3.6.1.4.1.2011.2.115",
            SYS_NAME_OID: "MA5680T",
        }
    )
    request = SnmpProbeRequest(mgmt_address="172.16.60.40", snmp_version="2c", snmp_community="test")

    result = client.probe(request)

    assert result.sys_name == "MA5680T"
    assert result.sys_descr == "Huawei Integrated Access Software"
    assert result.sys_object_id == "1.3.6.1.4.1.2011.2.115"
    assert result.vendor == "Huawei"
    assert result.device_type == "olt"
    assert result.role == "huawei_olt"


def test_probe_allows_partial_system_oid_response() -> None:
    client = FakeProbeClient(
        {
            SYS_DESCR_OID: "Huawei Integrated Access Software",
            SYS_OBJECT_ID_OID: "1.3.6.1.4.1.2011.2.115",
            SYS_NAME_OID: SnmpProbeError("No SNMP response received before timeout"),
        }
    )
    request = SnmpProbeRequest(mgmt_address="172.16.60.40", snmp_version="2c", snmp_community="test")

    result = client.probe(request)

    assert result.sys_name == ""
    assert result.vendor == "Huawei"


def test_probe_raises_when_all_system_oids_timeout() -> None:
    client = FakeProbeClient(
        {
            SYS_DESCR_OID: SnmpProbeError("No SNMP response received before timeout"),
            SYS_OBJECT_ID_OID: SnmpProbeError("No SNMP response received before timeout"),
            SYS_NAME_OID: SnmpProbeError("No SNMP response received before timeout"),
        }
    )
    request = SnmpProbeRequest(mgmt_address="172.16.60.40", snmp_version="2c", snmp_community="test")

    with pytest.raises(SnmpProbeError):
        client.probe(request)


def test_huawei_ma5680t_detects_as_olt_from_sys_name() -> None:
    result = enrich_probe_result(
        SnmpProbeResult(
            sys_name="MA5680T",
            sys_descr="Huawei Integrated Access Software",
            sys_object_id="1.3.6.1.4.1.2011.2.115",
        )
    )

    assert result.model == "MA5680T"
    assert result.device_type == "olt"
    assert result.role == "huawei_olt"


def test_cisco_c2960s_uses_sys_name_and_platform() -> None:
    result = enrich_probe_result(
        SnmpProbeResult(
            sys_name="SW5_Dino",
            sys_descr="Cisco IOS Software, C2960S Software (C2960S-UNIVERSALK9-M), Version 12.2(55)SE2, RELEASE SOFTWARE (fc1)",
            sys_object_id="1.3.6.1.4.1.9.1.1208",
        )
    )

    assert result.sys_name == "SW5_Dino"
    assert result.vendor == "Cisco"
    assert result.model == "C2960S"
    assert result.device_type == "switch"


def test_cisco_asr_platform_can_come_from_sys_name() -> None:
    result = enrich_probe_result(
        SnmpProbeResult(
            sys_name="ELSATECH_CORE_ASR1K.elsa-tech.net",
            sys_descr="Cisco IOS XE Software",
            sys_object_id="1.3.6.1.4.1.9.1.1041",
        )
    )

    assert result.vendor == "Cisco"
    assert result.model == "ASR1K"
    assert result.device_type == "router"
    assert result.role == "core_router"


def test_probe_timeout_budget_is_cloudflare_safe() -> None:
    source = SnmpProbeClient._get_oid_async.__code__.co_consts

    assert 3 in source
    assert 1 in source


def test_clean_net_snmp_value_unquotes_strings() -> None:
    assert clean_net_snmp_value('"SW5_Dino"\n') == "SW5_Dino"
    assert clean_net_snmp_value('.1.3.6.1.4.1.9.1.1208\n') == ".1.3.6.1.4.1.9.1.1208"


def test_net_snmp_target_uses_bare_host_for_default_port() -> None:
    request = SnmpProbeRequest(mgmt_address="172.16.60.101", snmp_port=161, snmp_version="2c", snmp_community="test")

    assert SnmpProbeClient()._net_snmp_target(request) == "172.16.60.101"


def test_net_snmp_target_uses_udp_prefix_for_custom_port() -> None:
    request = SnmpProbeRequest(mgmt_address="172.16.60.101", snmp_port=1161, snmp_version="2c", snmp_community="test")

    assert SnmpProbeClient()._net_snmp_target(request) == "udp:172.16.60.101:1161"


def test_parse_system_walk_output_from_huawei() -> None:
    output = '''
.1.3.6.1.2.1.1.1.0 = STRING: "Huawei Integrated Access Software"
.1.3.6.1.2.1.1.2.0 = OID: .1.3.6.1.4.1.2011.2.115
.1.3.6.1.2.1.1.5.0 = STRING: "MA5680T"
'''

    values = parse_system_walk_output(output)

    assert values[SYS_DESCR_OID] == "Huawei Integrated Access Software"
    assert values[SYS_OBJECT_ID_OID] == ".1.3.6.1.4.1.2011.2.115"
    assert values[SYS_NAME_OID] == "MA5680T"


def test_parse_system_walk_output_from_cisco() -> None:
    output = '''
.1.3.6.1.2.1.1.1.0 = STRING: "Cisco IOS Software, C2960S Software (C2960S-UNIVERSALK9-M), Version 12.2(55)SE2"
.1.3.6.1.2.1.1.2.0 = OID: .1.3.6.1.4.1.9.1.1208
.1.3.6.1.2.1.1.5.0 = STRING: "SW5_Dino"
'''

    values = parse_system_walk_output(output)

    assert values[SYS_DESCR_OID].startswith("Cisco IOS Software")
    assert values[SYS_OBJECT_ID_OID] == ".1.3.6.1.4.1.9.1.1208"
    assert values[SYS_NAME_OID] == "SW5_Dino"
