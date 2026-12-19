# Dialog backend — Implementation plan

Agents should mark `[x]` only after the implementation and relevant tests are complete.

## Phase 0 — Bootstrap and standards

- [x] Create/verify Laravel 13 project on PHP 8.4.
- [x] Configure PostgreSQL.
- [x] Configure Redis connection, cache/queue as required.
- [x] Install/configure Laravel Sanctum.
- [x] Establish `/api/v1` route structure.
- [x] Create module directory convention.
- [x] Configure Pint.
- [x] Configure static analysis.
- [x] Add baseline CI workflow.
- [x] Add standard API error envelope.

## Phase 1 — Identity and organization

- [x] Implement user registration with email/password.
- [x] Require business or participant at registration, migrate existing accounts, return the stored type in auth responses, enforce API access by type and document the frontend changes with regression tests.
- [x] Implement login/logout/me.
- [x] Include the current user's organizations and membership roles in `/auth/me`, with an empty list for users without memberships and organization-isolation tests.
- [ ] Implement password reset if included by current product task. No reset endpoints/actions exist yet.
- [x] Add platform locale (`uz`, `ru`, `en`).
- [x] Add platform role (`user`, `admin`).
- [x] Create organizations.
- [x] Create organization membership model.
- [x] Business onboarding creates organization + owner membership atomically.
- [x] Separate user registration from organization onboarding; require a unique string INN for new organizations, preserve legacy records, and update frontend contracts and regression tests.
- [x] Implement organization membership authorization/policies.
- [x] Add tests for organization isolation and admin privilege.

## Phase 2 — Survey builder foundation

- [x] Create `surveys` migration/model.
- [x] Add survey status enum.
- [x] Add survey selected locales/default locale.
- [x] Store survey localized title/description/welcome/thank-you content as JSONB.
- [x] Validate selected locale set (`uz`, `ru`, `en`).
- [x] Require survey title for every selected locale on create.
- [x] Create `survey_pages`.
- [x] Create `survey_questions`.
- [x] Create `survey_question_options`.
- [x] Implement initial question types.
- [x] Implement question settings validation.
- [x] Implement page/question/option reorder operations.
- [x] Implement copy/delete operations where specified.
- [x] Prevent edits outside editable survey states.
- [x] Implement builder Resources returning translation maps.
- [x] Add builder feature tests.

## Phase 3 — Localization completeness and preview

- [x] Implement `SurveyTranslationValidator`.
- [x] Return structured missing-translation errors.
- [x] Implement preview using production validation/flow logic without real analytics records.
- [x] Implement `SurveyFlow` with linear navigation.
- [x] Implement `AnswerValidator` foundation.
- [x] Add tests for all selected-language validation.

## Phase 4 — Moderation and publishing

- [x] Create `survey_moderations`.
- [x] Implement `SurveyPublishValidator`.
- [x] Implement submit-for-review action.
- [x] Implement admin moderation list/detail.
- [x] Implement approve action.
- [x] Implement request-changes action with comment.
- [x] Implement allowed status transition guards.
- [x] Implement activate/publish behavior.
- [x] Ensure active structure is immutable.
- [x] Write important audit records.
- [x] Add moderation/transition tests.

## Phase 5 — Respondent participation

- [x] List active surveys, filter by the authenticated respondent's own participation status before pagination, and show localized survey details with read-only access tests.
- [x] Search the displayed respondent survey title by case-insensitive substring and preserve search and status in pagination links.
- [x] Support respondent cards and filters for difficulty, estimated minutes and advertised UZS amount, organization name, question type badge and available slots. Reserve a slot once per non-test start. The displayed amount does not trigger payment or wallet operations.
- [x] Create `participations`.
- [x] Add unique `(survey_id, user_id)` constraint.
- [x] Store participation locale.
- [x] Create `answers`.
- [x] Create `answer_options`.
- [x] Implement start/resume participation.
- [x] Return first page through `SurveyFlow`.
- [x] Implement save-page-answers endpoint/action.
- [x] Validate only applicable questions.
- [x] Persist page answers atomically.
- [x] Return backend-calculated `next` destination.
- [x] Implement complete action idempotently.
- [x] Block completed-answer editing.
- [x] Add ownership/security tests.
- [x] Add duplicate-submit tests.

