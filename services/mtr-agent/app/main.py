"""MTR Agent - Runs MTR traces to configured destinations and stores results in ClickHouse."""

import hashlib
import json
import logging
import os
import socket
import subprocess
import sys
import time
from datetime import datetime, timezone

import clickhouse_connect

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s %(name)s %(levelname)s %(message)s",
)
logger = logging.getLogger("mtr-agent")

# ── Configuration ────────────────────────────────────────────────────────────

CLICKHOUSE_HOST = os.environ.get("CLICKHOUSE_HOST", "clickhouse")
CLICKHOUSE_PORT = int(os.environ.get("CLICKHOUSE_PORT", "8123"))
CLICKHOUSE_DATABASE = os.environ.get("CLICKHOUSE_DATABASE", "monitoring")
CLICKHOUSE_USER = os.environ.get("CLICKHOUSE_USER", "default")
CLICKHOUSE_PASSWORD = os.environ.get("CLICKHOUSE_PASSWORD", "")

AGENT_ID = os.environ.get("AGENT_ID", socket.gethostname())
AGENT_LOCATION = os.environ.get("AGENT_LOCATION", "default")

MTR_INTERVAL = int(os.environ.get("MTR_INTERVAL", "300"))  # seconds between runs
MTR_PACKETS = int(os.environ.get("MTR_PACKETS", "10"))
MTR_TIMEOUT = int(os.environ.get("MTR_TIMEOUT", "60"))  # per-target timeout


def get_client():
    """Create a ClickHouse client."""
    return clickhouse_connect.get_client(
        host=CLICKHOUSE_HOST,
        port=CLICKHOUSE_PORT,
        username=CLICKHOUSE_USER,
        password=CLICKHOUSE_PASSWORD,
        database=CLICKHOUSE_DATABASE,
    )


def get_destinations(client) -> list[dict]:
    """Fetch enabled MTR destinations from ClickHouse."""
    result = client.query(
        "SELECT target, description FROM mtr_destinations FINAL WHERE enabled = true"
    )
    return [{"target": row[0], "description": row[1]} for row in result.result_rows]


def get_public_ip() -> str:
    """Try to determine the agent's public IP."""
    try:
        import httpx
        resp = httpx.get("https://ifconfig.me/ip", timeout=5)
        return resp.text.strip()
    except Exception:
        return ""


def run_mtr(target: str, packets: int = 10, timeout: int = 60) -> dict | None:
    """Run mtr and return parsed output. Tries --json first, falls back to text parsing."""
    # First try JSON mode
    cmd_json = [
        "mtr", "--json", "--report",
        "--report-cycles", str(packets),
        "--no-dns", target,
    ]
    logger.info("Running MTR: %s → %s (%d packets)", AGENT_ID, target, packets)
    try:
        result = subprocess.run(
            cmd_json, capture_output=True, text=True,
            timeout=timeout, check=False,
        )
        if result.returncode == 0 and result.stdout.strip().startswith("{"):
            return json.loads(result.stdout)
    except (subprocess.TimeoutExpired, json.JSONDecodeError):
        pass

    # Fallback: parse text report output
    cmd_text = [
        "mtr", "--report", "--report-wide",
        "--report-cycles", str(packets),
        "--no-dns", target,
    ]
    try:
        result = subprocess.run(
            cmd_text, capture_output=True, text=True,
            timeout=timeout, check=False,
        )
        if result.returncode != 0:
            logger.warning("MTR failed for %s (rc=%d): %s", target, result.returncode, result.stderr[:200])
            return None
        return parse_mtr_text(result.stdout)
    except subprocess.TimeoutExpired:
        logger.warning("MTR timed out for %s after %ds", target, timeout)
        return None


def parse_mtr_text(text: str) -> dict | None:
    """Parse mtr text report output into a dict compatible with JSON format.

    Example line:
      1.|-- 172.18.0.1    0.0%     3    0.1   0.1   0.1   0.1   0.0
    """
    import re
    hubs = []
    for line in text.splitlines():
        # Match: N.|-- IP  Loss%  Snt  Last  Avg  Best  Wrst  StDev
        match = re.match(
            r'\s*(\d+)\.\|--\s+(\S+)\s+([\d.]+)%\s+(\d+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)',
            line,
        )
        if match:
            hubs.append({
                "count": int(match.group(1)) - 1,  # 0-indexed
                "host": match.group(2),
                "Loss%": float(match.group(3)),
                "Snt": int(match.group(4)),
                "Last": float(match.group(5)),
                "Avg": float(match.group(6)),
                "Best": float(match.group(7)),
                "Wrst": float(match.group(8)),
                "StDev": float(match.group(9)),
            })
    if not hubs:
        return None
    return {"report": {"hubs": hubs}}


def compute_path_hash(hops: list[dict]) -> str:
    """Compute a hash of the hop IPs to detect path changes."""
    path_str = "|".join(hop.get("host", "???") for hop in hops)
    return hashlib.sha256(path_str.encode()).hexdigest()[:16]


