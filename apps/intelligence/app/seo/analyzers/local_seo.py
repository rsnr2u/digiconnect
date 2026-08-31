"""LocalSeoAnalyzer (spec §11/§23) -- feeds the DIGICONNECT Score's
previously-null "Local SEO" subscore for businesses that have actually
declared themselves local (spec §7 `business_type`). Deterministic,
same shape as every other analyzer here.

Distinct from `app.opportunities.detectors.local_seo.LocalSeoOpportunityDetector`,
which turns the same kind of signal into an actionable `Opportunity` row
-- this one produces findings that feed the numeric score, mirroring how
SchemaAnalyzer (score) and SchemaOpportunityDetector (opportunity) are
two separate but related pieces already in this codebase.

Only computed when `business_type` is declared at all -- an undeclared
business type leaves this subscore `available: false` rather than
silently scoring against local-business fields (address/phone/hours)
nobody was ever asked to fill in for, say, a pure SaaS product with no
physical presence (CLAUDE.md "no invented precision").

Does not take the uniform `Analyzer` Protocol shape (`analyze(url,
pages)`) since it genuinely needs an extra input the other 7 analyzers
don't (the website's own declared local-business fields, which live on
`websites`, not on any crawled page) -- called directly by
`app.seo.engine.analyze_website`, not registered in the generic
`_ANALYZERS` list, rather than adding an unused parameter to every other
analyzer's signature (spec §41 "prefer simple architecture over
unnecessary abstraction").
"""

from __future__ import annotations

from app.seo.schemas import Finding, PageInput, WebsiteLocalContext

_LOCAL_BUSINESS_SCHEMA_TYPES = {"LocalBusiness", "Restaurant", "Store", "ProfessionalService", "Organization"}


class LocalSeoAnalyzer:
    category = "local_seo"

    def analyze(self, website_url: str, pages: list[PageInput], website: WebsiteLocalContext) -> list[Finding]:
        if not website.business_type:
            return []

        findings: list[Finding] = []

        if not website.address:
            findings.append(Finding(
                category=self.category, severity="high", page=None,
                issue="No business address is declared for this website.",
                recommendation="Add a physical business address (spec §23) -- required for local search visibility and LocalBusiness schema.",
                score_impact=15,
            ))
        if not website.phone:
            findings.append(Finding(
                category=self.category, severity="high", page=None,
                issue="No business phone number is declared for this website.",
                recommendation="Add a business phone number (spec §23) -- required for NAP (name/address/phone) consistency and LocalBusiness schema.",
                score_impact=15,
            ))
        if not website.opening_hours:
            findings.append(Finding(
                category=self.category, severity="medium", page=None,
                issue="No opening hours are declared for this website.",
                recommendation="Add opening hours (spec §23) so LocalBusiness schema and Google Business Profile data can be complete.",
                score_impact=8,
            ))
        if not website.service_areas:
            findings.append(Finding(
                category=self.category, severity="low", page=None,
                issue="No service areas are declared for this website.",
                recommendation="List the areas this business serves (spec §23) to support local landing pages and local targeting.",
                score_impact=5,
            ))

        has_business_schema = any(
            isinstance(item, dict) and item.get("@type") in _LOCAL_BUSINESS_SCHEMA_TYPES
            for page in pages
            for item in page.structured_data
        )
        if not has_business_schema:
            findings.append(Finding(
                category=self.category, severity="high", page=None,
                issue="No crawled page has LocalBusiness (or related) structured data.",
                recommendation="Add LocalBusiness JSON-LD (name, address, phone, opening hours) to the homepage or a dedicated contact/location page.",
                score_impact=20,
            ))

        return findings
