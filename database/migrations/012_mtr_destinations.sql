-- MTR monitoring destinations managed from the web admin UI.
-- The mtr-agent reads this table to discover which targets to trace.

CREATE TABLE IF NOT EXISTS monitoring.mtr_destinations
(
    target           String,
    description      String          DEFAULT '',
    enabled          Bool            DEFAULT true,
    created_at       DateTime64(3)   DEFAULT now64(3)
)
ENGINE = ReplacingMergeTree(created_at)
ORDER BY (target);
