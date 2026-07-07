CREATE TABLE IF NOT EXISTS monitoring.threshold_profiles
(
    profile_id UUID DEFAULT generateUUIDv4(),
    profile_name LowCardinality(String),
    scope LowCardinality(String),
    vendor LowCardinality(String),
    device_type LowCardinality(String),
    metric_key String,
    warning_min Nullable(Float64),
    warning_max Nullable(Float64),
    critical_min Nullable(Float64),
    critical_max Nullable(Float64),
    duration_sec UInt32,
    enabled UInt8 DEFAULT 1,
    updated_at DateTime DEFAULT now()
)
ENGINE = ReplacingMergeTree(updated_at)
ORDER BY (scope, vendor, device_type, metric_key, profile_name);

CREATE TABLE IF NOT EXISTS monitoring.incidents
(
    incident_id UUID DEFAULT generateUUIDv4(),
    opened_at DateTime64(3),
    updated_at DateTime64(3) DEFAULT now64(3),
    closed_at Nullable(DateTime64(3)),
    status LowCardinality(String),
    severity LowCardinality(String),
    parent_event_id String,
    title String,
    summary String,
    affected_scope LowCardinality(String),
    affected_entity String,
    tags Map(String, String)
)
ENGINE = ReplacingMergeTree(updated_at)
ORDER BY (status, severity, affected_scope, affected_entity, opened_at);

CREATE TABLE IF NOT EXISTS monitoring.suppressed_events
(
    ts DateTime64(3),
    event_id String,
    parent_event_id String,
    rule_name LowCardinality(String),
    source LowCardinality(String),
    host_name LowCardinality(String),
    event_name String,
    reason String,
    tags Map(String, String)
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (rule_name, parent_event_id, ts)
TTL toDateTime(ts) + INTERVAL 1095 DAY;
