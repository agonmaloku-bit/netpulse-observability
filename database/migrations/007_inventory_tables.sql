CREATE TABLE IF NOT EXISTS monitoring.device_inventory
(
    device_id UUID DEFAULT generateUUIDv4(),
    host_name LowCardinality(String),
    mgmt_ip IPv4,
    vendor LowCardinality(String),
    model LowCardinality(String),
    device_type LowCardinality(String),
    role LowCardinality(String),
    site LowCardinality(String),
    pop LowCardinality(String),
    snmp_version LowCardinality(String),
    zabbix_host_id UInt64 DEFAULT 0,
    enabled UInt8 DEFAULT 1,
    created_at DateTime DEFAULT now(),
    updated_at DateTime DEFAULT now()
)
ENGINE = MergeTree
ORDER BY (vendor, device_type, site, host_name);

CREATE TABLE IF NOT EXISTS monitoring.interface_inventory
(
    host_name LowCardinality(String),
    if_index UInt32,
    if_name String,
    if_alias String,
    if_description String,
    if_speed_bps UInt64,
    site LowCardinality(String),
    role LowCardinality(String),
    enabled UInt8 DEFAULT 1,
    updated_at DateTime DEFAULT now()
)
ENGINE = ReplacingMergeTree(updated_at)
ORDER BY (host_name, if_index);
