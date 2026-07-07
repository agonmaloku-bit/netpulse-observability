CREATE TABLE IF NOT EXISTS monitoring.synthetic_results
(
    ts DateTime64(3),
    agent_id LowCardinality(String),
    agent_location LowCardinality(String),
    test_type LowCardinality(String),
    target String,
    target_name LowCardinality(String),
    status LowCardinality(String),
    latency_ms Float32,
    dns_ms Float32,
    connect_ms Float32,
    tls_ms Float32,
    first_byte_ms Float32,
    total_ms Float32,
    bytes_transferred UInt64,
    throughput_mbps Float32,
    http_status UInt16,
    error_text String,
    raw_json String
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (agent_id, test_type, target, ts)
TTL toDateTime(ts) + INTERVAL 730 DAY;
