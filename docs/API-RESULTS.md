# Dialog Results API

Frontend integration in Uzbek, including complete requests/responses: [FRONTEND-RESULTS-INTEGRATION.md](FRONTEND-RESULTS-INTEGRATION.md).

Updated 2026-11-30. Results-only implementation of the [source specification](https://docs.google.com/document/d/1VslmEuZ-y96QHBwG7ldB4Jc1yG2C-5W6KT22-W4Ckg8/edit?tab=t.rrhk6qsrvtgf).

## Deployment and scope

Run the forward migration with the normal deployment workflow, then explicitly load the geographic catalogue:

```sh
php artisan migrate
php artisan results:import-areas
```

The importer is repeatable by source code, retains BIGINT identities and rejects reparenting an existing area. It does not seed respondents, surveys or answers. The bundled OCHA/HDX snapshot has 14 region-level and 199 local-area records; provenance, license, source vintage and reproduction steps are in [SOURCE.md](../database/data/results/SOURCE.md). Source codes link geometry to the catalogue; API filters use catalogue BIGINT IDs.

Base URL: `/api/v1/business/organizations/{organization}/results`. All endpoints require Sanctum authentication and backend-validated organization access. Omit `survey_id` for all surveys in this organization; select one survey for question/segment analysis and aggregate export. There is no new Study aggregate or survey version.

Existing survey-scoped summary, question aggregate, participation list/detail and export URLs remain operational through the same Queries/Resources. Their intentional contract changes are: a standard `data` envelope, `data`/`meta`/`links` pagination, nullable metrics, default 25 records, privacy-focused responses, complete ordered question detail and revised CSV columns. Frontends must adopt these changes.

## JSON response convention

All successful Results JSON objects (including old survey-scoped URLs) use `{"data": {...}}`. Response detail has its row directly under `data`, without an extra `participation` key. Paginated response/text collections use native Laravel API Resources: `{"data": [...], "meta": {...}, "links": {"first": ..., "last": ..., "prev": ..., "next": ...}}`. Pagination links preserve the current query filters. Geographic report rows are `data.areas`, avoiding a second ambiguous `data` array inside the payload. Domain nested lists such as `data.trend.data` retain their documented meaning.

Display ACK uses `{"data":{"recorded":true}}`. Errors retain the project's HTTP 4xx/5xx `{"error":{"code":...,"message":...,"fields":...}}` envelope. CSV and GeoJSON remain their native representations with their proper Content-Type. Existing auth/other-module contracts are outside this Results-only normalization.

## Permissions

Policies expose `viewResults`, `viewResponses`, `exportResponses` and `exportResults`. The initial mapping preserves existing organization membership/admin access; these are distinct abilities, not new global roles. Catalogue capability output uses these same policies. Individual text/detail/list and response export require their respective individual permissions. Aggregate access never returns private text. Every resource belongs to the authorized organization and selected survey; export preview is not a grant to download later.

## Endpoints

| Method/path relative to base | Behavior |
| --- | --- |
| GET catalogue | Authorized surveys, areas/parents, ordered questions/options, configured categories, availability and capabilities |
| GET summary | Starts/completions/in-progress, completion rate, average duration, trend, audience and explicit optional-data availability |
| GET questions/{question} | Supported question aggregate, state counts, denominators and optional segment comparison; requires survey_id |
| GET questions/{question}/answers | Paginated searchable text values; requires survey_id and individual-response permission |
| GET geography | National/parent-area totals and map metric; drill-down does not change common filters |
| GET geometry | Licensed source GeoJSON, with geometry_level=region or local; Content-Type application/geo+json |
| GET responses | Filtered, searchable, sortable response page |
| GET responses/{participation} | Read-only ordered structured detail; optional survey_id narrows ownership scope |
| GET export-preview | Scope, filters, columns, matched_count, availability and supported format |
| GET export | CSV download after rechecking permissions and selection |

The canonical filter names are snake_case. The camelCase object in the source was a proposal, not an additional accepted API format. Unknown query/body parameters and invalid IDs/categories return HTTP 422 `VALIDATION_ERROR`; unsupported filters are never silently discarded.

## Common filters

| Parameter | Contract |
| --- | --- |
| survey_id | Nullable BIGINT; must belong to the route organization. On old survey-scoped routes it must match that route |
| started_from, started_to | Both nullable for all time; otherwise both YYYY-MM-DD with from <= to. Select by started_at using inclusive Asia/Tashkent calendar dates |
| timezone | Optional, only Asia/Tashkent |
| statuses[] | Empty/omitted means both; values in_progress, completed |
| languages[] | Empty/omitted means all; stored participation locales uz, ru, en |
| region_ids[], local_area_ids[] | Catalogue IDs or the literal unknown; validate levels and parent relationships |
| genders[], age_groups[], employments[], income_bands[] | Configured category IDs or unknown; authoritative shared vocabulary is in config/results.php |
| device_types[] | mobile, desktop, tablet or unknown |
| channels[] | dialog_link, email, qr or unknown |
| question_id, option_ids[] | One selected survey, a single/multiple-choice question and its option IDs. Question alone is inactive; nonempty options require a question |
| locale | Label display locale uz/ru/en, independent of participation-language filtering |

Values within one field combine with OR; different fields combine with AND. Choice-answer filtering matches at least one selected option. Unknown selects SQL NULL and does not mean all values. Question filters and exports see only currently persisted applicable answers; route-changing writes remove invalidated answers.

Legacy `status` and `participation_locale` remain aliases for one-element `statuses` and `languages`. Combining an alias with its array equivalent is an error.

A range 2026-10-01 through 2026-10-31 is the UTC interval [2026-09-30 19:00:00, 2026-10-31 19:00:00). Frontend 7/30-day presets include today. All time clears both bounds.

## Overview

`trend_period=day|week` defaults to day. Both trend series group by participation start date in Asia/Tashkent; weeks start Monday. In a nonempty selection, missing dates between selected bounds are zero-filled. Without date bounds, the series covers the first through last matched start bucket; a wholly empty selection returns an empty series. No implicit recent-only cutoff is applied.

Representative summary fields:

```json
{
  "data": {
    "survey_id": 1,
    "started_count": 120,
    "completed_count": 96,
    "in_progress_count": 24,
    "completion_rate": 80,
    "completion_rate_reason": null,
    "average_duration_seconds": 266,
    "trend": {
      "period": "day",
      "timezone": "Asia/Tashkent",
      "data": []
    },
    "audience": {},
    "target": {
      "available": false,
      "reason": "TARGET_NOT_CONFIGURED"
    },
    "quotas": {
      "available": false,
      "reason": "QUOTAS_NOT_CONFIGURED"
    },
    "drop_off": {
      "available": false,
      "reason": "ABANDONMENT_NOT_RECORDED",
      "data": []
    }
  }
}
```

Completion rate is null with `ALL_STATUSES_REQUIRED` when exactly one status is selected, and null with `NO_DATA` when no attempts match. Average duration uses completed attempts with nonnegative recorded completed_at - started_at; missing duration is not zero. Audience groups use filtered completed attempts, explicit unknown groups, count, denominator and percentage. Values are not rounded for later calculations; the frontend formats display percentages.

Target/quota management and an abandonment policy do not exist in this task. Their unavailable fields are intentional. In-progress attempts are not classified as drop-off.

## Questions, text and segments

All aggregates return question_id, type, resolved title, total_responses and denominator. Choice distributions have option_id, label, count, denominator and percentage. Percentages divide by answerers for this question; multiple-choice percentages can sum above 100%. Rating has average and every configured rating value's distribution. No answers means null average/percentage. A 0–10 rating is not automatically NPS. NPS/matrix authoring and answer formats remain outside this task.

Persisted display-state counts distinguish shown, skipped, not_reached and unknown. `states.answered` is the number of current answers, including legacy answers whose display evidence is unknown. `shown_answered` is the intersection with verified shown evidence; `unanswered = shown - shown_answered`. Shown is a subtotal, not an extra mutually exclusive status. An answer does not manufacture missing historical display evidence.

Text questions return counts and `text_access`, not a fixed array of private samples. Use the answers endpoint with `text_search` (case-insensitive literal substring, including "0"), page and per_page. Its rows contain response_id and text; render as escaped plain text.

For supported choice/rating questions, set `segment_dimension` and exactly two distinct `segment_values[]`. Dimensions: region_id, local_area_id, gender, age_group, employment, income_band, device_type, channel, locale. Each result uses its own answerer denominator. Differences are percentage points. A common-filter conflict returns `EXCLUDED_BY_FILTER` for that segment without changing filters. Empty segment denominators yield no computed differences. Text does not produce fabricated segment percentages/sentiment.

## Responses and detail

Response list controls are `search`, `sort=started_at|duration`, `direction=asc|desc`, `page`, and `per_page` (default 25, maximum 100). Default order is newest start then highest ID. Duration sorting is numeric with nulls last in either direction. Pagination uses Laravel API Resource `data`, `meta` and `links`; counts/page settings live in `meta`, and first/last/prev/next links preserve filters.

Response labels are `JAV-` plus the existing ID padded to a minimum four digits. The ID remains BIGINT. Search accepts a full or partial label or numeric part, case-insensitively. It applies only to responses, plus exports explicitly opting in; it does not filter overview/question/geography queries.

Rows include id, response_id, survey_id/title, locale/status, ISO timestamps, duration_seconds, timezone, region/local-area IDs and labels, device_type and channel. They omit account user_id, name, phone and email. Missing metadata is null.

Detail uses the common `data` envelope with no extra `participation` key. Its answers array includes every question in page/question order with question_id/title/type, page_id, position, display_state, answer_state, text_value, number_value and selected_options (ID/label). Preserve valid zero answers. Absent answers are distinguished as unanswered, skipped, not_reached or unknown; skipped answers cannot expose an invalidated value. Survey content comes from the immutable published survey, not an invented version record.

## Geography

Controls: optional parent_id, `metric=completed_count|completion_rate|option_share` (default completed_count), and metric_question_id/metric_option_id for option_share. The latter require a valid choice question/option in one survey. Common filters apply; drill-down itself is not a common geography filter.

Report area rows are in `data.areas`. Each area has catalogue ID/code/name, parent_id, geometry_id and source attribution, started/completed counts, numerator/denominator, value, completion_rate and data_state. Completed-count maps use count units; other metrics use percent. Zero completions with known starts is a known zero; no starts or no applicable answer denominator means null/NO_DATA. Parent rates use parent counts, not an average of child percentages.

An option-share map with a common answer filter on the same question is disabled with `REMOVE_SAME_QUESTION_FILTER`. A single selected status disables completion-rate maps. National rows default to completed counts descending; IDs stabilize ties. `total` includes all selected attempts, while `unknown` reconciles unknown region at national level or unknown local area inside a region. An area missing geometry still has a data row.

GeoJSON Feature.id / properties.area_code match catalogue code/geometry_id. Features are real source administrative shapes, with source vintage/license attached. No private coordinates or invented hotspot points are returned. Public-place hotspot data is explicitly unavailable. The low_sample field is disabled by default (null threshold); do not enable a low-sample UI/export convention without agreeing its shared reporting contract.

## CSV

`export_type=responses|questions` defaults to responses. Only csv is implemented. Preview returns the explicit columns, common filters, optional local search, matched attempt count, and scope; it is recalculated at download time, not a frozen dataset. Zero matches disables preview and download returns HTTP 422 `NO_MATCHING_RESPONSES`.

Response exports include all selected attempts in stable ID order, not just the current page. `include_search=1` explicitly applies the responses-tab ID search. Changing UI-visible columns does not change the file. Columns are Response ID, Survey ID, Survey, Status, Locale, Started At, Completed At, Duration (seconds), Region, Local area, Device, Channel, then separate Q{id}: title columns in survey/page/question order. No account identifiers are exported. ISO timestamps retain their UTC offset; the UI renders Asia/Tashkent.

Question exports require one survey and aggregate-export permission. Columns: Question ID, Question, Type, Segment, Value, Count, Percentage, Denominator, Reason. Active segments have separate labeled rows, including an explicit reason when a segment is excluded by a filter or lacks an answer denominator. Text questions export answer counts only, never individual text. Both formats preserve UTF-8 BOM and neutralize spreadsheet-formula prefixes in user-authored cells. Response-export labels use the requested display locale, or each survey's default when omitted; detail panels retain the participation's own locale.

Export is synchronous and batch-loads attempts by 100; the assembled CSV still consumes memory proportional to file size. Queued exports are not claimed as implemented.

## Analytics capture and frontend handshake

New participations enable analytics tracking and freeze device category from the initial User-Agent; resume does not change it. Unrecognized/missing agents remain unknown. No profile, distribution, location or demographic values are inferred. There is no new public metadata-write endpoint; trusted upstream integrations can populate the nullable participation-time metadata through their domain Actions when they exist.

After actually rendering visible questions, the respondent frontend sends:

```http
POST /api/v1/respondent/participations/{participation}/pages/{page}/display
Content-Type: application/json

{"question_ids":[101,102]}
```

Only the owner may acknowledge the current active page's visible question IDs. Repeated acknowledgements preserve the initial shown_at. Returning a current_step or prefetched next_step alone never counts as a display. Preview never records display states.

Participation writes persist applicable-path state transactionally and clear answers made inapplicable by branching. Final completion records skipped terminal questions. Historical attempts without evidence remain unknown; reporting does not replay rules to invent past events. Display acknowledgements require frontend integration before verified shown metrics become populated.

## Delivery boundaries

Backend APIs do not implement the four-tab business UI. Frontend filter Apply/Cancel/chips, stale-request protection, mini-map/drill-down, charts, accessibility, loading/empty/error states and export dialogs are tracked in RESULTS-IMPLEMENTATION-PLAN.md.

Real demographics, authoritative targets/quotas, abandonment decisions, channel capture and NPS/matrix results remain explicit dependencies. Unavailable output does not mean these upstream features were implemented. Billing, MyID, rewards, VPN/GPS and other source-document modules are outside this change.