## Phase 6 — Basic results and export

- [x] Implement participation list for business.
- [x] Implement participation detail/answers.
- [x] Implement started/completed counts.
- [x] Implement completion rate.
- [x] Implement single-choice distribution.
- [x] Implement multiple-choice distribution.
- [x] Implement rating distribution/average.
- [x] Implement text answer list.
- [x] Add locale/filter support required by UI.
- [x] Implement CSV export respecting filters.
- [ ] Queue export if it becomes heavy. Current CSV export is synchronous and loads participations in batches.

## Phase 7 — Hardening

- [x] Temporarily allow all CORS origins by default (2026-11-14 product request), preserve credentialed responses and API authorization, and verify arbitrary-origin preflight and error responses.
- [x] Keep application configuration loadable without the development-only Scribe package; cover missing-package and installed-package configuration behavior.
- [x] Configure localhost/loopback frontend CORS, explicit production origins, credentialed preflight and API error-response regression tests.
- [x] Review indexes using real query patterns.
- [x] Add rate limiting where appropriate.
- [x] Review N+1 queries.
- [x] Add/verify audit coverage for critical operations.
- [x] Verify sensitive-data logging rules.
- [ ] Verify production queue worker configuration on the actual server (runbook exists).
- [ ] Verify scheduler configuration on the actual server (runbook exists).
- [x] Add backup/restore runbook.
- [x] Run full end-to-end acceptance flow.

## Documentation/code audit — 2026-10-19

Details and explicit architecture conflicts: `docs/AUDIT-DOCS-CODE.md`.

- [x] Enforce persisted-answer validation and transactional/idempotent completion.
- [x] Serialize duplicate starts and participation writes; prevent stale-model completed-answer updates.
- [x] Use typed `SurveyFlow` destinations in respondent and preview responses.
- [x] Validate answer payload types, distinct choice IDs and integer rating bounds.
- [x] Validate effective question settings and block empty/impossible pages before review.
- [x] Resolve rating labels and validate configured page/rating label translations.
- [x] Make submit/decision/publication retries safe and preserve surveys with history.
- [x] Share result filters with CSV and restrict business result user profile fields.
- [x] Add CSV BOM and formula neutralization.
- [x] Correct integration guides for actual auth, enums, payloads and response keys.
- [ ] Reconcile moderation-round storage with the event schema without losing existing history.
- [ ] Reconcile audit column/action naming and user-agent coverage with the architecture document.
- [ ] Complete remaining controller-to-Action/FormRequest and Query/Resource extraction.

## MVP conditional logic — approved 2026-10-19

- [x] Define the MVP rule/operator contract and update the previous deferred-scope decisions.
- [x] Add survey rule storage and participation visited-page history with a forward migration.
- [x] Add authorized read/atomic-replace builder endpoints with editable-state guards and audit coverage.
- [x] Validate survey-local references, type-specific operators, earlier-page visibility and forward-only navigation.
- [x] Implement AND/OR conditions, deterministic priorities and linear fallback in SurveyFlow.
- [x] Implement conditional visibility, page branching and early completion.
- [x] Validate only applicable questions and prevent submission of unvisited/skipped pages.
- [x] Remove newly hidden/skipped persisted answers after route-changing edits and preserve result/export consistency.
- [x] Implement actual-history Back with ownership, active-state and completion guards.
- [x] Use the same logic in stateless preview and revalidate rules before review/publication.
- [x] Add feature/operator regression tests.

## API acceptance audit — 2026-10-20

