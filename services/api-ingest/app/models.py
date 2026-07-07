from datetime import datetime
from typing import Any, Literal

from pydantic import BaseModel, Field, field_validator


JsonObject = dict[str, Any]


class MtrHop(BaseModel):
    hop_index: int = Field(ge=1, le=255)
    hop_ip: str = ""
    hop_name: str = ""
    loss_pct: float = Field(ge=0)
    sent: int = Field(ge=0, le=65535)
    last_rtt_ms: float = Field(ge=0)
    avg_rtt_ms: float = Field(ge=0)
    best_rtt_ms: float = Field(ge=0)
    worst_rtt_ms: float = Field(ge=0)
    stdev_ms: float = Field(ge=0)


class MtrRunRequest(BaseModel):
    agent_id: str = Field(min_length=1)
    agent_location: str = ""
    agent_public_ip: str = ""
    timestamp: datetime
    target: str = Field(min_length=1)
    target_name: str = ""
    target_group: str = ""
    protocol: str = "icmp"
    packets_sent: int = Field(ge=0, le=65535)
    final_loss_pct: float = Field(ge=0)
    final_avg_rtt_ms: float = Field(ge=0)
    final_min_rtt_ms: float = Field(ge=0)
    final_max_rtt_ms: float = Field(ge=0)
    final_stdev_ms: float = Field(ge=0)
    hop_count: int = Field(ge=0, le=255)
    path_hash: str = ""
    status: str = "ok"
    hops: list[MtrHop] = Field(default_factory=list)
    raw: JsonObject = Field(default_factory=dict)


class SyntheticResultRequest(BaseModel):
    agent_id: str = Field(min_length=1)
    agent_location: str = ""
    timestamp: datetime
    test_type: str = Field(min_length=1)
    target: str = Field(min_length=1)
    target_name: str = ""
    status: str = "ok"
    latency_ms: float = Field(default=0, ge=0)
    dns_ms: float = Field(default=0, ge=0)
    connect_ms: float = Field(default=0, ge=0)
    tls_ms: float = Field(default=0, ge=0)
    first_byte_ms: float = Field(default=0, ge=0)
    total_ms: float = Field(default=0, ge=0)
    bytes_transferred: int = Field(default=0, ge=0)
    throughput_mbps: float = Field(default=0, ge=0)
    http_status: int = Field(default=0, ge=0, le=65535)
    error_text: str = ""
    raw: JsonObject = Field(default_factory=dict)


class GponOntStatus(BaseModel):
    frame: int = Field(ge=0, le=255)
    slot: int = Field(ge=0, le=255)
    pon: int = Field(ge=0, le=255)
    ont_id: int = Field(ge=0, le=65535)
    ont_index: str = Field(min_length=1)
    ont_serial: str = ""
    ont_description: str = ""
    status: str = "unknown"
    distance_m: int = Field(default=0, ge=0)
    ont_rx_power_dbm: float | None = None
    ont_tx_power_dbm: float | None = None
    olt_rx_power_dbm: float | None = None
    last_down_cause: str = ""
    uptime_sec: int = Field(default=0, ge=0)
    raw_status_code: int = 0
    raw: JsonObject = Field(default_factory=dict)


class GponOntStatusRequest(BaseModel):
    collector_id: str = Field(min_length=1)
    timestamp: datetime
    olt_name: str = Field(min_length=1)
    site: str = ""
    onts: list[GponOntStatus] = Field(default_factory=list)

    @field_validator("onts")
    @classmethod
    def require_onts(cls, onts: list[GponOntStatus]) -> list[GponOntStatus]:
        if not onts:
            raise ValueError("onts must contain at least one item")
        return onts


class CustomEventRequest(BaseModel):
    timestamp: datetime
    event_id: str = Field(min_length=1)
    source: str = Field(min_length=1)
    host_name: str = ""
    site: str = ""
    vendor: str = ""
    device_type: str = ""
    role: str = ""
    severity: Literal["Info", "Warning", "Average", "High", "Disaster"] | str
    event_name: str = Field(min_length=1)
    status: str = Field(default="problem")
    problem_id: str = ""
    recovery_event_id: str = ""
    duration_sec: int = Field(default=0, ge=0)
    acknowledged: bool = False
    tags: dict[str, str] = Field(default_factory=dict)
