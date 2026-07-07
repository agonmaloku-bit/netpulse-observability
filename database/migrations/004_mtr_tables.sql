CREATE TABLE IF NOT EXISTS monitoring.mtr_runs
(
    ts DateTime64(3),
    agent_id LowCardinality(String),
    agent_location LowCardinality(String),
    agent_public_ip String,
    target String,
    target_name LowCardinality(String),
    target_group LowCardinality(String),
    protocol LowCardinality(String),
    packets_sent UInt16,
    final_loss_pct Float32,
    final_avg_rtt_ms Float32,
    final_min_rtt_ms Float32,
    final_max_rtt_ms Float32,
    final_stdev_ms Float32,
    hop_count UInt8,
    path_hash String,
    status LowCardinality(String),
    raw_json String
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (agent_id, target_group, target, ts)
TTL toDateTime(ts) + INTERVAL 730 DAY;

CREATE TABLE IF NOT EXISTS monitoring.mtr_hops
(
    ts DateTime64(3),
    agent_id LowCardinality(String),
    target String,
    target_name LowCardinality(String),
    protocol LowCardinality(String),
    hop_index UInt8,
    hop_ip String,
    hop_name String,
    loss_pct Float32,
    sent UInt16,
    last_rtt_ms Float32,
    avg_rtt_ms Float32,
    best_rtt_ms Float32,
    worst_rtt_ms Float32,
    stdev_ms Float32
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (agent_id, target, hop_index, ts)
TTL toDateTime(ts) + INTERVAL 365 DAY;
