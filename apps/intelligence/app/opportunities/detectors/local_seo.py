from __future__ import annotations

from app.opportunities.schemas import FindingInput, Opportunity, PageSummaryInput, WebsiteContext

# Not an exhaustive schema.org taxonomy -- LocalBusiness has many
# subtypes (Restaurant, Store, ProfessionalService, ...). This is a
# deliberately conservative check: it only flags the opportunity when
# NONE of these appear anywhere on the site, so it never fires a false
# positive against a site that already has some form of business schema.
_LOCAL_BUSINESS_TYPES = {"LocalBusiness", "Restaurant", "Store", "ProfessionalService", "Organization"}


class LocalSeoOpportunityDetector:
    """Spec §23: local businesses need their business info machine-
    readable. Only fires for a website that has actually declared itself
    a local business (spec §7's business_type) -- never invented, never
    assumed.

    Phase 9 extends the original schema-presence check with two more
    real, evidenced checks: NAP (name/address/phone/hours) completeness
    of the website's own declared profile, and "local landing page"
    coverage -- a declared service area that never appears in any
    crawled page's URL or headings is a genuine, measurable content gap
    (spec §23 "local landing pages"), not an invented one.
    """

    def detect(
        self,
        website_url: str,
        website: WebsiteContext,
        pages: list[PageSummaryInput],
        findings: list[FindingInput],
    ) -> list[Opportunity]:
        if website.business_type != "local_business":
            return []

        opportunities: list[Opportunity] = []

        has_business_schema = any(
            isinstance(item, dict) and item.get("@type") in _LOCAL_BUSINESS_TYPES
            for page in pages
            for item in page.structured_data
        )

        if not has_business_schema:
            opportunities.append(Opportunity(
                type="local_seo_opportunity",
                title="Add LocalBusiness structured data",
                description="This is a local business, but no crawled page has LocalBusiness (or a related) schema.org markup.",
                evidence=["No page's structured data included a LocalBusiness-family @type."],
                priority="high",
                impact="high",
                difficulty="easy",
                estimated_effort="low",
                recommended_action="Add LocalBusiness JSON-LD (name, address, phone, opening hours) to the homepage or a dedicated contact/location page.",
                page_url=None,
            ))

        missing_nap = [
            label for label, value in (("address", website.address), ("phone", website.phone))
            if not value
        ]
        if not website.opening_hours:
            missing_nap.append("opening hours")

        if missing_nap:
            opportunities.append(Opportunity(
                type="local_seo_opportunity",
                title="Complete your business NAP information",
                description=f"This local business is missing: {', '.join(missing_nap)}.",
                evidence=[f"Website profile has no declared {field}." for field in missing_nap],
                priority="high",
                impact="high",
                difficulty="easy",
                estimated_effort="low",
                recommended_action="Add the missing NAP (name/address/phone/hours) fields to the website profile -- required for consistent local search signals.",
                page_url=None,
            ))

        all_page_text = " ".join(
            f"{page.url} {' '.join(h for hs in page.headings.values() for h in hs)}".lower()
            for page in pages
        )
        for area in website.service_areas:
            if area.strip() and area.strip().lower() not in all_page_text:
                opportunities.append(Opportunity(
                    type="local_seo_opportunity",
                    title=f'Create a local landing page for "{area}"',
                    description=f'This business declares "{area}" as a service area, but no crawled page mentions it.',
                    evidence=[f'"{area}" does not appear in any crawled page URL or heading.'],
                    priority="medium",
                    impact="medium",
                    difficulty="medium",
                    estimated_effort="medium",
                    recommended_action=f'Create a dedicated local landing page targeting "{area}" (spec §23).',
                    page_url=None,
                ))

        return opportunities
