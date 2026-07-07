from functools import lru_cache

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    app_name: str = "netpulse-web-admin"
    app_version: str = "0.1.0"

    admin_username: str = Field(default="admin", validation_alias="WEB_ADMIN_USERNAME")
    admin_password: str = Field(default="change_me", validation_alias="WEB_ADMIN_PASSWORD")

    public_base_url: str = Field(default="https://ims.ictility.com", validation_alias="PUBLIC_BASE_URL")
    grafana_public_url: str = Field(default="https://ims.ictility.com/grafana", validation_alias="GRAFANA_PUBLIC_URL")
    zabbix_public_url: str = Field(default="https://ims.ictility.com/zabbix", validation_alias="ZABBIX_PUBLIC_URL")
    librenms_public_url: str = Field(default="https://ims.ictility.com/librenms", validation_alias="LIBRENMS_PUBLIC_URL")

    zabbix_api_url: str = Field(default="http://zabbix-web:8080/api_jsonrpc.php", validation_alias="ZABBIX_API_URL")
    zabbix_api_token: str = Field(default="", validation_alias="ZABBIX_API_TOKEN")
    zabbix_username: str = Field(default="Admin", validation_alias="ZABBIX_USERNAME")
    zabbix_password: str = Field(default="zabbix", validation_alias="ZABBIX_PASSWORD")
    zabbix_request_timeout_seconds: float = Field(default=15.0, validation_alias="ZABBIX_REQUEST_TIMEOUT_SECONDS")

    librenms_api_url: str = Field(default="http://librenms:8000/librenms", validation_alias="LIBRENMS_API_URL")
    librenms_api_token: str = Field(default="", validation_alias="LIBRENMS_API_TOKEN")
    librenms_request_timeout_seconds: float = Field(default=30.0, validation_alias="LIBRENMS_REQUEST_TIMEOUT_SECONDS")

    clickhouse_host: str = Field(default="clickhouse", validation_alias="CLICKHOUSE_HOST")
    clickhouse_port: int = Field(default=8123, validation_alias="CLICKHOUSE_PORT")
    clickhouse_database: str = Field(default="monitoring", validation_alias="CLICKHOUSE_DATABASE")
    clickhouse_user: str = Field(default="default", validation_alias="CLICKHOUSE_USER")
    clickhouse_password: str = Field(default="", validation_alias="CLICKHOUSE_PASSWORD")


@lru_cache
def get_settings() -> Settings:
    return Settings()
