CREATE TABLE IF NOT EXISTS monitoring.events
(
    ts DateTime64(3),
    event_id String,
    source LowCardinality(String),
    host_name LowCardinality(String),
    site LowCardinality(String),
    vendor LowCardinality(String),
    device_type LowCardinality(String),
    role LowCardinality(String),
    severity LowCardinality(String),
    event_name String,
    status LowCardinality(String),
    problem_id String,
    recovery_event_id String,
    duration_sec UInt64 DEFAULT 0,
    acknowledged UInt8 DEFAULT 0,
    tags Map(String, String)
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (status, severity, host_name, ts)
TTL toDateTime(ts) + INTERVAL 1095 DAY;

CREATE TABLE IF NOT EXISTS monitoring.custom_events
(
    ts DateTime64(3),
    event_id String,
    source LowCardinality(String),
    entity_type LowCardinality(String),
    entity_name String,
    severity LowCardinality(String),
    event_name String,
    status LowCardinality(String),
    message String,
    tags Map(String, String),
    raw_json String
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (source, entity_type, severity, ts)
TTL toDateTime(ts) + INTERVAL 1095 DAY;
