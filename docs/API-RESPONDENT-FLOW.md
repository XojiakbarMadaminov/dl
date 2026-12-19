# Dialog respondent participation API

All participation endpoints require a Sanctum Bearer token for a `participant` account. Navigation is owned by the backend, not calculated by the client.

## Browse active surveys

- `GET /api/v1/respondent/surveys?lang=ru&page=1&per_page=20` returns `data` (an array), `links` and `meta`. Newest publications come first, with descending survey ID breaking ties. Page numbers start at 1. The page size defaults to 20 and accepts 1–100.
- `GET /api/v1/respondent/surveys/{survey}?lang=ru` returns one item under `data`. Missing and inactive surveys both return `404 NOT_FOUND`.

Use `GET /api/v1/respondent/surveys?search=xizmat&lang=uz` to find a case-insensitive substring in the displayed title. Only the resolved locale is searched, including the saved language of an existing participation. The query treats `%` and `_` literally. A blank or omitted search leaves the list unfiltered by title. The maximum length is 100 characters.

To filter the list, pass a single `participation_status` value (`not_started`, `in_progress` or `completed`). For example, `GET /api/v1/respondent/surveys?participation_status=in_progress` returns surveys the caller can resume. Omitting the filter returns all active surveys. The filter applies before pagination, so `meta.total` counts matches and page links preserve the selection.

The survey cards support combined filters such as `GET /api/v1/respondent/surveys?difficulty=easy&duration=5_to_15&min_reward=30000`.

| Query parameter | Accepted values |
| --- | --- |
| `difficulty` | `easy`, `medium`, `hard` |
| `duration` | `under_5` for less than 5 minutes, `5_to_15` inclusive, `over_15` for more than 15 minutes |
| `min_reward` | Nonnegative integer in UZS. Positive amounts are inclusive. Zero disables the filter. |

Omit a filter to include all values, including unknowns. A positive minimum excludes surveys without an advertised amount. All filters apply together before pagination. Display the count from `meta.total`.

Both reads require a Bearer token and leave participation and analytics unchanged. All query parameters are optional. Invalid values return `422 VALIDATION_ERROR`.

```json
{
  "data": {
    "id": 7,
    "title": "Отзывы",
    "description": "Оцените сервис",
    "organization_name": "Example Market",
    "survey_type": "multiple_choice",
    "difficulty": "easy",
    "duration_minutes": 10,
    "reward_uzs": 45000,
    "remaining_slots": 87,
    "can_start": true,
    "welcome_message": null,
    "locales": ["uz", "ru"],
    "default_locale": "uz",
    "locale": "ru",
    "published_at": "2026-10-19T10:00:00+00:00",
    "participation_id": null,
    "participation_status": "not_started"
  }
}
```

For `not_started`, the server uses `lang` (`uz`, `ru`, `en`) when available on the survey and otherwise uses `default_locale`. Pass the chosen `locale` in the start request. A GET never stores the preference.

For `in_progress` and `completed`, the caller's saved locale takes precedence and `participation_id` identifies their session. Completed surveys remain visible while active. Questions and answers are only available through the participation flow.

The type badge uses the survey's single question type (`single_choice`, `multiple_choice`, `rating`, `short_text`, `long_text`) or `mixed` for multiple types. Empty surveys have a null type. Duration, difficulty and the advertised UZS amount are nullable. Hide unknown values. No payments or credits are created.

An unlimited survey has `remaining_slots: null`. With a limit, each non-test participation reserves one place from its first start, including after completion. Use `can_start` for a new session and `participation_status=in_progress` for Resume. A full survey remains readable and resumable. If the last slot is taken between listing and starting, the start request returns `422 SURVEY_FULL`. Refresh the card.

## Start or resume

`POST /api/v1/respondent/surveys/{survey}/participate`

Optional body: `{"locale":"ru"}`. Omitting the locale uses the survey default for a new participation. A resumed participation retains its original locale.

A new or in-progress participation returns HTTP 201:

