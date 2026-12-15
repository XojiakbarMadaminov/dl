# Dialog — Auth, authorization and organization model

## Authentication

Current authentication method:

- email + password
- Laravel Sanctum

Recommended transport:

- first-party web SPA: Sanctum stateful/session-cookie authentication;
- native mobile app later: Sanctum token authentication.

The domain must not depend on whether the caller is web or mobile.

## Future identity providers

MyID is explicitly out of the MVP.

Do not mix future MyID logic into survey/business code. When MyID is implemented later, it should be an identity/authentication provider concern.

## Account types

The 2026-12-15 decision replaces the previous dual-use account model. One normalized email has one account type. Registration requires `business` or `participant`. Login and profile reads return the stored type. Protected business routes require `business` and protected respondent routes require `participant`. The middleware rejects a mismatch with HTTP 403 `ACCOUNT_TYPE_MISMATCH` before model binding. Organization policies and admin checks still apply.

Before rollout, review existing users without memberships who intended to create an organization and members with unfinished participations. Membership or platform admin status takes precedence during migration. Business accounts retain historical answers but cannot resume respondent sessions.

## Platform roles

Current platform-level roles:

- `user`
- `admin`

Users cannot self-promote to `admin`.

## Organization roles

Organization membership determines business permissions:

- `owner`
- `manager`
- `researcher`
- `viewer`

The exact permission matrix should be centralized in policies/authorization rules, not duplicated in controllers.

## Business onboarding

Current decision:

```text
Register business account (POST /api/v1/auth/register, account_type=business)
  -> authenticated business onboarding (POST /api/v1/business/organizations, name + unique inn)
  -> creator becomes OWNER
```

Registration does not accept organization details as part of its documented payload and never creates an organization. The organization and owner membership are created atomically by the separate business endpoint. New organizations require an INN string unique across the platform; legacy rows may retain null until an owner/manager fills it in. `/auth/me` returns only the caller's organizations with their INNs and membership roles, or an empty array.

Survey ownership belongs to the organization, not directly to the creator.

`created_by` is audit/attribution data, not ownership.

## Respondent access

Current MVP decisions:

- respondent must be authenticated with a participant account;
- one respondent can have only one participation per survey;
- in-progress participation is resumed;
- completed participation cannot be edited in the MVP.

## Authorization principles

- Backend authorization is authoritative.
- Frontend visibility is UX only.
- A business user can access only organizations they belong to.
- A respondent can access only their own participation.
- An admin moderation endpoint must verify platform-admin permission.
- Business users cannot approve their own survey through admin behavior.

## Organization API context

Business routes must have an explicit, backend-validated organization context.

Recommended route style:

```text
/api/v1/business/organizations/{organization}/surveys
```

or an equivalent explicit organization context if the final route naming is later simplified.

Do not trust an organization ID merely because the frontend supplied it. Membership/permission must be checked on every relevant request.
