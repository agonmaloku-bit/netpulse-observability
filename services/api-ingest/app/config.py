from functools import lru_cache

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    app_name: str = "netpulse-api-ingest"
    app_version: str = "0.1.0"
    api_token: str = Field(default="change_me", validation_alias="API_TOKEN")
    clickhouse_host: str = Field(default="localhost", validation_alias="CLICKHOUSE_HOST")
    clickhouse_port: int = Field(default=8123, validation_alias="CLICKHOUSE_PORT")
    clickhouse_database: str = Field(default="monitoring", validation_alias="CLICKHOUSE_DATABASE")
    clickhouse_user: str = Field(default="default", validation_alias="CLICKHOUSE_USER")
    clickhouse_password: str = Field(default="", validation_alias="CLICKHOUSE_PASSWORD")


@lru_cache
def get_settings() -> Settings:
    return Settings()
