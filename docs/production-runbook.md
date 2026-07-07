# Production Runbook

## Environment File

Production-style credentials are stored in:

```text
/home/netpulse-observability/.env
```

The file is intentionally not committed and is protected with mode `600`.

Generated values include:

- `POSTGRES_PASSWORD`
- `GRAFANA_ADMIN_PASSWORD`
- `API_TOKEN`
- `WEB_ADMIN_PASSWORD`
- `CLICKHOUSE_PASSWORD`
- `ZABBIX_PASSWORD`

To rotate a value, edit `.env`, then recreate the affected service with Docker Compose. Do not paste secrets into tickets, chat, or documentation.

## Public Access

The reverse proxy listens on port `80` and expects Cloudflare to route:

```text
https://ims.ictility.com
```

Routes:

```text
/        web-admin
/grafana Grafana
/zabbix  Zabbix
/api     api-ingest
```

Use Cloudflare Access, firewall rules, VPN, or IP allowlists before exposing the admin interfaces broadly.

## Start And Stop

Start the stack:

```bash
cd /home/netpulse-observability
docker compose up -d --build
```

Stop the stack:

```bash
cd /home/netpulse-observability
docker compose down
```

Check status:

```bash
cd /home/netpulse-observability
docker compose ps
```

## Apply ClickHouse Migrations

```bash
cd /home/netpulse-observability
scripts/apply-clickhouse-migrations.sh
```

The script loads `.env` automatically and can run through the Dockerized ClickHouse client.

## Verification

```bash
curl -fsS http://127.0.0.1/health
curl -fsS http://127.0.0.1:8090/health
curl -fsS http://127.0.0.1:8091/health
```

The Zabbix exporter is not enabled by default yet. It is behind the `zabbix-export` Compose profile until the exporter implementation is completed:

```bash
docker compose --profile zabbix-export up -d zbx-exporter
```
