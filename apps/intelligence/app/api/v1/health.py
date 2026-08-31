from datetime import datetime, timezone

from fastapi import APIRouter, Depends
from pydantic import BaseModel

from app.core.config import Settings, get_settings

router = APIRouter(tags=["health"])


class HealthResponse(BaseModel):
    status: str
    service: str
    version: str
    environment: str
    timestamp: str


@router.get("/health", response_model=HealthResponse)
def health(settings: Settings = Depends(get_settings)) -> HealthResponse:
    """Liveness/readiness check.

    Phase 1 has no database/queue dependency for this service yet (the
    crawler/SEO/AI engines land in later phases), so this only reports
    that the process itself is up. Once this service gains real
    dependencies, extend this the same way apps/api's HealthController
    does -- actually check each one, don't just assume "ok".
    """
    return HealthResponse(
        status="ok",
        service=settings.service_name,
        version=settings.api_version,
        environment=settings.environment,
        timestamp=datetime.now(timezone.utc).isoformat(),
    )
