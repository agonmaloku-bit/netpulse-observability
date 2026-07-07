from fastapi.testclient import TestClient

from app.config import Settings, get_settings
from app.main import app, get_repository


class FakeRepository:
    def __init__(self) -> None:
        self.mtr_payloads = []
        self.synthetic_payloads = []
        self.gpon_payloads = []
        self.event_payloads = []

    def insert_mtr_run(self, payload):
        self.mtr_payloads.append(payload)
        return 1, len(payload.hops)

    def insert_synthetic_result(self, payload):
        self.synthetic_payloads.append(payload)
        return 1

    def insert_gpon_ont_status(self, payload):
        self.gpon_payloads.append(payload)
        return len(payload.onts)

    def insert_custom_event(self, payload):
        self.event_payloads.append(payload)
        return 1


fake_repository = FakeRepository()


def override_settings():
    return Settings(API_TOKEN="test-token")


def override_repository():
    return fake_repository


app.dependency_overrides[get_settings] = override_settings
app.dependency_overrides[get_repository] = override_repository

client = TestClient(app)


def auth_headers():
    return {"Authorization": "Bearer test-token"}


def test_health_does_not_require_auth():
    response = client.get("/health")

    assert response.status_code == 200
    assert response.json() == {"status": "ok"}


def test_protected_endpoint_rejects_missing_token():
    response = client.post("/api/v1/mtr/run", json={})

    assert response.status_code == 401


def test_ingest_mtr_run():
    response = client.post(
        "/api/v1/mtr/run",
        headers=auth_headers(),
        json={
            "agent_id": "cloud-frankfurt-01",
            "agent_location": "Frankfurt",
            "agent_public_ip": "203.0.113.10",
            "timestamp": "2026-06-16T12:00:00Z",
            "target": "8.8.8.8",
            "target_name": "google_dns",
            "target_group": "internet_dns",
            "protocol": "icmp",
            "packets_sent": 20,
            "final_loss_pct": 0.0,
            "final_avg_rtt_ms": 21.5,
            "final_min_rtt_ms": 20.1,
            "final_max_rtt_ms": 25.3,
            "final_stdev_ms": 1.8,
            "hop_count": 1,
            "path_hash": "abc123",
            "status": "ok",
            "hops": [
                {
                    "hop_index": 1,
                    "hop_ip": "192.0.2.1",
                    "hop_name": "gateway.local",
                    "loss_pct": 0.0,
                    "sent": 20,
                    "last_rtt_ms": 1.1,
                    "avg_rtt_ms": 1.2,
                    "best_rtt_ms": 1.0,
                    "worst_rtt_ms": 1.5,
                    "stdev_ms": 0.1,
                }
            ],
            "raw": {},
        },
    )

    assert response.status_code == 200
    assert response.json() == {"status": "accepted", "inserted_runs": 1, "inserted_hops": 1}


def test_ingest_synthetic_result():
    response = client.post(
        "/api/v1/synthetic/result",
        headers=auth_headers(),
        json={
            "agent_id": "cloud-frankfurt-01",
            "agent_location": "Frankfurt",
            "timestamp": "2026-06-16T12:00:00Z",
            "test_type": "http_download",
            "target": "https://speedtest.example.com/100MB.bin",
            "target_name": "isp_download_test",
            "status": "ok",
            "latency_ms": 0,
            "dns_ms": 8.1,
            "connect_ms": 22.5,
            "tls_ms": 40.2,
            "first_byte_ms": 60.4,
            "total_ms": 2500.2,
            "bytes_transferred": 104857600,
            "throughput_mbps": 335.4,
            "http_status": 200,
            "error_text": "",
            "raw": {},
        },
    )

    assert response.status_code == 200
    assert response.json() == {"status": "accepted", "inserted_results": 1}


def test_ingest_gpon_ont_status():
    response = client.post(
        "/api/v1/gpon/ont-status",
        headers=auth_headers(),
        json={
            "collector_id": "gpon-collector-01",
            "timestamp": "2026-06-16T12:00:00Z",
            "olt_name": "OLT-PEJA-01",
            "site": "Peja",
            "onts": [
                {
                    "frame": 0,
                    "slot": 1,
                    "pon": 6,
                    "ont_id": 12,
                    "ont_index": "0/1/6/12",
                    "ont_serial": "4857544312345678",
                    "ont_description": "Customer ABC",
                    "status": "online",
                    "distance_m": 1230,
                    "ont_rx_power_dbm": -21.4,
                    "ont_tx_power_dbm": 2.1,
                    "olt_rx_power_dbm": -22.0,
                    "last_down_cause": "dying-gasp",
                    "uptime_sec": 450000,
                    "raw_status_code": 1,
                    "raw": {},
                }
            ],
        },
    )

    assert response.status_code == 200
    assert response.json() == {"status": "accepted", "inserted_onts": 1}


def test_gpon_payload_requires_onts():
    response = client.post(
        "/api/v1/gpon/ont-status",
        headers=auth_headers(),
        json={
            "collector_id": "gpon-collector-01",
            "timestamp": "2026-06-16T12:00:00Z",
            "olt_name": "OLT-PEJA-01",
            "site": "Peja",
            "onts": [],
        },
    )

    assert response.status_code == 422


def test_ingest_custom_event():
    response = client.post(
        "/api/v1/events/custom",
        headers=auth_headers(),
        json={
            "timestamp": "2026-06-16T12:00:00Z",
            "event_id": "evt-1",
            "source": "test",
            "host_name": "router-01",
            "severity": "High",
            "event_name": "device_down",
            "status": "problem",
            "tags": {"role": "core"},
        },
    )

    assert response.status_code == 200
    assert response.json() == {"status": "accepted", "inserted_events": 1}
