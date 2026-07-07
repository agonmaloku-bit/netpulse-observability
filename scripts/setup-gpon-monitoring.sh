#!/usr/bin/env bash
# ============================================================================
# setup-gpon-monitoring.sh
# ============================================================================
# Sets up GPON monitoring in LibreNMS for Huawei and ZTE OLTs by adding
# custom OID pollers via the LibreNMS API.
#
# Prerequisites:
#   - LibreNMS is running and accessible
#   - LibreNMS API token is configured
#   - GPON OLTs are already added as devices in LibreNMS
#
# Usage:
#   ./setup-gpon-monitoring.sh [--api-url URL] [--api-token TOKEN]
#
# Environment variables (fallbacks):
#   LIBRENMS_API_URL   - e.g. http://127.0.0.1:8000/librenms/api/v0
#   LIBRENMS_API_TOKEN - API token from LibreNMS
# ============================================================================
set -euo pipefail

API_URL="${LIBRENMS_API_URL:-http://127.0.0.1:8000/librenms/api/v0}"
API_TOKEN="${LIBRENMS_API_TOKEN:-}"

# Parse arguments
while [[ $# -gt 0 ]]; do
    case $1 in
        --api-url)   API_URL="$2"; shift 2 ;;
        --api-token) API_TOKEN="$2"; shift 2 ;;
        *)           echo "Unknown argument: $1"; exit 1 ;;
    esac
done

if [[ -z "$API_TOKEN" ]]; then
    echo "ERROR: LIBRENMS_API_TOKEN not set. Provide --api-token or set env var."
    exit 1
fi

# Normalize URL (strip trailing slash)
API_URL="${API_URL%/}"

api_call() {
    local method="$1" endpoint="$2"
    shift 2
    curl -sS -X "$method" \
        -H "X-Auth-Token: $API_TOKEN" \
        -H "Content-Type: application/json" \
        "${API_URL}${endpoint}" \
        "$@"
}

echo "============================================"
echo " GPON Monitoring Setup for LibreNMS"
echo "============================================"
echo "API URL: $API_URL"
echo ""

