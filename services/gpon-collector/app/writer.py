"""ClickHouse writer for GPON ONU optical data."""

import logging

import httpx

log = logging.getLogger("gpon-collector.writer")

INSERT_SQL = """INSERT INTO {db}.gpon_ont_status FORMAT JSONEachRow"""


def insert_rows(ch_url: str, db: str, user: str, password: str, rows: list[dict]):
    """Batch-insert rows into ClickHouse gpon_ont_status via HTTP API."""
    query = INSERT_SQL.format(db=db)
    # Build JSONEachRow body
    import json
    body = "\n".join(json.dumps(r, default=str) for r in rows)

    resp = httpx.post(
        ch_url,
        params={"query": query, "database": db},
        content=body.encode("utf-8"),
        headers={"Content-Type": "application/json"},
        auth=(user, password) if password else None,
        timeout=30.0,
    )

    if resp.status_code != 200:
        log.error("ClickHouse insert failed (%d): %s", resp.status_code, resp.text[:500])
        raise RuntimeError(f"ClickHouse insert failed: {resp.status_code}")

    log.debug("ClickHouse insert OK: %d rows", len(rows))
