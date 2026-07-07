# Netpulse Observability

ISP network observability platform combining **Zabbix**, **LibreNMS**, **ClickHouse**, and **Grafana** into a single Docker Compose stack. Includes Huawei GPON OLT monitoring with per-ONU RX power tracking, web-based device onboarding, MTR synthetic path monitoring, and automated alerting.

## Architecture

```
┌─────────────┐   ┌──────────┐   ┌──────────────┐
│  Zabbix      │   │ LibreNMS │   │ GPON Collector│
│  (SNMP/traps)│   │ (SNMP)   │   │ (snmpwalk)   │
└──────┬───────┘   └────┬─────┘   └──────┬────────┘
       │                │                │
       ▼                ▼                ▼
┌──────────────────────────────────────────────────┐
│                   ClickHouse                      │
│        (monitoring DB – metrics, events, GPON)    │
└──────────────────────┬───────────────────────────┘
                       │
                       ▼
              ┌────────────────┐
              │    Grafana      │
              │  (dashboards)   │
              └────────────────┘

┌───────────────┐    ┌──────────────┐
│  Web Admin     │    │  MTR Agent   │
│ (device mgmt)  │    │ (path trace) │
└───────────────┘    └──────────────┘
```

## Services

| Service | Port | Description |
|---------|------|-------------|
| **reverse-proxy** | 80 | Nginx – routes `/grafana`, `/zabbix`, `/librenms` |
| **zabbix-server** | 10051 | Zabbix SNMP polling and trap processing |
| **zabbix-web** | 8080 | Zabbix web frontend |
| **librenms** | 8000 | LibreNMS network monitoring |
| **clickhouse** | 8123/9000 | Analytics database |
| **grafana** | 3000 | Dashboards and visualisation |
| **web-admin** | 8091 | Device onboarding (Zabbix / LibreNMS / both) |
| **api-ingest** | 8090 | HTTP API for metric/event ingestion |
| **gpon-collector** | — | SNMP poller for Huawei GPON OLTs (per-ONU RX) |
| **mtr-agent** | — | Synthetic MTR path monitoring |

## Quick Start

```bash
# Clone
git clone https://github.com/<YOUR_ORG>/netpulse-observability.git
cd netpulse-observability

# Install (Docker, DB migrations, builds, starts everything)
bash install.sh
```

The install script will:
1. Install Docker and Docker Compose if missing
2. Install `snmpwalk` / `snmpget` (net-snmp)
3. Generate `.env` from `.env.example` with random passwords
4. Build all Docker images
5. Apply ClickHouse database migrations
6. Start all containers
7. Configure the Grafana ClickHouse datasource

### Manual Setup

```bash
cp .env.example .env
# Edit .env – fill in passwords, OLT IPs, SNMP communities, domain URL
nano .env

docker compose build
docker compose up -d

# Apply ClickHouse migrations
bash scripts/apply-clickhouse-migrations.sh

# Create Grafana datasource
bash scripts/create-grafana-datasource.sh
```

## Configuration

All configuration is in `.env`. Key sections:

| Variable | Purpose |
|----------|---------|
| `POSTGRES_PASSWORD` | Zabbix PostgreSQL password |
| `GRAFANA_ADMIN_PASSWORD` | Grafana admin password |
| `CLICKHOUSE_PASSWORD` | ClickHouse password |
| `WEB_ADMIN_PASSWORD` | Web Admin panel password |
| `ZABBIX_PASSWORD` | Zabbix Admin password |
| `PUBLIC_BASE_URL` | Your public domain (e.g. `https://nms.example.com`) |
| `GPON_OLT_N_HOST/COMMUNITY/NAME` | GPON OLT connection details (up to N OLTs) |
| `LIBRENMS_DB_PASSWORD` | LibreNMS MariaDB password |
| `LIBRENMS_API_TOKEN` | LibreNMS API token (create in LibreNMS UI) |
| `TZ` | Timezone (e.g. `Europe/Belgrade`) |

## GPON Monitoring

The GPON collector polls Huawei OLTs via SNMP and writes per-ONU metrics to ClickHouse:

- **RX optical power** (dBm) per ONU
- ONU status (online/offline/low-signal/dying-gasp)
- ONU description and serial number
- Per-OLT, per-frame/slot/port/ONU indexing

### Grafana Dashboards

| Dashboard | Description |
|-----------|-------------|
| **GPON Signal Quality & KPIs** | Overview with clickable stat panels per OLT |
| **ONU Signal List** | Filterable table of all ONUs with RX power |
| **ONU Signal Detail** | Single-ONU deep-dive with time series |

## Web Admin – Device Onboarding

The web admin panel (`/devices/new`) provides a 2-step device onboarding flow:

1. **Step 1 – Probe**: Enter IP + SNMP credentials + choose monitoring system (Zabbix / LibreNMS / Both)
2. **Step 2 – Configure**: Review SNMP probe results, set groups/templates (Zabbix) or confirm (LibreNMS), then create

## Project Structure

```
├── install.sh                      # One-shot installation script
├── docker-compose.yml              # All services
├── .env.example                    # Template for environment variables
├── configs/
│   ├── alerting/                   # Alert correlation rules & thresholds
│   ├── clickhouse/                 # ClickHouse server config
│   ├── collectors/                 # Collector config examples
│   ├── grafana/
│   │   ├── dashboards/json/        # Provisioned Grafana dashboards
│   │   └── datasources/            # Grafana datasource provisioning
│   ├── librenms/                   # LibreNMS config & templates
│   ├── reverse-proxy/              # Nginx config
│   └── zabbix/                     # Zabbix templates & config
├── database/
│   ├── migrations/                 # ClickHouse SQL migrations (001-012)
│   └── seed/                       # Default data (roles, thresholds)
├── scripts/                        # Utility scripts
├── services/
│   ├── api-ingest/                 # FastAPI metric/event ingestion
│   ├── gpon-collector/             # Huawei GPON SNMP collector
│   ├── mtr-agent/                  # MTR synthetic monitoring
│   ├── web-admin/                  # Device onboarding web panel
│   └── zbx-exporter/               # Zabbix → ClickHouse exporter
├── tests/                          # Integration tests & sample data
└── references/                     # Vendor MIBs & OID docs
```

## Security Notes

- Never commit `.env` – it contains all passwords and SNMP communities
- The `.gitignore` excludes `.env`, `*.local`, Python caches, and data directories
- Web Admin uses HTTP Basic auth (credentials in `.env`)
- All inter-service communication is on the Docker host network

## License

Proprietary – ICTility
