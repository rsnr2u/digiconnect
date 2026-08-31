# Task / Action System

*As of: 2026-08-28 (Phase 13 -- Production Hardening).*

## Why this phase, not earlier

spec §30 "Task / Action System" and spec §50's V1 Definition of Done
item 17 ("Convert opportunities into tasks") were never built in Phases
1-12 -- a genuine gap, not a disclosed deferral like spec §13's AI
Recommendation Engine. Closed here as part of "production hardening"
being read to include "finish what V1 actually requires," not only
infrastructure concerns.

## What exists

```text
Opportunity (spec §12, Phase 6)
        |
POST .../opportunities/{opportunity}/convert-to-task (Manager+)
        |
        v
Task (spec §30) -- type inferred from the opportunity's own type
        |            (TaskType::forOpportunityType(), a documented
        |            assumption mapping spec §12's 10 opportunity types
        |            onto spec §30's coarser 9-action list), title/
        |            description copied over, status starts Recommended
        v
PATCH .../tasks/{task}/status -- a real, server-enforced lifecycle
   (TaskStatus::allowedTransitions(), same "display is not a gate"
   pattern as ContentDocumentStatus/OpportunityStatus): Recommended ->
   Queued -> In Progress -> Awaiting Approval -> Completed, Dismissed/
   Failed reachable from any non-terminal state.
```

**There is no standalone "create a task from nothing" endpoint** --
spec §50's V1 DoD item is specifically "convert opportunities into
tasks," not a general-purpose to-do list. `opportunity_id`/`website_id`
are on the `tasks` table (nullable/required respectively) so this could
extend to other real trigger points later without a schema change, but
none exist yet.

## What a task does *not* do

Nothing in this project automatically **executes** a task's action
(e.g. an "Optimize Metadata" task doesn't itself rewrite metadata).
Spec §30 asks for tracking a recommendation through a real status
lifecycle, not automation -- building a fake "run this task" button that
doesn't do anything real would violate CLAUDE.md "do not create fake
implementations." A task's type/title tells a human what to go do
(generate the content, add the schema, ...) using the real tooling this
project already has for that (the Content Engine, the Internal Linking
Engine, ...); moving the task's own status is a separate, honest record
of "someone did this," not the action itself.

## API (spec §33)

```text
POST  /api/v1/websites/{website}/opportunities/{opportunity}/convert-to-task   Manager+
GET   /api/v1/websites/{website}/tasks                                         member (status filter)
PATCH /api/v1/websites/{website}/tasks/{task}/status                           Manager+
```
