CREATE TABLE IF NOT EXISTS monitoring.metrics_raw
(
    ts DateTime64(3),
    source LowCardinality(String),
    zabbix_host_id UInt64 DEFAULT 0,
    zabbix_item_id UInt64 DEFAULT 0,
    host_name LowCardinality(String),
    site LowCardinality(String),
    vendor LowCardinality(String),
    device_type LowCardinality(String),
    role LowCardinality(String),
    item_key String,
    item_name String,
    metric_group LowCardinality(String),
    instance String,
    value_float Nullable(Float64),
    value_uint Nullable(UInt64),
    value_text String,
    units LowCardinality(String),
    tags Map(String, String)
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (host_name, metric_group, item_key, instance, ts)
TTL toDateTime(ts) + INTERVAL 180 DAY;

CREATE TABLE IF NOT EXISTS monitoring.zabbix_raw_ndjson
(
    ts DateTime64(3) DEFAULT now64(3),
    export_type LowCardinality(String),
    source_file String,
    source_offset UInt64,
    line_hash String,
    raw_line String,
    parse_status LowCardinality(String),
    error_text String
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (export_type, source_file, ts, source_offset)
TTL toDateTime(ts) + INTERVAL 30 DAY;
