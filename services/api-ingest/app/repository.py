import json
from typing import Protocol

import clickhouse_connect

from app.config import Settings
from app.models import CustomEventRequest, GponOntStatusRequest, MtrRunRequest, SyntheticResultRequest


class IngestRepository(Protocol):
    def insert_mtr_run(self, payload: MtrRunRequest) -> tuple[int, int]: ...

    def insert_synthetic_result(self, payload: SyntheticResultRequest) -> int: ...

    def insert_gpon_ont_status(self, payload: GponOntStatusRequest) -> int: ...

    def insert_custom_event(self, payload: CustomEventRequest) -> int: ...


class ClickHouseIngestRepository:
    def __init__(self, settings: Settings) -> None:
        self.client = clickhouse_connect.get_client(
            host=settings.clickhouse_host,
            port=settings.clickhouse_port,
            username=settings.clickhouse_user,
            password=settings.clickhouse_password,
            database=settings.clickhouse_database,
        )

    def insert_mtr_run(self, payload: MtrRunRequest) -> tuple[int, int]:
        raw_json = json.dumps(payload.raw, separators=(",", ":"), sort_keys=True)
        self.client.insert(
            "mtr_runs",
            [[
                payload.timestamp,
                payload.agent_id,
                payload.agent_location,
                payload.agent_public_ip,
                payload.target,
                payload.target_name,
                payload.target_group,
                payload.protocol,
                payload.packets_sent,
                payload.final_loss_pct,
                payload.final_avg_rtt_ms,
                payload.final_min_rtt_ms,
                payload.final_max_rtt_ms,
                payload.final_stdev_ms,
                payload.hop_count,
                payload.path_hash,
                payload.status,
                raw_json,
            ]],
            column_names=[
                "ts",
                "agent_id",
                "agent_location",
                "agent_public_ip",
                "target",
                "target_name",
                "target_group",
                "protocol",
                "packets_sent",
                "final_loss_pct",
                "final_avg_rtt_ms",
                "final_min_rtt_ms",
                "final_max_rtt_ms",
                "final_stdev_ms",
                "hop_count",
                "path_hash",
                "status",
                "raw_json",
            ],
        )

        hop_rows = [
            [
                payload.timestamp,
                payload.agent_id,
                payload.target,
                payload.target_name,
                payload.protocol,
                hop.hop_index,
                hop.hop_ip,
                hop.hop_name,
                hop.loss_pct,
                hop.sent,
                hop.last_rtt_ms,
                hop.avg_rtt_ms,
                hop.best_rtt_ms,
                hop.worst_rtt_ms,
                hop.stdev_ms,
            ]
            for hop in payload.hops
        ]
        if hop_rows:
            self.client.insert(
                "mtr_hops",
                hop_rows,
                column_names=[
                    "ts",
                    "agent_id",
                    "target",
                    "target_name",
                    "protocol",
                    "hop_index",
                    "hop_ip",
                    "hop_name",
                    "loss_pct",
                    "sent",
                    "last_rtt_ms",
                    "avg_rtt_ms",
                    "best_rtt_ms",
                    "worst_rtt_ms",
                    "stdev_ms",
                ],
            )

        return 1, len(hop_rows)

    def insert_synthetic_result(self, payload: SyntheticResultRequest) -> int:
        self.client.insert(
            "synthetic_results",
            [[
                payload.timestamp,
                payload.agent_id,
                payload.agent_location,
                payload.test_type,
                payload.target,
                payload.target_name,
                payload.status,
                payload.latency_ms,
                payload.dns_ms,
                payload.connect_ms,
                payload.tls_ms,
                payload.first_byte_ms,
                payload.total_ms,
                payload.bytes_transferred,
                payload.throughput_mbps,
                payload.http_status,
                payload.error_text,
                json.dumps(payload.raw, separators=(",", ":"), sort_keys=True),
            ]],
            column_names=[
                "ts",
                "agent_id",
                "agent_location",
                "test_type",
                "target",
                "target_name",
                "status",
                "latency_ms",
                "dns_ms",
                "connect_ms",
                "tls_ms",
                "first_byte_ms",
                "total_ms",
                "bytes_transferred",
                "throughput_mbps",
                "http_status",
                "error_text",
                "raw_json",
            ],
        )
        return 1

    def insert_gpon_ont_status(self, payload: GponOntStatusRequest) -> int:
        rows = [
            [
                payload.timestamp,
                payload.olt_name,
                payload.site,
                ont.frame,
                ont.slot,
                ont.pon,
                ont.ont_id,
                ont.ont_index,
                ont.ont_serial,
                ont.ont_description,
                ont.status,
                ont.distance_m,
                ont.ont_rx_power_dbm,
                ont.ont_tx_power_dbm,
                ont.olt_rx_power_dbm,
                ont.last_down_cause,
                ont.uptime_sec,
                ont.raw_status_code,
                json.dumps(ont.raw, separators=(",", ":"), sort_keys=True),
            ]
            for ont in payload.onts
        ]
        self.client.insert(
            "gpon_ont_status",
            rows,
            column_names=[
                "ts",
                "olt_name",
                "site",
                "frame",
                "slot",
                "pon",
                "ont_id",
                "ont_index",
                "ont_serial",
                "ont_description",
                "status",
                "distance_m",
                "ont_rx_power_dbm",
                "ont_tx_power_dbm",
                "olt_rx_power_dbm",
                "last_down_cause",
                "uptime_sec",
                "raw_status_code",
                "raw_json",
            ],
        )
        return len(rows)

    def insert_custom_event(self, payload: CustomEventRequest) -> int:
        self.client.insert(
            "events",
            [[
                payload.timestamp,
                payload.event_id,
                payload.source,
                payload.host_name,
                payload.site,
                payload.vendor,
                payload.device_type,
                payload.role,
                payload.severity,
                payload.event_name,
                payload.status,
                payload.problem_id,
                payload.recovery_event_id,
                payload.duration_sec,
                int(payload.acknowledged),
                payload.tags,
            ]],
            column_names=[
                "ts",
                "event_id",
                "source",
                "host_name",
                "site",
                "vendor",
                "device_type",
                "role",
                "severity",
                "event_name",
                "status",
                "problem_id",
                "recovery_event_id",
                "duration_sec",
                "acknowledged",
                "tags",
            ],
        )
        return 1
