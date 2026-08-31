from app.geo.schemas import CompetitorContext, GeoBusinessContext
from tests.agents.conftest import ScriptedProvider, gateway_with

__all__ = ["ScriptedProvider", "gateway_with"]


def make_business(**overrides) -> GeoBusinessContext:
    defaults = dict(business_name="Acme", domain="acme.com", competitors=[])
    defaults.update(overrides)
    return GeoBusinessContext(**defaults)


def make_competitor(**overrides) -> CompetitorContext:
    defaults = dict(name="Widgetco", domain="widgetco.com")
    defaults.update(overrides)
    return CompetitorContext(**defaults)