```json
{
  "participation_id": 14,
  "status": "in_progress",
  "locale": "ru",
  "survey": {"id": 1, "title": "Опрос", "welcome_message": null},
  "current_step": {
    "page": {"id": 10, "position": 1, "title": null, "description": null, "questions": []},
    "progress": {"current_step": 1, "total_steps": 2, "percent": 50, "is_first_page": true, "is_last_page": false},
    "next": {"type": "page", "id": 11}
  }
}
```

A published physical page must contain a question, but conditional visibility can result in an empty visible questions array. Save that page with `{"answers":{}}` to continue. All respondent-facing content, including rating endpoint labels, is resolved to strings rather than translation maps.

Starting again after completion returns HTTP 200 with the existing `participation_id`, `status: "completed"`, `locale`, `completed: true` and `thank_you_message`. It does not create another record. Surveys must be active to start/resume through this endpoint.

## Save page answers

`PUT /api/v1/respondent/participations/{participation}/pages/{page}`

`answers` is an object keyed by question ID. Values are direct scalars/arrays, **not** objects such as `{"option_id":501}`.

| Type | Value | Example |
| --- | --- | --- |
| single_choice | One integer option ID | `{"101":501}` |
| multiple_choice | Distinct integer option IDs | `{"103":[503,504]}` |
| rating | Integer inside configured bounds | `{"104":5}` |
| short_text / long_text | String | `{"105":"Ajoyib xizmat"}` |

```json
{"answers":{"101":501,"102":"Ajoyib xizmat"}}
```

Each save replaces this page's answer set atomically. Omitted/empty optional answers clear previously saved values. Required answers, option membership, distinct selections, min/max selections and text limits are validated. Invalid answers return HTTP 422 `INVALID_ANSWER` with `answers.{questionId}` fields; malformed envelopes return `VALIDATION_ERROR`.

Non-final page response:

```json
{
  "next": {"type":"page","id":11},
  "can_complete": false,
  "next_step": {
    "page": {"id":11,"position":2,"title":null,"description":null,"questions":[]},
    "progress": {"current_step":2,"total_steps":2,"percent":100,"is_first_page":false,"is_last_page":true},
    "next": {"type":"completed"}
  }
}
```

Every in-progress navigation response includes `current_step`, `next`, `next_step` and `can_complete`, matching stateless preview. Non-final saves include the submitted page as `current_step` and the destination page as `next_step`. Final saves contain `next: {"type":"completed"}`, `can_complete: true`, `next_step: null`, and `current_step` for that page. This destination indicates that the client can request completion; it does not finalize participation by itself.

**Contract change:** old integer/string `next` values are replaced by the typed destination above, consistently for preview and respondent flows.

## Resume saved work

`GET /api/v1/respondent/participations/{participation}`

An in-progress response includes `participation_id`, `status`, `locale`, the shared navigation fields, and `answers` keyed by question ID. Each saved answer contains `text_value`, `number_value`, and `option_ids`. Render `current_step` on start/read/Back and `next_step` after non-final saves. Read destinations and `can_complete` are provisional until current answers are submitted. A completed participation returns `completed: true` without a current page.

## Complete

`POST /api/v1/respondent/participations/{participation}/complete`

```json
{"completed":true,"status":"completed","thank_you_message":"Rahmat!"}
```

The survey must still be active and persisted answers must pass the same validation as a page save, including all required questions on the applicable path. The participation must reach that path's final page. Repeating completion returns HTTP 200 without changing the completion timestamp. Completed answers cannot be edited. Ownership is checked on every participation endpoint; access to someone else's participation returns HTTP 403.

## Conditional flow and Back

MVP supports visibility based on earlier pages, forward jumps, AND/OR and early completion without changing typed `next` destinations. Navigation returned by a read is provisional until the current answers are saved. Progress uses physical page counts, not predicted branch length. Re-saving an earlier visited page recalculates the path and removes newly inapplicable answers from results.

`POST /api/v1/respondent/participations/{participation}/back` returns the GET participation envelope for the actually visited previous page, with saved answers. First-page Back is a no-op; completed/inactive sessions cannot navigate Back. Skipped/unvisited pages cannot be submitted directly. See `API-SURVEY-LOGIC.md` for the full contract.