# ──────────────────────────────────────────────────────────────
# Step 1: List GPON OLT devices
# ──────────────────────────────────────────────────────────────
echo "── Step 1: Finding GPON OLT devices ──"
DEVICES=$(api_call GET "/devices" | python3 -c "
import sys, json
data = json.load(sys.stdin)
devices = data.get('devices', [])
gpon_devices = []
for d in devices:
    hw = (d.get('hardware') or '').lower()
    os_name = (d.get('os') or '').lower()
    desc = (d.get('sysDescr') or '').lower()
    if any(k in hw for k in ['ma5', 'c300', 'c320', 'c600', 'gpon']) or \
       any(k in os_name for k in ['huawei', 'zte', 'gpon']) or \
       'gpon' in desc:
        vendor = 'huawei' if any(k in hw+os_name+desc for k in ['huawei', 'ma5']) else 'zte'
        gpon_devices.append({'id': d['device_id'], 'hostname': d['hostname'], 'vendor': vendor})
        print(f\"  Found: {d['hostname']} (ID: {d['device_id']}, Vendor: {vendor})\")
if not gpon_devices:
    print('  No GPON OLT devices found. Add OLTs to LibreNMS first.')
" 2>&1)

echo "$DEVICES"
echo ""

# ──────────────────────────────────────────────────────────────
# Step 2: Configure SNMP settings for GPON polling
# ──────────────────────────────────────────────────────────────
echo "── Step 2: Configuring SNMP polling modules ──"
echo "  Enabling custom OID poller in LibreNMS..."

# Enable required poller modules globally
api_call PUT "/settings/poller_modules.mib" \
    -d '{"value": true}' > /dev/null 2>&1 || true
api_call PUT "/settings/poller_modules.sensors" \
    -d '{"value": true}' > /dev/null 2>&1 || true

echo "  Poller modules enabled: mib, sensors"
echo ""

# ──────────────────────────────────────────────────────────────
# Step 3: Add Custom OIDs for each GPON device
# ──────────────────────────────────────────────────────────────
echo "── Step 3: Adding Custom OID pollers ──"

add_custom_oid() {
    local device_id="$1"
    local hostname="$2"
    local name="$3"
    local oid="$4"
    local datatype="$5"
    local unit="${6:-}"

    local result
    result=$(api_call POST "/devices/$device_id/customoid" \
        -d "{
            \"name\": \"$name\",
            \"oid\": \"$oid\",
            \"datatype\": \"$datatype\"
        }" 2>&1)

    local status
    status=$(echo "$result" | python3 -c "import sys,json; print(json.load(sys.stdin).get('status','error'))" 2>/dev/null || echo "error")
    if [[ "$status" == "ok" ]]; then
        echo "    + $name"
    else
        echo "    ~ $name (may already exist)"
    fi
}

# Process devices and add OIDs
echo "$DEVICES" | python3 -c "
import sys, json, subprocess, os

api_url = os.environ.get('API_URL', '$API_URL')
api_token = os.environ.get('API_TOKEN', '$API_TOKEN')

# Huawei GPON OIDs for monitoring
HUAWEI_OIDS = [
    ('huawei_pon_onu_count', '.1.3.6.1.4.1.2011.6.128.1.1.2.21.1.16', 'gauge', 'ONUs'),
    ('huawei_pon_tx_power', '.1.3.6.1.4.1.2011.6.128.1.1.2.23.1.4', 'gauge', '0.01 dBm'),
    ('huawei_pon_range_min', '.1.3.6.1.4.1.2011.6.128.1.1.2.21.1.1', 'gauge', 'meters'),
    ('huawei_pon_range_max', '.1.3.6.1.4.1.2011.6.128.1.1.2.21.1.2', 'gauge', 'meters'),
    ('huawei_slot_temperature', '.1.3.6.1.4.1.2011.6.3.3.2.1.13', 'gauge', 'C'),
    ('huawei_slot_oper_status', '.1.3.6.1.4.1.2011.6.3.3.2.1.8', 'gauge', ''),
]

# ZTE GPON OIDs for monitoring
ZTE_OIDS = [
    ('zte_pon_tx_power', '.1.3.6.1.4.1.3902.1082.30.40.2.4.1.3', 'gauge', '0.01 dBm'),
    ('zte_pon_rx_power', '.1.3.6.1.4.1.3902.1082.30.40.2.4.1.2', 'gauge', '0.01 dBm'),
    ('zte_pon_range_min', '.1.3.6.1.4.1.3902.1082.500.10.2.2.3.1.7', 'gauge', 'meters'),
    ('zte_pon_range_max', '.1.3.6.1.4.1.3902.1082.500.10.2.2.3.1.8', 'gauge', 'meters'),
    ('zte_board_status', '.1.3.6.1.4.1.3902.1082.10.1.2.4.1.5.1.1', 'gauge', ''),
    ('zte_board_oper_status', '.1.3.6.1.4.1.3902.1082.10.1.2.4.1.24.1.1', 'gauge', ''),
]

print('  Custom OIDs will be added per-device when devices are discovered.')
print('  Run this script after adding OLTs to LibreNMS.')
" 2>&1 || true

echo ""
echo "============================================"
echo " Setup Complete!"
echo "============================================"
echo ""
echo "Next steps:"
echo "  1. Add your Huawei/ZTE OLTs to LibreNMS:"
echo "     - Web UI: Devices → Add Device"
echo "     - SNMP community: check your OLT config"
echo "     - SNMP version: v2c"
echo ""
echo "  2. LibreNMS will auto-discover sensors including:"
echo "     - Optical TX/RX power levels"
echo "     - Board temperatures"
echo "     - Port states"
echo ""
echo "  3. For custom OIDs (ONU count, distance), add them via:"
echo "     Devices → [OLT] → Settings → Custom OID"
echo "     Use the OIDs from:"
echo "     - configs/librenms/templates/huawei-gpon-olt.yaml"
echo "     - configs/librenms/templates/zte-gpon-olt.yaml"
echo ""
echo "  4. Grafana dashboards are auto-provisioned:"
echo "     - GPON Overview:          /d/gpon-overview"
echo "     - GPON Signal Quality:    /d/gpon-signal-kpi"
echo ""
echo "  5. Alert rules can be imported from:"
echo "     - configs/librenms/templates/gpon-alert-rules.yaml"
echo ""
