#!/usr/bin/env bash
###############################################################################
# Netpulse Observability – One-shot install script
#
# Usage:
#   curl -fsSL https://raw.githubusercontent.com/<OWNER>/netpulse-observability/main/install.sh | bash
#   or: git clone … && cd netpulse-observability && bash install.sh
#
# What it does:
#   1. Installs Docker + Docker Compose (if missing)
#   2. Installs net-snmp tools (snmpwalk / snmpget)
#   3. Copies .env.example → .env (if .env absent) and prompts for secrets
#   4. Creates required Docker volumes
#   5. Applies ClickHouse database migrations
#   6. Builds and starts all containers
###############################################################################
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "${SCRIPT_DIR}"

log()  { printf '\e[1;32m>>> %s\e[0m\n' "$*"; }
warn() { printf '\e[1;33m!!! %s\e[0m\n' "$*"; }
err()  { printf '\e[1;31mERR %s\e[0m\n' "$*" >&2; exit 1; }

###############################################################################
# 1  Pre-requisites
###############################################################################
log "Checking pre-requisites …"

# Docker
if ! command -v docker &>/dev/null; then
    log "Installing Docker …"
    curl -fsSL https://get.docker.com | sh
    systemctl enable --now docker
fi
docker --version

# Docker Compose (plugin)
if ! docker compose version &>/dev/null; then
    log "Installing Docker Compose plugin …"
    apt-get update -qq && apt-get install -y -qq docker-compose-plugin
fi
docker compose version

# net-snmp (for gpon-collector & web-admin probe)
if ! command -v snmpwalk &>/dev/null; then
    log "Installing net-snmp tools …"
    if command -v apt-get &>/dev/null; then
        apt-get update -qq && apt-get install -y -qq snmp snmp-mibs-downloader
    elif command -v dnf &>/dev/null; then
        dnf install -y net-snmp-utils
    elif command -v yum &>/dev/null; then
        yum install -y net-snmp-utils
    else
        warn "Could not install snmp tools automatically – please install net-snmp-utils manually"
    fi
fi

###############################################################################
# 2  Environment file
###############################################################################
if [[ ! -f .env ]]; then
    log "Creating .env from .env.example …"
    cp .env.example .env

    # Generate random secrets
    generate_secret() { openssl rand -base64 36 | tr -d '\n/+='; }

    sed -i "s|^POSTGRES_PASSWORD=.*|POSTGRES_PASSWORD=$(generate_secret)|"         .env
    sed -i "s|^GRAFANA_ADMIN_PASSWORD=.*|GRAFANA_ADMIN_PASSWORD=$(generate_secret)|" .env
    sed -i "s|^API_TOKEN=.*|API_TOKEN=$(openssl rand -hex 48)|"                     .env
    sed -i "s|^WEB_ADMIN_PASSWORD=.*|WEB_ADMIN_PASSWORD=$(generate_secret)|"       .env
    sed -i "s|^CLICKHOUSE_PASSWORD=.*|CLICKHOUSE_PASSWORD=$(generate_secret)|"     .env
    sed -i "s|^ZABBIX_PASSWORD=.*|ZABBIX_PASSWORD=$(generate_secret)|"             .env
    sed -i "s|^LIBRENMS_DB_PASSWORD=.*|LIBRENMS_DB_PASSWORD=$(generate_secret)|"   .env

    warn "Review and edit .env before proceeding (especially PUBLIC_BASE_URL, TZ, GPON OLTs)"
    warn "  nano .env"
    echo ""
    read -rp "Press Enter when .env is ready, or Ctrl-C to abort … "
else
    log ".env already exists – keeping current values"
fi

# Source .env for the rest of the script
set -a
# shellcheck disable=SC1091
. .env
set +a

###############################################################################
# 3  Build images
###############################################################################
log "Building Docker images …"
docker compose build --parallel

###############################################################################
# 4  Start infrastructure containers first (databases)
###############################################################################
log "Starting databases …"
docker compose up -d postgres clickhouse librenms-db librenms-redis
sleep 10   # give databases a moment to initialise

###############################################################################
# 5  ClickHouse migrations
###############################################################################
log "Applying ClickHouse migrations …"
bash scripts/apply-clickhouse-migrations.sh

###############################################################################
# 6  Start remaining services
###############################################################################
log "Starting all services …"
docker compose up -d

###############################################################################
# 7  Create Grafana ClickHouse datasource (best-effort)
###############################################################################
log "Configuring Grafana datasource …"
sleep 5
bash scripts/create-grafana-datasource.sh || warn "Grafana datasource setup skipped (may already exist)"

###############################################################################
# 8  Health checks
###############################################################################
log "Waiting for services to become healthy …"
sleep 10

SERVICES=("reverse-proxy:80" "zabbix-web:8080" "grafana:3000" "web-admin:8091" "api-ingest:8090")
ALL_OK=true
for svc in "${SERVICES[@]}"; do
    name="${svc%%:*}"
    port="${svc##*:}"
    if curl -sf -o /dev/null "http://127.0.0.1:${port}/health" 2>/dev/null || \
       curl -sf -o /dev/null "http://127.0.0.1:${port}/" 2>/dev/null; then
        log "  ✓ ${name} (port ${port})"
    else
        warn "  ✗ ${name} (port ${port}) – may still be starting"
        ALL_OK=false
    fi
done

echo ""
if $ALL_OK; then
    log "All services are running!"
else
    warn "Some services may still be starting. Check with: docker compose ps"
fi

echo ""
log "═══════════════════════════════════════════════════════"
log " Netpulse Observability is installed!"
log "═══════════════════════════════════════════════════════"
log ""
log " Web Admin  : http://$(hostname -I | awk '{print $1}'):8091"
log " Grafana    : http://$(hostname -I | awk '{print $1}'):3000"
log " Zabbix     : http://$(hostname -I | awk '{print $1}'):8080"
log " LibreNMS   : http://$(hostname -I | awk '{print $1}'):8000"
log ""
log " Credentials are in .env"
log ""
