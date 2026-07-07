import secrets

from fastapi import Depends, FastAPI, Header, HTTPException, status

from app.config import Settings, get_settings
from app.models import CustomEventRequest, GponOntStatusRequest, MtrRunRequest, SyntheticResultRequest
from app.repository import ClickHouseIngestRepository, IngestRepository

app = FastAPI(title="Netpulse API Ingest", version="0.1.0")


def verify_bearer_token(
    authorization: str | None = Header(default=None),
    settings: Settings = Depends(get_settings),
) -> None:
    expected = f"Bearer {settings.api_token}"
    if authorization is None or not secrets.compare_digest(authorization, expected):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="invalid authorization token",
            headers={"WWW-Authenticate": "Bearer"},
        )


def get_repository(settings: Settings = Depends(get_settings)) -> IngestRepository:
    return ClickHouseIngestRepository(settings)


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.get("/version")
def version(settings: Settings = Depends(get_settings)) -> dict[str, str]:
    return {"name": settings.app_name, "version": settings.app_version}


@app.post("/api/v1/mtr/run", dependencies=[Depends(verify_bearer_token)])
def ingest_mtr_run(
    payload: MtrRunRequest,
    repository: IngestRepository = Depends(get_repository),
) -> dict[str, int | str]:
    inserted_runs, inserted_hops = repository.insert_mtr_run(payload)
    return {"status": "accepted", "inserted_runs": inserted_runs, "inserted_hops": inserted_hops}


@app.post("/api/v1/synthetic/result", dependencies=[Depends(verify_bearer_token)])
def ingest_synthetic_result(
    payload: SyntheticResultRequest,
    repository: IngestRepository = Depends(get_repository),
) -> dict[str, int | str]:
    inserted_results = repository.insert_synthetic_result(payload)
    return {"status": "accepted", "inserted_results": inserted_results}


@app.post("/api/v1/gpon/ont-status", dependencies=[Depends(verify_bearer_token)])
def ingest_gpon_ont_status(
    payload: GponOntStatusRequest,
    repository: IngestRepository = Depends(get_repository),
) -> dict[str, int | str]:
    inserted_onts = repository.insert_gpon_ont_status(payload)
    return {"status": "accepted", "inserted_onts": inserted_onts}


@app.post("/api/v1/events/custom", dependencies=[Depends(verify_bearer_token)])
def ingest_custom_event(
    payload: CustomEventRequest,
    repository: IngestRepository = Depends(get_repository),
) -> dict[str, int | str]:
    inserted_events = repository.insert_custom_event(payload)
    return {"status": "accepted", "inserted_events": inserted_events}
