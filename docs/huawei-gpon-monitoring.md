# Huawei & ZTE GPON Monitoring

GPON monitoring for **Huawei** (MA56xx/MA58xx) and **ZTE** (C300/C320/C600) OLTs using LibreNMS SNMP polling with Grafana dashboards.

## Architecture

```
┌──────────────┐     SNMP v2c      ┌───────────┐     MySQL      ┌─────────┐
│  Huawei OLT  │──────────────────▶│ LibreNMS  │──────────────▶│ Grafana │
│  ZTE OLT     │   Polling 5min    │  Poller   │   Datasource  │Dashboard│
└──────────────┘                   └───────────┘               └─────────┘
```

## Monitored Metrics

### PON Port Monitoring
| Metric | Huawei OID | ZTE OID |
|--------|-----------|---------|
| PON Oper Status | `.1.3.6.1.2.1.2.2.1.8` | `.1.3.6.1.2.1.2.2.1.8` |
| PON Admin Status | `.1.3.6.1.2.1.2.2.1.7` | `.1.3.6.1.2.1.2.2.1.7` |
| ONU Count/PON | `.1.3.6.1.4.1.2011.6.128.1.1.2.21.1.16` | — (via discovery) |
| TX Power | `.1.3.6.1.4.1.2011.6.128.1.1.2.23.1.4` | `.1.3.6.1.4.1.3902.1082.30.40.2.4.1.3` |
| RX Power | — | `.1.3.6.1.4.1.3902.1082.30.40.2.4.1.2` |
| Min Distance | `.1.3.6.1.4.1.2011.6.128.1.1.2.21.1.1` | `.1.3.6.1.4.1.3902.1082.500.10.2.2.3.1.7` |
| Max Distance | `.1.3.6.1.4.1.2011.6.128.1.1.2.21.1.2` | `.1.3.6.1.4.1.3902.1082.500.10.2.2.3.1.8` |

### ONU Monitoring
| Metric | Huawei OID | ZTE OID |
|--------|-----------|---------|
| ONU Serial | `2011.6.128.1.1.2.43.1.3` | `3902.1082.500.20.2.1.2.1.3` |
| ONU Status | `2011.6.128.1.1.2.46.1.1` | `3902.1082.500.10.2.3.3.1.10` |
| Line Profile | `2011.6.128.1.1.2.43.1.7` | — |
| Service Profile | `2011.6.128.1.1.2.43.1.8` | — |

### Slot/Card Monitoring
| Metric | Huawei OID | ZTE OID |
|--------|-----------|---------|
| Card Type | `2011.6.3.3.2.1.21` | `3902.1015.2.1.1.3.1.4.1.1` |
| Oper Status | `2011.6.3.3.2.1.8` | `3902.1082.10.1.2.4.1.24.1.1` |
| Temperature | `2011.6.3.3.2.1.13` | — |
| Serial Number | `2011.6.3.3.2.1.11` | `3902.1082.10.1.2.4.1.14.1.1` |

## Signal Quality KPIs

Optical power is reported in **0.01 dBm** units (divide raw value by 100).

| Quality Level | RX Power Range | Color Code | Action |
|---------------|---------------|------------|--------|
| **Excellent** | > -15 dBm | Green | Normal operation |
| **Good** | -15 to -22 dBm | Light Green | Normal operation |
| **Warning** | -22 to -25 dBm | Yellow | Investigate fiber path |
| **Critical** | -25 to -28 dBm | Orange | Dispatch technician |
| **Failure** | < -28 dBm | Red | Immediate escalation |

### High Signal (Saturation)
| Condition | RX Power | Action |
|-----------|----------|--------|
| **Saturation Risk** | > -8 dBm | Install optical attenuator |

### Distance KPIs
| Level | Distance | Notes |
|-------|----------|-------|
| Normal | < 15 km | Within GPON Class B+ spec |
| Warning | 15-20 km | Approaching limit |
| Critical | > 20 km | Requires Class C+ optics |

## Alert Rules

Defined in `configs/librenms/templates/gpon-alert-rules.yaml`:

- **GPON Signal Low - Warning**: -22 to -25 dBm
- **GPON Signal Low - Critical**: -25 to -28 dBm
- **GPON Signal Loss - Failure**: < -28 dBm
- **GPON Signal High - Saturation**: > -8 dBm
- **GPON PON Port Down**: Port oper status down
- **GPON ONU Offline**: Single ONU offline
- **GPON Mass ONU Offline**: Multiple ONUs on same PON
- **GPON Board Temperature**: > 70°C warning, > 85°C critical
- **GPON PON Oversubscribed**: > 100 ONUs per PON

## Grafana Dashboards

### GPON Overview (`/d/gpon-overview`)
- OLT fleet summary (total OLTs, PON ports, ONUs, alerts)
- OLT device table with status
- PON port status table
- ONU distribution per PON (bar chart)
- Optical signal snapshot (TX/RX power)
- Distance distribution (min/max)
- Active alerts table

### GPON Signal Quality & KPIs (`/d/gpon-signal-kpi`)
- Signal quality KPI counters (excellent/good/warning/critical/failure)
- Signal quality pie chart
- All signal levels bar chart with color coding
- TX signal history time series with thresholds
- RX signal history time series with thresholds
- Worst performing ONUs table
- Distance distribution pie chart and table
- PON port load distribution
- Signal vs distance correlation scatter

## Setup

1. **Add OLTs to LibreNMS**:
   - Navigate to Devices → Add Device
   - Enter OLT IP, SNMP community, SNMP v2c
   - LibreNMS auto-discovers ports, sensors, and interfaces

2. **Add Custom OIDs** (for ONU count, distance):
   - Devices → [OLT] → Settings → Custom OID
   - Reference `configs/librenms/templates/huawei-gpon-olt.yaml`
   - Reference `configs/librenms/templates/zte-gpon-olt.yaml`

3. **Import Alert Rules**:
   - Alerts → Alert Rules → Create
   - Reference `configs/librenms/templates/gpon-alert-rules.yaml`

4. **Grafana dashboards** are auto-provisioned via the dashboard JSON files.

5. **Run setup script** (optional):
   ```bash
   ./scripts/setup-gpon-monitoring.sh --api-token YOUR_TOKEN
   ```

## File Reference

| File | Purpose |
|------|---------|
| `configs/librenms/templates/huawei-gpon-olt.yaml` | Huawei OLT SNMP polling OIDs |
| `configs/librenms/templates/zte-gpon-olt.yaml` | ZTE OLT SNMP polling OIDs |
| `configs/librenms/templates/gpon-alert-rules.yaml` | Alert rules and KPI thresholds |
| `configs/grafana/dashboards/json/gpon-overview.json` | Grafana GPON Overview dashboard |
| `configs/grafana/dashboards/json/gpon-signal-kpi.json` | Grafana Signal Quality dashboard |
| `scripts/setup-gpon-monitoring.sh` | Setup automation script |
