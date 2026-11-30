# Dialog — Results module implementation plan

Prepared: 2026-11-30. Status: Results backend implemented; frontend acceptance and the explicitly listed upstream dependencies remain pending.

## Source and scope

Source: [Akalar muloqoti — Results technical specification](https://docs.google.com/document/d/1VslmEuZ-y96QHBwG7ldB4Jc1yG2C-5W6KT22-W4Ckg8/edit?tab=t.rrhk6qsrvtgf), tab `t.rrhk6qsrvtgf`, sections 1–10, read on 2026-11-30. The written requirements take precedence over the illustrative screenshots and demo numbers.

The user has selected only the Results module. This plan covers its backend, necessary analytics storage, API documentation, tests, and the frontend integration contract. It records the frontend acceptance work separately because this checkout has no business Results application.

Keep Laravel 13, PHP 8.4, PostgreSQL, the modular monolith, BIGINT keys, Sanctum and `/api/v1/business/organizations/{organization}`. Map the source's `studyId` to the existing `Survey`; do not introduce a Study aggregate or survey versioning. Existing published survey structure remains immutable.

Excluded: billing, prices, budgets for rewards, wallets, payouts, MyID/KYC, VPN/GPS checks, quality-review workflows, recording, public distribution, new survey question types and audience admission/quotas enforcement. Results may consume existing metadata or targets when available; their absence is an explicit unavailable state, not a reason to build those other modules.

## Baseline before the expansion

| Area | Existing implementation | Required extension |
| --- | --- | --- |
| Scope | One survey under an organization | Organization-wide overview/list/export with optional survey; question analysis requires one survey |
| Filters | One status and one participation locale | Shared validated date, status/language arrays, geography, demographics, device, channel and question-answer filters |
| Overview | Started/completed/in-progress counts, completion rate | Nullable rates and reasons, average completion duration, trend, audience composition, optional target/quota data and honest drop-off availability |
| Questions | Choice/rating distributions; latest 50 text values | State counts, denominators, text search/pagination, segment comparison and question catalogue |
| Geography | No catalogue or participation region metadata | Stable area IDs, historical metadata and geographic aggregate API |
| Responses | 20 per page, starts descending, account name/email | 25 per page, stable sort, response ID search, duration, metadata and privacy-focused Resources |
| Detail | Existing answers only | Ordered complete question list with structured answer and evidence-based display state |
| Export | Synchronous response CSV, BOM and formula neutralization | Scope preview, response and aggregate CSV, shared filters/search/segments, explicit columns and empty-result handling |
| Permissions | All result operations use organization `view` | Explicit aggregate/detail/export policy abilities, reused across API and capability output |

Main files to extend: `app/Modules/Results`, Results routes in `routes/api/v1/business.php`, `docs/API-RESULTS.md`, and `tests/Feature/SurveyResultsAndExportTest.php`. Minimal participation instrumentation belongs in existing Participation Actions; avoid broad controller refactors outside this task.

## Rules and dependencies fixed for planning

1. A participation remains the unique counted attempt. Resume, Back, retries and completion retries do not create additional attempts or analytics counts.
2. All reports and exports share one authorized participation selection. Local response search and map metric controls are additional explicit scopes; they do not silently alter overview KPIs.
3. One field's selected values combine with OR; different fields combine with AND. Choice-answer filtering matches any selected option. Empty arrays impose no restriction. Unknown metadata has an explicit selectable representation; it is not silently omitted.
4. Dates select `started_at` using Asia/Tashkent calendar boundaries, inclusive dates represented as a half-open UTC interval. A complete date pair is required for a custom range; reject reversed/invalid ranges. Both trend series group by start date, with Monday as the weekly boundary.
5. Return numeric zero only for a known zero. Return `null` plus a stable reason when a metric cannot be computed. A status selection containing only one of the two participation statuses disables completion-rate calculations in overview and geography.
6. Use answerers as the choice-percentage denominator, with numerator and denominator returned. Preserve valid `0` values. Multiple-choice percentages may exceed 100%. Do not round intermediate calculations.
7. Default Results response rows exclude names, email, phone and account identifiers. `JAV-` is a presentation label derived from the existing participation ID, with a minimum four-digit padding; it is not a public access token or a new primary key. Search accepts the label or its numeric substring case-insensitively.
8. Separate aggregate, individual-response, response-export and aggregate-export abilities in policies. Initially preserve existing organization/admin access through those abilities; do not invent a new role matrix or introduce a generic permissions framework. Capability output must come from the same policies. Cover denied abilities in tests.
9. Preserve existing selected-locale resolution. Historical author content comes from the immutable published survey. Never manufacture a version identifier for this MVP.
10. Preview creates no real participation. Provide an explicit way to exclude any deliberately seeded demo/internal-test attempts from production analytics. Demo fixtures stay in the isolated test database or an explicitly designated demo scope; never seed them into live surveys implicitly.
11. Keep the existing five question types. A rating scale of 0–10 is not automatically NPS. NPS and matrix examples are unavailable until their actual question types are implemented by a separate task; do not claim those acceptance examples pass in this task.
12. Profile snapshots, geographic data and event evidence must be truthful. Do not backfill historical demographic values from a user's current profile, infer GPS/IP from missing data, invent channels or split district totals into random hotspots.

## Stage 1 — Contract and compatibility

- [x] Specify request/response contracts and explicit unavailable reasons in `docs/API-RESULTS.md` before implementing the queries.
- [x] Add organization-level Results scope with nullable survey selection, while retaining organization ownership checks on every survey, participation, question and option.
- [x] Reuse current survey-scoped endpoints where practical. Add organization Results endpoints only for capabilities the nested routes cannot express, such as all-survey overview and listing.
- [x] Document old-to-new filter aliases (`status`, `participation_locale`) and reject conflicting scalar/array forms instead of silently preferring one.
- [x] Document intentional response changes: nullable metrics, 25-row default, reduced personal data, and detail states. Update consumers/tests rather than silently changing their assumptions.
- [x] Define filter catalogue, overview, question catalogue/analysis/text, geography, response list/detail, export preview and export contracts; keep FormRequests, Queries and Resources responsible for their existing architectural layers.

Deliverable: one reviewable contract, including capability and availability fields, with example success, empty, invalid-filter and denied responses.

## Stage 2 — Analytics metadata and evidence

- [x] Add forward migrations for only the Results-required metadata: stable geographic catalogue references and nullable participation-time demographic/device/channel data. Use relational keys for shared catalogues and a bounded documented snapshot for historical values where appropriate.
- [x] Freeze known metadata when the participation starts; do not overwrite it on resume or later profile edits. Validate category IDs and geographic parent-child relationships. Missing upstream profile/channel data remains null.
- [x] Capture device category through a documented source and allow unknown. Capture channel only when an existing trusted source supplies it; do not implement collectors or trust an arbitrary client claim as verified origin.
- [x] Define minimal persisted question/page presentation evidence for new participations, distinct from the mutable Back navigation stack. API delivery alone must not be described as proof of actual browser display; document any frontend acknowledgement needed for that evidence.
- [x] Make presentation recording idempotent and reconcile active-path states transactionally when earlier answers change. Preserve existing answer cleanup and count an attempt once per question state.
- [x] For legacy attempts without sufficient evidence, return `unknown`; do not run current branching rules at report time to invent a historical display event.
- [x] Keep drop-off unavailable until an explicit abandonment rule and reliable last-displayed step exist. `in_progress` and inactivity alone are not a documented abandonment decision. Do not invent a timeout or change completion lifecycle as part of this plan.
- [x] Represent target/quota availability explicitly. Read configured targets if an authoritative source exists; otherwise return unavailable and hide their cards. Do not build audience eligibility, quotas enforcement or a target editor here.

Deliverable: historical metadata and question-state evidence contracts, with safe null behavior for every field missing in current records.

## Stage 3 — Shared filters and catalogue

- [x] Extend the common participation query for selected survey(s), dates, status/language arrays, region/local area, gender, age group, employment, income band, device, channel and question-option filters.
- [x] Validate catalogue values and relationships. Reject cross-survey options, cross-organization survey IDs and incompatible region/local-area pairs; never ignore an invalid filter and return a wider dataset.
- [x] Add authorized searchable catalogues for surveys, areas/children, known demographic categories, languages, devices, channels, questions and options. Publish availability when a category source is absent.
- [x] Allow local-area search without selecting a parent region; return parent labels to distinguish duplicate names. Reuse authoritative demographic category IDs when that source exists. Permit question-answer filters only for single/multiple choice in one selected survey; selecting a question without options does not activate the filter.
- [x] Keep display locale independent of participation-language filters.
- [x] Add bounded pagination and whitelisted sort fields with stable secondary ID ordering. Keep response-ID search separate from common filters.
- [x] Return total matching attempts independently of page size. Avoid duplicate attempts from metadata/answer joins using appropriate exists queries or distinct identity selection.

Deliverable: all report queries select the same attempts for the same common filter object.

## Stage 4 — Overview and audience composition

- [x] Implement starts, completions, in-progress counts, nullable completion rate, and average recorded duration for completed attempts only. Missing duration is not zero.
- [x] Implement daily/weekly starts and completions grouped by start date in Asia/Tashkent. Fill gaps inside the requested series; return an empty state for a wholly empty selection. Document an all-time series policy without silently dropping old data.
- [x] Calculate audience distributions from filtered completed attempts with explicit unknown buckets and denominators.
- [x] Keep optional target/quota progress survey-wide and independent of common result filters. Preserve real counts above a target; expose capped display progress separately from raw ratios.
- [x] Return top-three drop-off rows only with sufficient recorded abandonment/display evidence; otherwise return the documented unavailable reason.

Deliverable: overview cards/trend/audience API with clear filtered versus whole-survey scope.

## Stage 5 — Questions and response details

- [x] Return searchable questions in page/question order; require one survey for question analysis.
- [x] Implement evidence-based shown, answered, unanswered, logic-skipped, not-reached and unknown counts, with definitions for incomplete attempts and changed branches. Their state totals must be consistent without double counting.
- [x] Define the state accounting explicitly: shown is a subtotal of answered and shown-but-unanswered, not another mutually exclusive bucket. Separately account for skipped, not-reached and unknown attempts. Retain an unknown display state when an answer alone cannot prove the full display history.
- [x] Preserve single/multiple-choice and rating calculations, returning numerators/denominators and null averages when there are no values.
- [x] Replace the fixed latest-50 text sample as the only reading interface with authorized search and pagination. Aggregate-only access returns counts without individual text.
- [x] Compare two different values of one supported segment dimension within the same common selection. Return each segment's n and percentage-point difference; zero denominator means no computable difference. Explain conflicts with current filters without altering them.
- [x] Implement response-ID search, started/duration sorting, null durations last, metadata, stable pagination and the all-survey survey label.
- [x] Return all questions for response detail in immutable survey order, with display state and structured selected options/text/rating; retain valid zero answers. Exclude invalidated answers after branch changes.

Deliverable: question analysis, segment comparison, response list and readable detail payloads for supported question types.

## Stage 6 — Geographic analysis

- [x] Select a verifiable open geographic source during implementation; record its license, version and attribution, and map its area identifiers to the catalogue. Verify facts against that source rather than copying screenshot credits.
- [x] Keep Tashkent city/province and same-name city/district entities distinct. Provide national and regional drill-down; missing geometry never removes a row from the geographic table.
- [x] Include Karakalpakstan and return Uzbek catalogue labels. Default the map metric to completed counts and national table ordering to completed counts descending with a stable tie-breaker; expose parent totals and an option-share column for its corresponding metric.
- [x] Implement completed-count, completion-rate and selected-option-share metrics. Include numerator, denominator, unit and data-availability state.
- [x] Reject or disable an option-share metric when the same question is already constrained by the common answer filter; explain the conflict. Map metric question controls do not change common selection.
- [x] Aggregate parent rates from parent counts, not averages of child rates. Include unknown-region and known-region/unknown-local-area totals in reconciliation.
- [x] Keep map drill-down separate from common geography filters. Expose aggregated public-place points only when verified public coordinates and corresponding aggregate data exist. Never expose respondent coordinates.
- [x] Keep geographic totals functional when frontend geometry loading fails. If low-sample marking is enabled, use one configured threshold consistently across report, map and export.

Deliverable: map-ready geographic API and documented geometry/identifier contract; visual rendering is frontend work.

## Stage 7 — Export

- [x] Add export preview with authorized scope, filters, matched count, explicit columns, type and format. Recheck permissions and selection when downloading; preview is not an authorization grant or a guaranteed frozen dataset.
- [x] Export all matching attempts, not the current page. Apply local ID search only when explicitly included by the responses-tab export scope.
- [x] Add question aggregate CSV with counts, percentages, denominators and segment labels; exclude individual text and personal data from aggregate files.
- [x] Preserve UTF-8 BOM and formula neutralization for all user-controlled cells. Use documented ordering, display locale and date/time conventions.
- [x] Return a structured empty-selection error instead of an apparently successful empty download. Do not offer XLSX without an implementation.
- [x] Keep synchronous batched/streamed export initially; measure it on representative data. Use the existing Redis queue only if volume requires a job/status/download contract, with ownership rechecked on access.

Deliverable: response and aggregate CSV that reconcile with the corresponding report selection.

## Stage 8 — Verification and handoff

- [x] Add isolated fixtures for 120 starts / 96 completions / 80%, a 266-second average duration, geographic totals of 118/96 plus unknown 2/0, and Namangan 8/6 with Chust 4/3, Namangan district 3/2 and Namangan city 1/1. Derive every output from the same fixture, not hardcoded response values.
- [x] Add tests for inclusive Tashkent date boundaries, weekly boundaries, OR/AND filters, unknown values, unsupported filters, option membership and organization isolation.
- [x] Test null-versus-zero metrics, single-status rate disabling, valid zero answers, multi-choice denominators, text privacy and export permissions.
- [x] Test snapshot immutability, display evidence retries, changed branches, unknown legacy states, preview exclusion and unavailable drop-off.
- [x] Test segment conflicts/zero denominators, map metric conflicts, parent/child totals, missing geometry and unknown geographic buckets.
- [x] Test 25-row pagination, stable sorting, numeric duration sorting/nulls last, ID search scope, all-row exports, CSV formulas and empty exports.
- [x] Run relevant PostgreSQL feature/unit tests, Pint and PHPStan on PHP 8.4; broaden to the existing full suite once the integrated changes are ready. Verify query counts/indexes on representative data.
- [x] Update `docs/API-RESULTS.md`, frontend integration examples and generated API documentation. Mark only implemented and tested tasks complete in the root checklist.
- [ ] Demonstrate survey selection → filters → question/segment analysis → geographic drill-down → detail → filtered CSV. Record which steps were API-tested and which were verified in an actual frontend.

## Frontend integration acceptance

This is required for full visual acceptance of the source specification, but belongs in the existing business frontend checkout when available. Its framework remains unchanged/unselected by this backend plan.

| Source requirement | Frontend responsibility |
| --- | --- |
| Organization/survey changes | Clear stale survey-specific state and open detail; prevent old requests from overwriting new results |
| Filter panel | Applied versus temporary values, Apply/Clear/Cancel/Esc, chips, presets, dependent areas and persistent filters across tabs |
| Overview/questions | Loading/empty/error states, scoped target explanations, charts, segment controls and localized formatting |
| Map | Licensed real geometry, metric legend/tooltips, drill-down/breadcrumb, fullscreen, accessible table fallback and explicit Apply area filter |
| Responses | 25-row pagination, column visibility, keyboard row activation, read-only detail, focus/scroll restoration and escaped plain text |
| Export | Preview scope/columns/count, actual supported format, disabled empty/denied states and truthful retry/error feedback |
| Accessibility/layout | Keyboard navigation, focus return, text alternatives to colors and responsive panels/tables |

Additional UI acceptance details from the source must remain explicit in the frontend handoff:

- [ ] Preserve the existing business navigation and organization selector. On organization change clear all old scope/state; on survey change clear only survey-specific question/option/segment choices while keeping compatible common filters.
- [ ] Date presets include today; All time clears both bounds. Show dates as DD.MM.YYYY and response timestamps as DD.MM.YYYY, HH:mm in Asia/Tashkent. Show integers as 80% and fractional percentages as 86,7%, using unrounded numbers for calculation.
- [ ] Keep panel title/action buttons visible while its body scrolls. Show the number of active additional filter fields; chips remove applied filters across all four tabs. Removing a region clears its dependent local-area selections. Offer parents alongside same-name search results.
- [ ] Keep the overview mini-map national. Opening the full map transfers its selected metric and common filters. Map drill-down alone does not filter other tabs; reset-to-country does not clear applied geography chips.
- [ ] Use a metric-appropriate sequential palette, units/denominators in legends/tooltips, distinct unknown/zero states and visible small-place aggregates at zoom. Provide breadcrumb, zoom and fullscreen controls without inventing administrative boundaries or respondent locations.
- [ ] Hide the response tab and individual text/export actions when denied. Use clickable/keyboard-accessible rows without a separate View/eye column. Show metadata unknown labels and human-readable durations; preserve the table's search, filters, sort, page and scroll when closing detail.
- [ ] Reset response pagination when filters/search/sort change. Column visibility does not change filtering or silently determine exported columns. The export preview lists its own columns and applied local search explicitly.
- [ ] Keep existing layout space while loading; distinguish no survey responses from no filter matches, and offer filter reset for the latter. Display detail failures inside the open panel, preserve the geographic table on geometry failure, and use truthful export error/retry states. Do not render the prototype's Reconnecting message as product UI.
- [ ] Use plain text for respondent content, readable lists/chips for choice answers and localized state labels for missing answers. Keep panel close/actions usable on small screens and restore focus to the opening control.

## Dependencies for complete source parity

These source requirements are accounted for but are not implemented by declaring their data unavailable. They remain visible dependencies under the user's Results-only scope and the current architecture rules.

| Requirement | Exact behavior to preserve | Dependency |
| --- | --- | --- |
| NPS results | 0–10 distribution and n; detractors 0–6, passives 7–8, promoters 9–10; score = promoter percentage minus detractor percentage; only an actual NPS question uses this calculation | NPS authoring, validation and answer storage in a separate question-type task |
| Matrix results/detail | Counts/percentages by row and option, each row's own answerer denominator, readable row answers in detail | A defined matrix question/answer contract in a separate question-type task |
| Target/quota cards | Target only for one survey and positive target; remaining = max(target − collected, 0); survey-wide values ignore Results filters. Preserve demo target 96/150 = 64%, remaining 54, and quotas 26/30 and 16/30 in isolated fixtures | Authoritative configured targets/quotas; their management and admission enforcement are excluded |
| Live demographic/geographic segments | Participation-time categories/area IDs; profile edits do not reclassify old results; no inferred values | An upstream profile/data source and agreed category catalogue, plus metadata capture from Stage 2 |
| Verified display/drop-off | Actually shown states, one last-step drop-off per abandoned attempt, no drop-off from a skipped or optional unanswered question | Frontend display evidence and an explicit abandonment policy; absent data uses the source's unavailable/unknown behavior |
| Channel reporting | Known source channel or unknown; source labels include Dialog link, Email and QR | Existing trusted distribution metadata; building distribution remains excluded |
| Full visual acceptance | All four tabs, filter interactions, geography rendering, panels and accessible responsive behavior | The existing business frontend checkout and integration verification |

Treat these as explicit remaining dependencies in delivery reports. The Results backend may be delivered with the source's permitted unavailable states, but that is not proof that every illustrated end-to-end capability works.

## Source section coverage

| Source section | Plan coverage |
| --- | --- |
| 1: scope/access/demo isolation | Rules 1, 8 and 10; Stages 1–3 and 8; frontend scope reset |
| 2: shared filters and panel behavior | Rules 2–4; Stage 3; frontend details |
| 3: overview/KPIs/trend/drop-off/audience/mini-map | Stage 4; metadata/evidence in Stage 2; frontend and dependency tables |
| 4: questions/states/types/segments | Stage 5; state evidence in Stage 2; explicit NPS/matrix dependencies |
| 5: geography/metrics/drill-down/reconciliation | Stage 6; shared area filters in Stage 3; frontend map behavior |
| 6: response search/list/detail | Stage 5; privacy rules; frontend detail/table behavior |
| 7: export types/scope/format/privacy | Stage 7; policy abilities and frontend preview |
| 8: API responsibility and contracts | Stages 1–3; shared Queries/Resources and frontend handoff |
| 9: loading/errors/empty/accessibility/responsiveness | Frontend acceptance; Stage 8 verification |
| 10: acceptance scenarios and demonstration | Stage 8 and the acceptance traceability table below |

## Source acceptance traceability

| Source acceptance test | Planned coverage | Dependency/limit |
| --- | --- | --- |
| 1: KPIs/time/target | Stages 4 and 8 | Target display needs configured target data |
| 2: date presets/range | Stages 3 and 8; frontend | Preset UI belongs to frontend |
| 3: combined filters/panel | Stages 2–4 and 8; frontend | Real demographics/device need captured metadata |
| 4: completed-only rate | Stages 4, 6 and 8 | Must return unavailable rate, not 100% |
| 5: quota progress | Stages 4 and 8; frontend | Conditional on authoritative quotas; no quota editor/enforcement |
| 6: answers/hidden states | Stages 2, 5 and 8 | Legacy evidence may be unknown |
| 7: segment comparison | Stages 3, 5 and 8 | Missing segment source is unavailable |
| 8–9: geographic drill-down/apply | Stages 3, 6 and 8; frontend | Requires real catalogue/geometry and captured area IDs |
| 10–11: map metrics/reconciliation | Stages 6 and 8 | Unknown metadata stays outside plotted areas |
| 12: ID/detail/panel restoration | Stages 5 and 8; frontend | NPS/matrix demo rendering remains dependent on excluded question types |
| 13: complete export selection | Stages 7 and 8; frontend | Export preview does not freeze later data changes |
| 14: organization isolation | Stages 1, 3, 5, 7 and 8; frontend | Policy checks on every resource and download |
| 15: geometry failure/empty filters | Stages 4, 6 and 8; frontend | Geometry error must leave the data table usable |

## Implementation record — 2026-11-30

The backend now has organization/all-survey Results routes, shared filters, snapshot fields, typed persisted display states and an owner-only display acknowledgement, overview/trends/audience, supported question/segment/text analysis, privacy-focused response Resources, geographic aggregation and source GeoJSON, catalogue import, export preview and both CSV formats. `docs/API-RESULTS.md` documents the actual contract and deployment steps. HTML/OpenAPI and Postman artifacts are regenerated; the ready-to-import collection retains its existing environment/token setup.

Geometry is bundled from the pinned OCHA/HDX snapshot with source labels, source PCODE parent references, attribution and a reproducible converter. Only isolated test databases were migrated/imported during validation; a live deployment must run the forward migration and `results:import-areas` explicitly.

The completed backend checkboxes include the documented unavailable behavior where the source permits it. They do not claim NPS/matrix, targets/quotas, demographic/profile integration, channel tracking, abandonment policy, real business frontend rendering, or a verified display history before the frontend adopts acknowledgements. Those dependencies and the visual acceptance checkboxes remain open.

Validation: the final full suite on PHP 8.4.13 and PostgreSQL passed 161 tests / 1451 assertions. Pint passed and PHPStan reported zero errors. Response relationship query growth is tested with 1 versus 25 rows from a 30-attempt dataset; the new survey/start/ID index supports the shared selection/sort path. OpenAPI Results authentication/query placement, CSV/GeoJSON content types and the importable Postman request identities/default filters were checked. Source geography identity/parent relationships and reimport stability are tested. Business frontend rendering and production deployment were not exercised.

## Completion boundaries

Frontend handoff update (2026-11-30): `FRONTEND-RESULTS-INTEGRATION.md` is the single-file Uzbek integration guide. At the user's request, Results JSON now follows Laravel Resource `data` wrapping and `data`/`meta`/`links` pagination; geographic rows use `data.areas`, detail uses `data` without a participation wrapper, and ACK returns `data.recorded`. Existing Results URL aliases use the same convention. Project error envelopes and native CSV/GeoJSON are preserved. Pagination links retain applied query filters. The full updated suite passed 162 tests / 1489 assertions; Pint/PHPStan passed. This intentionally supersedes the earlier raw response shape described in the initial implementation record.

The backend work is complete only when its contracts, migrations, Queries/Resources, supported calculations, documented unavailable states, authorization and relevant tests are implemented. Every missing-data dependency must be explicit in the API and handoff.

Do not describe this as full visual acceptance until the business frontend passes its own checks. Do not mark NPS/matrix, live quota/target data, real demographic capture, or verified question-display/drop-off evidence complete merely because an unavailable state is supported. These are recorded integration/dependency limits, not hidden completed work. No question currently prevents planning or starting the independent backend stages; resolve concrete data-source and frontend integration choices at their corresponding stage before claiming those capabilities work end to end.
