CREATE TABLE IF NOT EXISTS monitoring.device_onboarding
(
    ts DateTime64(3) DEFAULT now64(3),
    host_name String,
    visible_name String,
    mgmt_address String,
    snmp_port UInt16,
    snmp_version LowCardinality(String),
    vendor LowCardinality(String),
    model LowCardinality(String),
    device_type LowCardinality(String),
    role LowCardinality(String),
    site LowCardinality(String),
    pop LowCardinality(String),
    zabbix_host_id UInt64 DEFAULT 0,
    zabbix_groups Array(String),
    zabbix_templates Array(String),
    onboarding_status LowCardinality(String),
    error_text String,
    created_by LowCardinality(String),
    tags Map(String, String)
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(ts)
ORDER BY (onboarding_status, site, role, host_name, ts)
TTL toDateTime(ts) + INTERVAL 1095 DAY;
