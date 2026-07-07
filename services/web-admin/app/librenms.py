import logging
from typing import Any

import httpx

from app.config import Settings

logger = logging.getLogger("netpulse.librenms")


class LibreNMSApiError(RuntimeError):
    pass


class LibreNMSClient:
    def __init__(self, settings: Settings) -> None:
        self.base_url = settings.librenms_api_url.rstrip("/")
        self.token = settings.librenms_api_token
        self.timeout = settings.librenms_request_timeout_seconds

    def _headers(self) -> dict[str, str]:
        return {
            "X-Auth-Token": self.token,
            "Content-Type": "application/json",
        }

    def _request(self, method: str, path: str, json: dict | None = None) -> Any:
        url = f"{self.base_url}{path}"
        try:
            response = httpx.request(
                method,
                url,
                json=json,
                headers=self._headers(),
                timeout=self.timeout,
            )
        except httpx.HTTPError as exc:
            raise LibreNMSApiError(f"LibreNMS API request failed: {exc}") from exc

        body = response.json()
        if response.status_code >= 400:
            msg = body.get("message", response.text)
            raise LibreNMSApiError(f"LibreNMS API error ({response.status_code}): {msg}")
        return body

    def add_device(
        self,
        hostname: str,
        snmp_version: str,
        community: str = "",
        port: int = 161,
        display: str = "",
        authlevel: str = "",
        authname: str = "",
        authpass: str = "",
        authalgo: str = "",
        cryptopass: str = "",
        cryptoalgo: str = "",
    ) -> dict:
        """Add a device to LibreNMS via API."""
        payload: dict[str, Any] = {
            "hostname": hostname,
            "port": port,
            "force_add": True,
        }

        if display:
            payload["display"] = display

        if snmp_version in ("1", "v1"):
            payload["version"] = "v1"
            payload["community"] = community
        elif snmp_version in ("2c", "v2c"):
            payload["version"] = "v2c"
            payload["community"] = community
        elif snmp_version in ("3", "v3"):
            payload["version"] = "v3"
            payload["authlevel"] = authlevel or "noAuthNoPriv"
            if authname:
                payload["authname"] = authname
            if authpass:
                payload["authpass"] = authpass
            if authalgo:
                payload["authalgo"] = authalgo
            if cryptopass:
                payload["cryptopass"] = cryptopass
            if cryptoalgo:
                payload["cryptoalgo"] = cryptoalgo
        else:
            payload["version"] = "v2c"
            payload["community"] = community

        logger.info("Adding device to LibreNMS: %s (version=%s)", hostname, payload.get("version"))
        return self._request("POST", "/api/v0/devices", json=payload)

    def list_devices(self) -> list[dict]:
        """List all devices from LibreNMS."""
        result = self._request("GET", "/api/v0/devices")
        return result.get("devices", [])

    def delete_device(self, hostname: str) -> dict:
        """Delete a device from LibreNMS."""
        return self._request("DELETE", f"/api/v0/devices/{hostname}")

    def get_device(self, hostname: str) -> dict | None:
        """Get a single device by hostname."""
        try:
            result = self._request("GET", f"/api/v0/devices/{hostname}")
            return result.get("devices", [None])[0] if result.get("devices") else None
        except LibreNMSApiError:
            return None


_librenms_client: LibreNMSClient | None = None


def get_librenms_client(settings: Settings) -> LibreNMSClient:
    global _librenms_client
    if _librenms_client is None:
        _librenms_client = LibreNMSClient(settings)
    return _librenms_client
