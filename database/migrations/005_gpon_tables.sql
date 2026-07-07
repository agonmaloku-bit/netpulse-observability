CREATE TABLE IF NOT EXISTS monitoring.gpon_olt_inventory
(
    olt_name LowCardinality(String),
    mgmt_ip IPv4,
    site LowCardinality(String),
    vendor LowCardinality(String) DEFAULT 'Huawei',
    model LowCardinality(String),
    snmp_version LowCardinality(String),
    enabled UInt8 DEFAULT 1,
    updated_at DateTime DEFAULT now()
)
ENGINE = ReplacingMergeTree(updated_at)
ORDER BY (site, olt_name);

CREATE TABLE IF NOT EXISTS monitoring.gpon_ont_status
(
    ts DateTime64(3),
    olt_name LowCardinality(String),
    site LowCardinality(String),
    frame UInt8,
    slot UInt8,
    pon UInt8,
    ont_id UInt16,
    ont_index String,
    ont_serial String,
    ont_description String,
    status LowCardinality(String),
    distance_m UInt32,
    ont_rx_power_dbm Nullable(Float32),
    ont_tx_power_dbm Nullable(Float32),
    olt_rx_power_dbm Nullable(Float32),
    last_down_cause String,
    uptime_sec UInt64,
    raw_status_code Int32,
    raw_json String
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (olt_name, frame, slot, pon, ont_id, ts)
TTL toDateTime(ts) + INTERVAL 730 DAY;

CREATE TABLE IF NOT EXISTS monitoring.gpon_pon_summary
(
    ts DateTime64(3),
    olt_name LowCardinality(String),
    site LowCardinality(String),
    frame UInt8,
    slot UInt8,
    pon UInt8,
    total_onts UInt32,
    online_onts UInt32,
    offline_onts UInt32,
    weak_signal_onts UInt32,
    critical_signal_onts UInt32,
    avg_rx_power_dbm Float32,
    min_rx_power_dbm Float32,
    max_distance_m UInt32,
    flap_count_24h UInt32,
    pon_status LowCardinality(String)
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (olt_name, frame, slot, pon, ts)
TTL toDateTime(ts) + INTERVAL 1095 DAY;

CREATE TABLE IF NOT EXISTS monitoring.oid_reference
(
    vendor LowCardinality(String),
    platform LowCardinality(String),
    metric_name String,
    oid String,
    value_type LowCardinality(String),
    unit LowCardinality(String),
    transform_name String,
    source_file String,
    notes String,
    updated_at DateTime DEFAULT now()
)
ENGINE = ReplacingMergeTree(updated_at)
ORDER BY (vendor, platform, metric_name, oid);
