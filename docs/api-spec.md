# Meridian Records & Compliance Backend — API Specification

**Base URL:** `http://127.0.0.1:8080`
**Transport:** HTTP/1.1, JSON request/response bodies (multipart for file upload).
**Auth:** Bearer access token for users; `X-SA-Id` + `X-SA-Secret` headers for service accounts.
**Response envelope (every endpoint, success or error):**

```json
{
  "data": <payload-or-null>,
  "meta": {"request_id": "<uuid>"},
  "error": null
}
```

Error envelope:

```json
{
  "data": null,
  "meta": {"request_id": "<uuid>"},
  "error": {"code": "<UPPER_SNAKE>", "message": "<string>", "details": {...}}
}
```

Standard status codes: `200` success, `201` created, `202` accepted (async/dedupe), `401` auth, `403` permission/scope, `404` not found, `422` validation, `429` throttled.

---

## Authentication

### `POST /` (web)
Public health probe. Response: `{"service":"meridian","status":"ok"}`.

### `POST /api/auth/login`
Public. Authenticates a local user and issues an access token.

**Body:** `{"username": string, "password": string}`
**200:**
```json
{
  "data": {
    "access_token": "<64-char opaque>",
    "expires_in_minutes": 720,
    "user": {"id": 1, "username": "admin", "role_id": 1}
  }
}
```
**401:** invalid credentials, locked account, or inactive account.

### `POST /api/auth/logout`
Authenticated. Revokes the bearer token presented on the request.
**200:** `{"data": {"ok": true}}`.

### `POST /api/auth/logout-all`
Authenticated (user only — no-op for service accounts). Revokes every active token for the user.
**200:** `{"data": {"ok": true}}`.

### `GET /api/auth/me`
Authenticated. Returns the principal identity and effective scopes.
**200:**
```json
{
  "data": {
    "id": 1,
    "principal_type": "user|service_account",
    "role_id": 1,
    "scopes": {...}
  }
}
```

---

## Catalog — Songs

### `GET /api/catalog/songs`
Authenticated. List/search songs.
**Query:** `keyword`, `artist`, `tag`, `publish_state`, `duration_min`, `duration_max`, `sort` ∈ {`updated_at`,`title`,`artist`,`duration_seconds`}, `dir` ∈ {`asc`,`desc`}, `page` (default 1), `per_page` (default 20, max 200).
Pagination always appends `id ASC` after the user sort.

### `POST /api/catalog/songs`
Permission: `catalog.create`. Audited.
**Body (JSON or multipart for `cover_art`):**
- `title`: required string 1–200
- `artist`: required string 1–200
- `duration_seconds`: required int 1–7200
- `audio_quality`: required, one of `MP3_320|FLAC_16_44|FLAC_24_96`
- `tags`: optional array, ≤ 20, normalized lowercase tokens 2–24 chars (`[a-z0-9_-]`)
- `cover_art`: optional file ≤ 5 MB (jpeg/png/webp)

**201:** the song with `publish_state="draft"`, `semantic_version="0.1.0"`, normalized tag tokens, `cover_art_sha256` if uploaded.
**422:** validation failure.

### `GET /api/catalog/songs/{id}`
Authenticated. Scope-checked. **403** if outside the principal's data scope.

### `PUT /api/catalog/songs/{id}`
Permission: `catalog.update`. Audited. Same field rules as `POST`, all `sometimes`.

### `POST /api/catalog/songs/{id}/publish`
Permission: `catalog.publish`. Audited.
**Body:** `{"bump": "major|minor|patch"}` (default `minor`).
Transitions `draft|unpublished → published` and bumps `semantic_version`.

### `POST /api/catalog/songs/{id}/unpublish`
Permission: `catalog.publish`. Audited. Transitions `published → unpublished` and bumps `patch`.

---

## Catalog — Albums

Endpoints `/api/catalog/albums(/{id}|/{id}/publish|/{id}/unpublish)` mirror the song endpoints exactly. Same request/response shape, same permission gates, same audit behavior, same lifecycle.

## Catalog — Playlists

Endpoints `/api/catalog/playlists(/{id}|/{id}/publish|/{id}/unpublish)` mirror the song endpoints with one addition:

- **POST/PUT body** additionally accepts `items[]` with `{content_type: "song"|"album", content_id: int}` for membership.

---

## Behavior

### `POST /api/behavior/events`
Permission: `behavior.ingest`.
**Body:**
- `event_type`: required, one of `browse|search|click|favorite|rate|comment`
- `target_type`: optional string ≤ 16 (e.g. `song`, `album`)
- `target_id`: optional int ≥ 1
- `payload`: optional object

