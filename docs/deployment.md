# Deployment

Deployment notes for Docker Compose MVP, production hardening, secrets, backups, network access, and service operations.

## Public URL

The management platform is intended to be published at:

```text
https://ims.ictility.com
```

Recommended reverse proxy routing:

```text
/           -> web-admin:8091
/grafana    -> grafana:3000
/zabbix     -> zabbix-web:8080
/api        -> api-ingest:8090, if remote agents must post through the public domain
```

The default Docker Compose stack includes an Nginx reverse proxy on port `80` using [configs/reverse-proxy/nginx.conf](../configs/reverse-proxy/nginx.conf). For Cloudflare, point `ims.ictility.com` at this host and enable the proxy. For production, prefer Cloudflare Full or Full Strict SSL with an origin certificate, or place a TLS-capable reverse proxy in front of this stack.

Cloudflare should proxy `ims.ictility.com` to the server reverse proxy. Keep Zabbix, Grafana, ClickHouse, and ingestion endpoints behind Cloudflare Access, VPN, IP allowlists, or equivalent controls before exposing them to the internet.

Required environment settings:

```text
PUBLIC_BASE_URL=https://ims.ictility.com
GRAFANA_PUBLIC_URL=https://ims.ictility.com/grafana
ZABBIX_PUBLIC_URL=https://ims.ictility.com/zabbix
WEB_ADMIN_USERNAME=admin
WEB_ADMIN_PASSWORD=<strong-password>
ZABBIX_API_URL=http://zabbix-web:8080/api_jsonrpc.php
ZABBIX_API_TOKEN=<preferred-zabbix-api-token>
```

Prefer `ZABBIX_API_TOKEN` for the web admin service. Use `ZABBIX_USERNAME` and `ZABBIX_PASSWORD` only for initial lab setup or when API tokens are not yet configured.

See [production-runbook.md](production-runbook.md) for generated `.env` handling, service startup, and verification commands.
