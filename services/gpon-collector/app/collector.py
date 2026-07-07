"""SNMP collection for Huawei GPON OLTs."""

import logging
import re
import subprocess
from datetime import datetime, timezone

log = logging.getLogger("gpon-collector.snmp")

# Huawei GPON OIDs
OID_ONT_RX   = "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4"   # ONU RX power (0.01 dBm)
OID_ONT_TX   = "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.3"   # ONU TX power (0.01 dBm)
OID_OLT_RX   = "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6"   # OLT RX from ONU (offset 10000, /100)
OID_ONT_SN   = "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3"   # ONU serial number
OID_ONT_DESC = "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.9"   # ONU description
OID_ONT_STATUS = "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15" # Run status (1=online,2=offline)

# Huawei ifIndex base for GPON interfaces
IFINDEX_BASE = 0xFA000000  # 4194304000

INVALID_VALUE = 2147483647  # 0x7FFFFFFF – ONU offline / no DDM data

# Pattern: iso.3.6.1.4.1.2011.6.128.1.1.2.51.1.X.IFINDEX.ONUID = TYPE: VALUE
_RE_SNMP = re.compile(
    r"^iso\.[\d.]+\.(\d+)\.(\d+)\s+=\s+\w+:\s+(.+)$"
)


def _snmpwalk(host: str, community: str, oid: str) -> list[tuple[str, str, str]]:
    """Run snmpbulkwalk and return list of (ifindex, onuid, value) tuples."""
    try:
        result = subprocess.run(
            [
                "snmpwalk", "-v2c", "-c", community,
                "-Oqn",  # quick-print, numeric OIDs
                "-t", "5",  # 5 second timeout per request
                "-r", "1",  # 1 retry
                host, oid,
            ],
            capture_output=True, text=True, timeout=900,
        )
    except subprocess.TimeoutExpired:
        log.error("SNMP walk timed out for %s OID %s", host, oid)
        return []

    if result.returncode != 0 and not result.stdout:
        log.error("SNMP walk failed for %s OID %s: %s", host, oid, result.stderr.strip())
        return []

    entries = []
    oid_prefix = "." + oid + "."
    for line in result.stdout.splitlines():
        line = line.strip()
        if not line:
            continue
        # Format: .1.3.6.1...51.1.4.IFINDEX.ONUID VALUE
        parts = line.split(None, 1)
        if len(parts) != 2:
            continue
        oid_part, value = parts
        # Strip the OID prefix to get ifIndex.onuId
        if oid_prefix not in oid_part:
            continue
        suffix = oid_part.split(oid_prefix, 1)[1]
        idx_parts = suffix.split(".", 1)
        if len(idx_parts) != 2:
            continue
        entries.append((idx_parts[0], idx_parts[1], value.strip('"')))

    return entries


def decode_ifindex(ifindex: int) -> tuple[int, int, int]:
    """Decode Huawei GPON ifIndex to (frame, slot, port)."""
    remainder = ifindex - IFINDEX_BASE
    slot = remainder // 8192
    port = (remainder % 8192) // 256
    frame = 0
    return frame, slot, port


def parse_sn(raw: str) -> str:
    """Parse ONU serial number from SNMP hex-string to readable format."""
    raw = raw.strip().strip('"')
    # Sometimes returned as hex-string like "48 57 54 43 12 34 56 78"
    hex_bytes = raw.split()
    if len(hex_bytes) >= 8 and all(len(b) == 2 for b in hex_bytes[:8]):
        vendor = bytes.fromhex("".join(hex_bytes[:4])).decode("ascii", errors="replace")
        serial = "".join(hex_bytes[4:8]).upper()
        return f"{vendor}{serial}"
    return raw


def collect_olt(olt: dict) -> list[dict]:
    """Collect per-ONU optical data from a single OLT."""
    host = olt["host"]
    community = olt["community"]
    site = olt["site"]
    olt_name = olt["name"]
    ts = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S.%f")[:-3]

    log.info("Collecting OLT %s (%s)", olt_name, host)

    # Walk all DDM OIDs
    ont_rx_raw = _snmpwalk(host, community, OID_ONT_RX)
    ont_tx_raw = _snmpwalk(host, community, OID_ONT_TX)
    olt_rx_raw = _snmpwalk(host, community, OID_OLT_RX)
    sn_raw = _snmpwalk(host, community, OID_ONT_SN)
    desc_raw = _snmpwalk(host, community, OID_ONT_DESC)
    status_raw = _snmpwalk(host, community, OID_ONT_STATUS)

    log.info("OLT %s: got %d ONT RX, %d ONT TX, %d OLT RX, %d SN, %d desc, %d status entries",
             olt_name, len(ont_rx_raw), len(ont_tx_raw), len(olt_rx_raw),
             len(sn_raw), len(desc_raw), len(status_raw))

    # Build lookup dicts keyed by (ifindex, onuid)
    def to_dict(entries):
        return {(e[0], e[1]): e[2] for e in entries}

    ont_tx_map = to_dict(ont_tx_raw)
    olt_rx_map = to_dict(olt_rx_raw)
    sn_map = to_dict(sn_raw)
    desc_map = to_dict(desc_raw)
    status_map = to_dict(status_raw)

    rows = []
    for ifindex_str, onuid_str, rx_val_str in ont_rx_raw:
        try:
            ifindex = int(ifindex_str)
            onuid = int(onuid_str)
            rx_val = int(rx_val_str)
        except (ValueError, TypeError):
            continue

        # Skip invalid / offline entries
        if rx_val == INVALID_VALUE:
            continue

        key = (ifindex_str, onuid_str)
        frame, slot, port = decode_ifindex(ifindex)

        # ONU RX power: raw / 100.0
        ont_rx_dbm = rx_val / 100.0

        # ONU TX power: raw / 100.0
        ont_tx_dbm = None
        tx_raw = ont_tx_map.get(key)
        if tx_raw is not None:
            try:
                tx_int = int(tx_raw)
                if tx_int != INVALID_VALUE:
                    ont_tx_dbm = tx_int / 100.0
            except (ValueError, TypeError):
                pass

        # OLT RX from ONU: (raw - 10000) / 100.0
        olt_rx_dbm = None
        oltrx_raw = olt_rx_map.get(key)
        if oltrx_raw is not None:
            try:
                oltrx_int = int(oltrx_raw)
                if oltrx_int != INVALID_VALUE:
                    olt_rx_dbm = (oltrx_int - 10000) / 100.0
            except (ValueError, TypeError):
                pass

        # ONU serial number
        sn = sn_map.get(key, "")
        if sn:
            sn = parse_sn(sn)

        # Description
        desc = desc_map.get(key, "")

        # Status: 1=online, 2=offline
        status_val = status_map.get(key, "1")
        try:
            status_code = int(status_val)
        except (ValueError, TypeError):
            status_code = 0
        status = "online" if status_code == 1 else "offline"

        rows.append({
            "ts": ts,
            "olt_name": olt_name,
            "site": site,
            "frame": frame,
            "slot": slot,
            "pon": port,
            "ont_id": onuid,
            "ont_index": f"{frame}/{slot}/{port}/{onuid}",
            "ont_serial": sn,
            "ont_description": desc,
            "status": status,
            "distance_m": 0,
            "ont_rx_power_dbm": ont_rx_dbm,
            "ont_tx_power_dbm": ont_tx_dbm,
            "olt_rx_power_dbm": olt_rx_dbm,
            "last_down_cause": "",
            "uptime_sec": 0,
            "raw_status_code": status_code,
            "raw_json": "",
        })

    return rows