- [x] Exercise registration/login/logout with real Bearer tokens through multilingual builder, conditional preview, moderation/publication and respondent completion.
- [x] Cover all five question types, AND/OR, navigation priority, Back, resume, branch-change cleanup and results/export in the authenticated journey.
- [x] Fix normalized-email uniqueness, optional password confirmation, validated device names and duplicate/non-list reorder payloads with regression tests.
- [x] Check reached-page authorization before answer validation and preserve its stable flow error code.
- [x] Connect configured auth/API rate limits to routes and preserve HTTP retry headers in structured errors.

## Preview / participation navigation parity — 2026-11-01

- [x] Share the `current_step`, typed `next`, nullable `next_step` and `can_complete` envelope across preview and in-progress participation navigation.
- [x] Return localized, visibility-filtered next-page payloads from preview validation without validating unanswered destination questions.
- [x] Add stateless backend-calculated preview Back with earlier-answer context and form restoration.
- [x] Verify response parity for linear flow, hidden required questions, branching, priority, early completion and Back without preview analytics writes; update frontend and generated API documentation.

## Results module expansion — scoped 2026-11-30

Only the Results specification is selected for this work. Detailed stages, source acceptance mapping and explicit dependencies are in `docs/RESULTS-IMPLEMENTATION-PLAN.md`. Other source-document modules remain outside this task. These checkboxes track implementation, not completion of the planning document.

- [x] Stage 1: define Results contracts, organization/all-survey scope, explicit policy abilities and compatibility changes.
- [x] Stage 2: add Results metadata snapshots and reliable display-state evidence; document unknown legacy data and unavailable upstream capabilities.
- [x] Stage 3: implement common validated filters, authorized catalogues, stable pagination and isolated response search.
- [x] Stage 4: implement overview metrics, daily/weekly trends, audience composition and conditional target/quota/drop-off output.
- [x] Stage 5: implement supported question analysis, text pagination, segment comparison and privacy-focused response list/detail.
- [x] Stage 6: implement geographic catalogue integration, drill-down aggregates, map metrics and missing-area reconciliation.
- [x] Stage 7: implement export preview, filtered response CSV and aggregate CSV with shared selection and permission checks.
- [x] Stage 8: complete Results acceptance fixtures, regression tests, quality checks, API documentation and frontend handoff.

Frontend visual acceptance and unavailable upstream features must be reported separately; do not mark this expansion complete merely because backend endpoints exist.

Backend validation on PHP 8.4.13 / PostgreSQL: 161 tests, 1451 assertions passed; Pint passed; PHPStan reported zero errors. Generated OpenAPI query/auth contracts and the importable Postman collection were checked. Frontend visual acceptance and the explicit upstream dependencies remain open in the detailed plan. Live database migration/catalogue import were not performed.

### Results frontend handoff and response normalization — 2026-11-30

- [x] Standardize Results JSON objects under `data`, paginated collections under `data`/`meta`/`links`, geographic rows under `data.areas`, and display acknowledgements under `data`; preserve project error envelopes and native CSV/GeoJSON media types.
- [x] Preserve common filters in pagination links and cover object/list/detail/text/legacy response contracts with regression tests.
- [x] Provide the complete Uzbek frontend handoff in `docs/FRONTEND-RESULTS-INTEGRATION.md`, including every Results endpoint, requests, responses, filters, permissions, errors, file downloads, display acknowledgements and portable fetch examples.

Response normalization validation: 162 tests / 1489 assertions passed on PHP 8.4.13 and PostgreSQL; Pint and PHPStan passed. The guide's JSON/JavaScript examples and HTTP routes were checked. This does not mark frontend visual acceptance or upstream dependencies complete.

## Future phases — do not implement until explicitly approved

- [ ] Same-page reactive visibility, nested groups and additional advanced operators.
- [ ] Distinct screening/disqualification status and analytics (MVP early completion is implemented).
- [ ] Piping/carry-forward/randomization/scoring.
- [ ] Survey versioning.
- [ ] Public collectors/links/invitations/embed.
- [ ] Advanced audience targeting/quotas.
- [ ] MyID/KYC.
- [ ] Payments/rewards/payouts.
- [ ] Advanced question catalogue.
- [ ] Interview module.
- [ ] Usability-testing module.