def parse_and_store(client, target: str, description: str, mtr_data: dict, agent_public_ip: str):
    """Parse MTR JSON and store in ClickHouse."""
    now = datetime.now(timezone.utc)
    report = mtr_data.get("report", {})
    hubs = report.get("hubs", [])

    if not hubs:
        logger.warning("No hops in MTR result for %s", target)
        return

    # Final hop is the destination
    final_hop = hubs[-1]
    final_loss = final_hop.get("Loss%", 0.0)
    final_avg = final_hop.get("Avg", 0.0)
    final_min = final_hop.get("Best", 0.0)
    final_max = final_hop.get("Wrst", 0.0)
    final_stdev = final_hop.get("StDev", 0.0)
    packets_sent = final_hop.get("Snt", MTR_PACKETS)

    path_hash = compute_path_hash(hubs)
    status = "ok" if final_loss < 100 else "unreachable"

    raw_json = json.dumps(mtr_data)

    # Insert into mtr_runs
    client.insert(
        "mtr_runs",
        [[
            now, AGENT_ID, AGENT_LOCATION, agent_public_ip,
            target, description, "",  # target_group
            "ICMP", packets_sent,
            final_loss, final_avg, final_min, final_max, final_stdev,
            len(hubs), path_hash, status, raw_json,
        ]],
        column_names=[
            "ts", "agent_id", "agent_location", "agent_public_ip",
            "target", "target_name", "target_group",
            "protocol", "packets_sent",
            "final_loss_pct", "final_avg_rtt_ms", "final_min_rtt_ms",
            "final_max_rtt_ms", "final_stdev_ms",
            "hop_count", "path_hash", "status", "raw_json",
        ],
    )

    # Insert per-hop data into mtr_hops
    hop_rows = []
    for hub in hubs:
        hop_rows.append([
            now, AGENT_ID, target, description, "ICMP",
            hub.get("count", 0),
            hub.get("host", "???"),
            hub.get("host", "???"),  # hop_name same as hop_ip when --no-dns
            hub.get("Loss%", 0.0),
            hub.get("Snt", 0),
            hub.get("Last", 0.0),
            hub.get("Avg", 0.0),
            hub.get("Best", 0.0),
            hub.get("Wrst", 0.0),
            hub.get("StDev", 0.0),
        ])

    if hop_rows:
        client.insert(
            "mtr_hops",
            hop_rows,
            column_names=[
                "ts", "agent_id", "target", "target_name", "protocol",
                "hop_index", "hop_ip", "hop_name",
                "loss_pct", "sent",
                "last_rtt_ms", "avg_rtt_ms", "best_rtt_ms", "worst_rtt_ms", "stdev_ms",
            ],
        )

    logger.info(
        "Stored MTR result: %s → %s | loss=%.1f%% avg=%.1fms hops=%d path=%s",
        AGENT_ID, target, final_loss, final_avg, len(hubs), path_hash,
    )


def main():
    logger.info("MTR Agent starting: id=%s location=%s interval=%ds packets=%d",
                AGENT_ID, AGENT_LOCATION, MTR_INTERVAL, MTR_PACKETS)

    # Wait for ClickHouse to be ready
    client = None
    for attempt in range(30):
        try:
            client = get_client()
            client.query("SELECT 1")
            logger.info("Connected to ClickHouse at %s:%d", CLICKHOUSE_HOST, CLICKHOUSE_PORT)
            break
        except Exception as exc:
            logger.warning("ClickHouse not ready (attempt %d/30): %s", attempt + 1, exc)
            time.sleep(5)

    if client is None:
        logger.error("Could not connect to ClickHouse after 30 attempts. Exiting.")
        sys.exit(1)

    agent_public_ip = get_public_ip()
    logger.info("Agent public IP: %s", agent_public_ip or "unknown")

    while True:
        try:
            destinations = get_destinations(client)
            if not destinations:
                logger.info("No MTR destinations configured. Sleeping %ds...", MTR_INTERVAL)
                time.sleep(MTR_INTERVAL)
                continue

            logger.info("Running MTR for %d destinations...", len(destinations))
            for dest in destinations:
                target = dest["target"]
                description = dest["description"]
                mtr_data = run_mtr(target, packets=MTR_PACKETS, timeout=MTR_TIMEOUT)
                if mtr_data:
                    try:
                        parse_and_store(client, target, description, mtr_data, agent_public_ip)
                    except Exception as exc:
                        logger.error("Failed to store MTR result for %s: %s", target, exc)
                else:
                    # Store a failed run
                    now = datetime.now(timezone.utc)
                    client.insert(
                        "mtr_runs",
                        [[
                            now, AGENT_ID, AGENT_LOCATION, agent_public_ip,
                            target, description, "",
                            "ICMP", MTR_PACKETS,
                            100.0, 0.0, 0.0, 0.0, 0.0,
                            0, "", "failed", "",
                        ]],
                        column_names=[
                            "ts", "agent_id", "agent_location", "agent_public_ip",
                            "target", "target_name", "target_group",
                            "protocol", "packets_sent",
                            "final_loss_pct", "final_avg_rtt_ms", "final_min_rtt_ms",
                            "final_max_rtt_ms", "final_stdev_ms",
                            "hop_count", "path_hash", "status", "raw_json",
                        ],
                    )

            logger.info("MTR cycle complete. Sleeping %ds...", MTR_INTERVAL)
        except Exception as exc:
            logger.error("MTR cycle error: %s", exc)

        time.sleep(MTR_INTERVAL)


if __name__ == "__main__":
    main()