**202** `{"accepted": true, "event_id": <int>}` on insert.
**200** `{"accepted": false, "reason": "duplicate_in_window"}` on dedupe hit (5-second window keyed on `(user_id, event_type, target_type, target_id, floor(ts/window))`).

### `GET /api/behavior/timeline`
Permission: `behavior.analytics.view`.
**Query:** `user_id` (defaults to caller; cross-user requires data-scope coverage), `limit` (default 50, max 200).
**200:** array of `behavior_events` ordered `created_at desc, id desc`.

### `POST /api/behavior/profile/recompute`
Permission: `behavior.analytics.view`. Recomputes the caller's preference vector from their event history (continuous exponential decay, 30-day half-life). **200:** `{"ok": true}`.

### `GET /api/behavior/recommendations`
Permission: `behavior.analytics.view`. **Query:** `limit` (default 20, max 50).
**200:** ranked candidate songs. Cold-start order: tag-overlap → 7-day popularity → latest published.

---

## Notifications

### `GET /api/notifications/templates`
Permission: `notifications.template.manage`. Lists all templates.

### `POST /api/notifications/templates`
Permission: `notifications.template.manage`.
**Body:** `name` (unique, ≤ 96), `body_template` (≤ 4000, supports `{{var}}` placeholders), `variable_schema` (optional array), `active_flag` (optional boolean, default true).
**201:** the created template.

### `POST /api/notifications/send`
Permission: `notifications.send`.
**Body:**
- `template_id`: required int (must reference an active template)
- `recipient_user_ids`: required array, 1 ≤ len ≤ 10000 (`recipient_cap`)
- `variables`: optional object for placeholder substitution
- `respect_subscriptions`: optional boolean, default true

**200:** `{"run_id": int, "delivered": int, "skipped": [{"user_id": int, "reason": "frequency_limit"}]}`.
**422 `NOTIFICATION_RECIPIENT_CAP_EXCEEDED`:** when recipient list exceeds the cap.

Frequency limit: 3 sends per (user, template) per hour, enforced under `lockForUpdate` on `notification_frequency_counters`.

### `GET /api/notifications/inbox`
Authenticated. Returns the caller's notifications. **Query:** `limit` (default 50, max 200).

### `POST /api/notifications/{id}/read`
Authenticated (recipient-only). Sets `read_at` on the receipt. **403** if not the recipient.

### `GET /api/notifications/subscriptions`
Authenticated. Lists the caller's per-template subscriptions.

### `POST /api/notifications/subscriptions`
Authenticated. Upserts on `(user_id, template_id)`.
**Body:** `template_id` (required), `enabled` (default true), `preferences` (optional object).

### `PATCH /api/notifications/subscriptions/{id}`
Authenticated (owner only). Updates `enabled` and/or `preferences`.

### `DELETE /api/notifications/subscriptions/{id}`
Authenticated (owner only). Deletes the subscription.

---

## Discipline (Rewards / Penalties)

### `GET /api/discipline/types`
Authenticated. Lists configured types.

### `POST /api/discipline/types`
Permission: `discipline.manage`.
**Body:** `name` (unique, ≤ 96), `category` (`reward|penalty`), `default_expiration_days` (1–3650, defaults to global 365), `active_flag` (optional).

### `GET /api/discipline/records`
Authenticated. Scope-filtered list. **Query:** `subject_user_id`, `status`, `category`. Returns up to 200 rows ordered by `id desc`.

### `POST /api/discipline/records`
Permission: `discipline.manage`. Scope-checked on `subject_user_id`.
**Body:**
- `subject_user_id`: required, must exist in `users`
- `type_id`: required, must exist in `disciplinary_types`
- `leader_profile_id`, `evaluation_cycle_id`: optional ints
- `reason`: optional string ≤ 2000
- `expires_in_days`: optional int 1–3650 (overrides type default)

**201:** the created record.

### `GET /api/discipline/records/{id}`
Authenticated. Scope-checked. **403** if outside scope.

### `POST /api/discipline/records/{id}/transition`
Permission: `discipline.manage`. Audited.
**Body:** `status` ∈ {`active`,`appealed`,`cleared`,`expired`,`rejected`}, optional `reason`.

### `GET /api/discipline/stats`
Authenticated.
**Query:** `from`, `to` (dates), `category`, `status`.
**200:** `{period:{from,to}, groups:[{role,category,status,count}], by_category_status:[{category,status,count}]}`. Records whose subject has no resolvable role bucket into `role: "unknown"`.

---

## Result Entry

