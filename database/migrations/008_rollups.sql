CREATE TABLE IF NOT EXISTS monitoring.metrics_5m
(
    bucket DateTime,
    host_name LowCardinality(String),
    site LowCardinality(String),
    vendor LowCardinality(String),
    device_type LowCardinality(String),
    role LowCardinality(String),
    item_key String,
    item_name String,
    metric_group LowCardinality(String),
    instance String,
    min_value Float64,
    avg_value Float64,
    max_value Float64,
    p95_value Float64,
    samples UInt64,
    units LowCardinality(String)
)
ENGINE = SummingMergeTree
PARTITION BY toYYYYMM(bucket)
ORDER BY (host_name, metric_group, item_key, instance, bucket)
TTL bucket + INTERVAL 730 DAY;

CREATE MATERIALIZED VIEW IF NOT EXISTS monitoring.mv_metrics_5m
TO monitoring.metrics_5m
AS
SELECT
    toStartOfFiveMinutes(ts) AS bucket,
    host_name,
    site,
    vendor,
    device_type,
    role,
    item_key,
    item_name,
    metric_group,
    instance,
    min(toFloat64(value_float)) AS min_value,
    avg(toFloat64(value_float)) AS avg_value,
    max(toFloat64(value_float)) AS max_value,
    quantile(0.95)(toFloat64(value_float)) AS p95_value,
    count() AS samples,
    units
FROM monitoring.metrics_raw
WHERE value_float IS NOT NULL
GROUP BY
    bucket,
    host_name,
    site,
    vendor,
    device_type,
    role,
    item_key,
    item_name,
    metric_group,
    instance,
    units;
