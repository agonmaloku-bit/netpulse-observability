"""GPON ONU Optical Signal Collector.

Polls Huawei OLTs via SNMP to collect per-ONU optical DDM data
and writes it to ClickHouse gpon_ont_status table.
"""

import logging
import os
import time

from app.collector import collect_olt
from app.writer import insert_rows

logging.basicConfig(
    level=os.getenv("LOG_LEVEL", "INFO").upper(),
    format="%(asctime)s %(levelname)s %(name)s: %(message)s",
)
log = logging.getLogger("gpon-collector")

POLL_INTERVAL = int(os.getenv("GPON_POLL_INTERVAL", "300"))

CH_HOST = os.getenv("CLICKHOUSE_HOST", "clickhouse")
CH_PORT = os.getenv("CLICKHOUSE_PORT", "8123")
CH_DB = os.getenv("CLICKHOUSE_DATABASE", "monitoring")
CH_USER = os.getenv("CLICKHOUSE_USER", "default")
CH_PASS = os.getenv("CLICKHOUSE_PASSWORD", "")


def load_olts():
    """Build OLT list from environment variables.

    Supports GPON_OLT_<n>_HOST / _COMMUNITY / _SITE / _NAME patterns
    or a single GPON_OLT_HOST / GPON_SNMP_COMMUNITY shorthand.
    """
    olts = []

    # Single-OLT shorthand
    host = os.getenv("GPON_OLT_HOST")
    if host:
        olts.append({
            "host": host,
            "community": os.getenv("GPON_SNMP_COMMUNITY", "public"),
            "site": os.getenv("GPON_OLT_SITE", "default"),
            "name": os.getenv("GPON_OLT_NAME", host),
        })

    # Multi-OLT: GPON_OLT_1_HOST, GPON_OLT_1_COMMUNITY, …
    idx = 1
    while True:
        h = os.getenv(f"GPON_OLT_{idx}_HOST")
        if not h:
            break
        olts.append({
            "host": h,
            "community": os.getenv(f"GPON_OLT_{idx}_COMMUNITY", "public"),
            "site": os.getenv(f"GPON_OLT_{idx}_SITE", "default"),
            "name": os.getenv(f"GPON_OLT_{idx}_NAME", h),
        })
        idx += 1

    return olts


def main():
    olts = load_olts()
    if not olts:
        log.error("No OLTs configured. Set GPON_OLT_HOST or GPON_OLT_1_HOST env vars.")
        return

    log.info("GPON collector starting – %d OLT(s), poll every %ds", len(olts), POLL_INTERVAL)
    ch_url = f"http://{CH_HOST}:{CH_PORT}"

    while True:
        for olt in olts:
            try:
                rows = collect_olt(olt)
                if rows:
                    insert_rows(ch_url, CH_DB, CH_USER, CH_PASS, rows)
                    log.info("OLT %s: inserted %d ONU rows", olt["name"], len(rows))
                else:
                    log.warning("OLT %s: no data collected", olt["name"])
            except Exception:
                log.exception("OLT %s: collection failed", olt["name"])

        log.debug("Sleeping %ds", POLL_INTERVAL)
        time.sleep(POLL_INTERVAL)


if __name__ == "__main__":
    main()