### `POST /api/results`
Permission: `results.entry`. Scope-checked on `subject_id` and `observed_at`.
**Body:**
- `subject_type`: required string ≤ 32
- `subject_id`: required int ≥ 1
- `code`: required string ≤ 64
- `value_raw`: required (number or string)
- `unit`: optional string ≤ 32
- `reference_range`: optional, supports `low-high`, `<=N`, `>=N`
- `observed_at`: required date; may exceed `now()` by at most `300s` (`observed_future_grace_seconds`)

`X-Integration-Source: rest` flags the entry as `method=rest_integration`; otherwise `manual`.

**201:** the created entry. Outlier detection runs synchronously: if `|z| ≥ 3.0` against the `(code, normalized_unit)` finalized population (last 365 days, n ≥ 30), the entry is marked `flagged_outlier` and a `result_outlier_flags` row is created.
**422 `RESULT_OBSERVED_AT_TOO_FAR_IN_FUTURE`:** observed time exceeds the grace window. Details: `{observed_at, grace_seconds}`.

### `GET /api/results`
Authenticated. **Query:** `code`, `state`, `normalized_unit`. Scope-filtered. Up to 200 rows ordered by `observed_at desc, id desc`.

### `GET /api/results/{id}`
Authenticated. Scope-checked. Returns the entry plus its `outlierFlag` if any.

### `POST /api/results/import-csv`
Permission: `results.entry`.
**Body (multipart):** `file` (text/csv).
**201:** the `result_import_batches` row with `rows` relation populated — one `result_import_rows` row per line carrying outcome (`accepted` with `result_entry_id`, or `rejected` with the validation error).

### `POST /api/results/{id}/review`
Permission: `results.review`. Audited. Reviewer sign-off on a flagged entry.
**Body:** `approve` (required boolean), `note` (optional ≤ 2000).
Transitions `flagged_outlier → finalized` (approve) or `flagged_outlier → rejected` (reject).

---

## Exports

### `POST /api/exports`
Permission: `exports.run`. Scope-filtered.
**Body:** `export_type` ∈ {`behavior_timeline`,`notifications`,`discipline`}, optional `from`, `to`.
**200:** the `export_runs` row with `file_path` pointing to the masked JSON snapshot under `storage/app/exports/`. All sensitive identifiers are HMAC-masked (`MASK:<first16-hex>`) before serialization.

---

## Admin

All admin routes are gated by `permission:admin.all` and wrapped in `audit.admin`.

### `POST /api/admin/users`
Creates a local user.
**Body:** `username` (unique, ≤ 64, `[a-zA-Z0-9_.\-]+`), `password` (min 12 chars, bcrypt cost 12), `role_id` (optional, must exist).
**201:** `{id, username, role_id, status}`.

### `POST /api/admin/service-accounts`
Creates a service account and returns its initial secret **once**.
**Body:** `name` (unique, ≤ 96), `role_id` (optional), `throttle_per_minute` (1–1000, default 60).
**201:** `{id, name, secret}` — `secret` is shown only here. The DB stores the encrypted form (`Crypt::encryptString`).

### `POST /api/admin/service-accounts/{id}/rotate`
Rotates the service-account secret. Old secret is invalidated immediately.
**Body:** `reason` (optional, default `"manual rotation"`).
**200:** `{secret}`.

### `GET /api/admin/audit`
**Query:** `actor_id`, `resource_type`, `resource_id`, `request_id`, `action`. Up to 500 rows ordered by `id desc`.

### `GET /api/admin/backups`
Up to 50 most recent `backup_runs` rows.

### `GET /api/admin/permissions`
Returns `{roles: [...with permissions], permissions: [...]}` for resolving role/permission ids.

---

## Authentication for service accounts

Every authenticated route also accepts:

```
X-SA-Id: <service_account_id>
X-SA-Secret: <plaintext secret>
```

The guard decrypts `service_accounts.credential_ref_encrypted` via Laravel's `Crypt` facade and constant-time-compares. Service-account principals are subject to the same permission checks as users plus a per-account-per-minute throttle (default 60 RPM); exceeding it returns:

```json
{
  "error": {"code": "SERVICE_ACCOUNT_THROTTLED", "message": "service account exceeded 60 req/min"}
}
```
at HTTP 429.

---

## Common error codes

| Code | HTTP | Source |
|---|---|---|
| `NOTIFICATION_RECIPIENT_CAP_EXCEEDED` | 422 | `NotificationService::send` |
| `RESULT_OBSERVED_AT_TOO_FAR_IN_FUTURE` | 422 | `ResultEntryService::ingest` |
| `SERVICE_ACCOUNT_THROTTLED` | 429 | `ServiceAccountThrottle` middleware |
| Laravel validation `*` | 422 | FormRequest / inline validators |
| `Authentication`/`Authorization` exceptions | 401 / 403 | guards, `EnforcePermission`, `ScopedAccess` |
