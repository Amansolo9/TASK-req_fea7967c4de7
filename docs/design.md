# Meridian Records & Compliance Backend — Design

## 1. Overview

Meridian is a single-node, fully offline Laravel 11 + MySQL 8 backend that supports a music catalog (songs, albums, playlists), in-system behavioral analytics, in-app notifications, a rewards/penalties governance module, structured "result entry" measurement validation, and audited admin operations. It runs as a Docker Compose stack with a PHP-FPM application container, a MySQL container, a queue worker, and a scheduler — no external network calls are ever made.

The system is built around a few invariants:

- **Offline-only.** Authentication is local username/password (bcrypt). Optional SSO is limited to on-prem LDAP/Kerberos connectors. There are no outbound HTTP integrations and no email/SMS/push delivery.
- **Auditable.** Every administrative or domain mutation passes through `AuditLogger`, which writes an immutable row carrying actor, action, resource, request id, and SHA-256 before/after hashes plus a redacted JSON snapshot.
- **Deterministic.** List endpoints append a stable tiebreaker (`id ASC`) so identical requests under unchanged data return identical pages — required for idempotent pagination.
- **Single response envelope.** Every API response has the shape `{data, meta:{request_id}, error}` regardless of success or failure, produced by the base `Controller::envelope()` helper.

---

## 2. Architectural layout

```
HTTP (routes/api.php)
        │
        ▼
middleware: auth:api → svc.throttle → scope.data → permission:* → audit.admin
        │
        ▼
Controllers (thin; FormRequest validation)
        │
        ▼
Domain services (app/Services/*)
        │
        ├── Eloquent models / DB facade
        ├── AuditLogger (immutable audit_entries)
        └── FieldMasker (HMAC-256 redaction for logs/exports)
        │
        ▼
MySQL 8 (single node)
```

### Middleware pipeline

Every authenticated route runs through the same prefix:

`auth:api` → `svc.throttle` → `scope.data` → permission gate (per route) → `audit.admin` (mutations only).

- **`MeridianTokenGuard`** (registered against the `api` guard) resolves either a Bearer access token (users) or `X-SA-Id` + `X-SA-Secret` headers (service accounts). Tokens are stored as their SHA-256 in `auth_tokens.token_ref`; the plaintext is returned only at issuance.
- **`ServiceAccountThrottle`** rate-limits machine clients per minute via cache key `svc:<id>:<YmdHi>` and returns HTTP 429 with `error.code = SERVICE_ACCOUNT_THROTTLED` when exceeded.
- **`EnforceDataScope`** materialises the principal's data scopes (`campus`, `subject`, `time-range`) into the request attribute `data_scope`; controllers and queries route through `ScopedAccess::applyTo()` (query-level filter) and `ScopedAccess::permits()` (row-level guard).
- **`EnforcePermission`** is parameterised (`permission:catalog.create`) and checks the principal's role grants against the static `permissions` table.
- **`AuditAdminActions`** wraps mutating routes and writes one `audit_entries` row per request; controllers additionally call `AuditLogger::record` for domain-specific events so the audit log captures both the route and the semantic operation.

### Request/response envelope

`Controller::envelope($request, $data, $error = null, $status = 200)` always produces:

```json
{
  "data": <payload-or-null>,
  "meta": {"request_id": "<uuid>"},
  "error": null
}
```

`request_id` is injected by `RequestIdMiddleware` (UUID), propagated to logs, and returned in the response — a single identifier correlates HTTP access logs, structured app logs, and audit rows.

---

## 3. Domain modules

### 3.1 Catalog (songs, albums, playlists)

All three resource types share a strict metadata contract enforced by their FormRequests (e.g. `SongRequest`):

| Field | Rule |
|---|---|
| `title` | required, string, 1–200 |
| `artist` | required, string, 1–200 |
| `duration_seconds` | required, integer, 1–7200 |
| `audio_quality` | required, one of `MP3_320`, `FLAC_16_44`, `FLAC_24_96` (`config('meridian.catalog.audio_quality')`) |
| `tags` | optional, ≤20 normalized lowercase tokens, 2–24 chars each |
| `cover_art` | optional, ≤5 MB local file, SHA-256 fingerprinted |

**Lifecycle.** `CatalogLifecycleService::transition()` enforces the state machine `draft → {published, archived}`, `published → {unpublished, archived}`, `unpublished → {published, archived}`, with `archived` terminal. Each transition bumps `semantic_version` via `SemVerService::bump()` (default `minor` on publish, `patch` on unpublish; override via `bump=major|minor|patch`) and writes a row to `catalog_lifecycle_history`.

**Tag normalization.** `TagNormalizer` lowercases tokens, restricts them to `[a-z0-9_-]`, deduplicates, sorts canonically, and caps at 20. The `catalog_tags` table is shared across songs/albums/playlists; pivots (`song_tags`, `album_tags`, `playlist_tags`) keep the relationship per resource type.

**Cover art.** `CoverArtService` accepts `jpeg/png/webp` ≤ 5 MB, hashes the bytes with SHA-256, and writes to the local `covers` disk under `storage/app/covers/<sha>.<ext>`. The hash is stored in `cover_art_sha256` and used as the canonical fingerprint.

**Search & deterministic pagination.** Listing endpoints accept `keyword`, `artist`, `tag`, `duration_min/max`, `publish_state`, `sort`, `dir`, `page`, `per_page`. `DeterministicPaginator::paginate()` always appends `id ASC` after the user-supplied sort so paging is idempotent under unchanged data. Indexes `(publish_state, updated_at)` and `(artist, title)` back the common filters.

### 3.2 Behavior

- **Ingest.** `BehaviorIngestService::ingest()` validates `event_type` against the configured allow-list (`browse, search, click, favorite, rate, comment`) and computes a dedupe key `(user_id, event_type, target_type, target_id, floor(unix_ts/window_seconds))` with a 5-second window. The dedupe table has a unique constraint, so an `insertOrIgnore` returning 0 rows means duplicate — the API responds with `{accepted:false, reason:"duplicate_in_window"}` (HTTP 200, not 202). Otherwise the immutable `behavior_events` row is created.
- **Preference modeling.** `PreferenceModelService::recompute()` walks the user's events from the past `6 × halflife_days` (default 180), applies a continuous exponential decay `exp(-ln(2)/halflife · age_days)` weighted by per-event-type weights (browse 0.2, search 0.3, click 0.5, favorite 1.0, rate 0.8, comment 0.7), and aggregates contributions into `{tags:{...}, artists:{...}}`. The model is stored in `preference_vectors.vector_blob` (JSON) and `interest_tags` is rebuilt from the tag map.
- **Recommendations.** `RecommendationService` ranks candidates by overlap with the user's interest tags (count desc, ties by `id asc`); when no interest tags are present it falls back to popularity over the last 7 days from `popularity_aggregates`, then to "latest published songs" — explicit cold-start path.

### 3.3 Notifications

- `NotificationTemplate` carries a `body_template` with `{{var}}` placeholders rendered by simple regex substitution (no expressions, no includes). Missing variables render as empty strings.
- `NotificationService::send()` filters disabled subscribers (unless `respect_subscriptions=false`), then per recipient takes a `lockForUpdate` on the `(user_id, template_id, hour_bucket)` row in `notification_frequency_counters`. If `send_count >= frequency_per_hour` (default 3), the recipient is appended to `data.skipped` with `reason: frequency_limit`; otherwise a `notifications` row is inserted with `delivery_state='delivered'` and a `notification_receipts` row is created. The recipient cap (default 10000) is enforced both at request validation and at service entry; exceeding it raises `DomainValidationException(NOTIFICATION_RECIPIENT_CAP_EXCEEDED)` → HTTP 422.
- Inbox and mark-read are recipient-scoped — `NotificationController::markRead` rejects with `AuthorizationException` if `recipient_user_id` does not match the principal.
- Subscriptions are per-user and owner-only on PATCH/DELETE.

### 3.4 Discipline (rewards/penalties)

- `DisciplinaryType` is configurable with a category (`reward|penalty`), a `default_expiration_days`, and an `active_flag`.
- `DisciplinaryRecord` carries `subject_user_id`, `type_id`, optional `leader_profile_id` and `evaluation_cycle_id`, and a status in `{active, appealed, cleared, expired, rejected}`. The `expires_at` field defaults to `now + type.default_expiration_days` (or the global default of 365), overridable per request via `expires_in_days`.
- `DisciplineService` handles transitions and writes `disciplinary_history` rows; a daily scheduled job at 03:00 transitions `active → expired` for records past `expires_at`.
- `/discipline/stats` returns counts grouped by `roles.name × type.category × status`, plus a flat `by_category_status` aggregation for legacy report consumers; subjects without a resolvable role bucket into `unknown`.

### 3.5 Result entry

`ResultEntryService::ingest()` accepts measurements with HL7/FHIR-like field semantics (`code`, `unit`, `reference_range`, `observed_at`).

- **Future-clock guard.** `observed_at` may exceed `now()` by at most `RESULT_OBSERVED_FUTURE_GRACE_SECONDS` (default 300). Beyond that it raises `DomainValidationException(RESULT_OBSERVED_AT_TOO_FAR_IN_FUTURE)` → HTTP 422 with `details = {observed_at, grace_seconds}`.
- **Unit normalization.** `UnitNormalizer` maps raw units to canonical units and writes `normalized_value` + `normalized_unit`.
- **Range parsing.** Recognised forms: `low-high`, `<=N`, `>=N`. Unknown formats are treated as informational and do not fail validation.
- **Outlier detection.** `OutlierDetector` computes a z-score against the reference population `(code, normalized_unit)` over the last 365 days, restricted to `state='finalized'` rows, requiring `n ≥ 30` and positive sample SD. If `|z| ≥ z_threshold` (default 3.0), a `result_outlier_flags` row is written and the entry is marked `flagged_outlier`.
- **Reviewer sign-off.** Flagged entries require a reviewer call to `/results/{id}/review` with `approve=true|false` to transition to `finalized` or `rejected`.

CSV import goes through `CsvImportService`, which writes a `result_import_batches` row plus per-line `result_import_rows` so partial successes are auditable. REST integrations identify themselves with `X-Integration-Source: rest`, which routes the same payload through `ResultEntryService::ingest($data, 'rest_integration', …)`.

### 3.6 Admin & audit

- `/admin/users`, `/admin/service-accounts`, and rotation endpoints are gated by `permission:admin.all` and the `audit.admin` middleware. Service-account secrets are 64-char opaque tokens encrypted with Laravel's `Crypt` facade (`APP_KEY`-derived) and persisted into `service_accounts.credential_ref_encrypted`. Every rotation writes a row to `service_account_rotations`; the prior secret is invalidated immediately (no grace period).
- `audit_entries` carries `actor_type` (`user|service_account|system`), `actor_id`, `action`, `resource_type/id`, `request_id`, SHA-256 `before_hash` / `after_hash`, and a `before_redacted` / `after_redacted` JSON snapshot run through `FieldMasker` (HMAC-SHA256 → `MASK:<first16-hex>`). DB columns themselves are never masked — only serialized output (logs, exports, audit JSON snapshots) is.

### 3.7 Exports

`ExportController::run()` materialises a snapshot for `behavior_timeline | notifications | discipline`, runs every row through `FieldMasker::maskArray`, writes to `storage/app/exports/<type>-<id>.json`, and returns the `ExportRun` record. Exports are subject to data scopes — out-of-scope rows are filtered at query time via `ScopedAccess::applyTo`.

---

## 4. Persistence

The schema is split into seven migrations by domain (identity, catalog, behavior, notifications, discipline, results, audit). Key choices:

- **Immutable event tables.** `behavior_events`, `notifications`, `audit_entries` are append-only — the application never updates them.
- **Normalized catalog.** `songs`, `albums`, `playlists` share the same column shape and indexes; tags pivot through a single `catalog_tags` table.
- **Indexes targeting the p95 < 300 ms / 200 RPS goal:** `(publish_state, updated_at)`, `(artist, title)`, `(user_id, created_at)`, `(event_type, created_at)`, `(target_type, target_id)`, plus the dedupe table's composite primary key.
- **No multi-tenant isolation beyond data scopes** — scopes filter on `subject`, `campus/organization`, and `time_range`, applied uniformly via `ScopedAccess`.

---

## 5. Authentication & authorization

- **Local credentials only** with bcrypt at cost 12. Minimum 12 chars. Failed-login counter increments per attempt; on reaching the threshold (default 10) the account is locked for the configured window (default 15 min) and the counter resets. The reset is rolling — on the first failed attempt after a previous lockout has expired, the counter resets first.
- **Tokens.** Opaque 64-char random strings; only the SHA-256 is stored. TTL is configurable (`AUTH_TOKEN_TTL_MINUTES`, default 720). `logout` revokes the current token; `logout-all` revokes every active token for the user. Revocation is by setting `revoked_at`, so the audit trail of issued tokens is preserved.
- **RBAC.** `roles` × `permissions` join via `role_permissions`. `EnforcePermission` checks the parameter against the principal's grants; `admin.all` is a superuser shortcut. Service accounts carry the same `role_id` mechanism.
- **SSO.** `sso_connectors` rows describe LDAP/Kerberos endpoints. The connector adapter is a stub interface; if unreachable, login falls back to local credentials only — no internet calls are ever attempted.

---

## 6. Observability

- **Structured logs.** `StructuredJsonFormatter` writes one JSON line per record to `storage/logs/meridian.log` carrying `request_id`, `level`, `message`, `context`, `extra`. `InjectRequestIdTap` puts the current request id into every record.
- **Field masking.** `FieldMasker` HMAC-SHA256s sensitive identifiers (`username`, `user_id`, `subject_user_id`, `actor_id`, `password_hash`, `token_ref`, `credential_ref_encrypted`, etc.) and replaces them with `MASK:<first16-hex>`. The list lives in `config/meridian.php` under `logging.masked_fields` and is shared by structured logs, export serialization, and audit `*_redacted` snapshots.
- **Backups.** Scheduler runs `mysqldump --single-transaction --quick | gzip > <BACKUP_TARGET_PATH>/<date>.sql.gz` daily at 02:00 (container time). Retention is left to OS-level rotation.
- **Schedule.** Catalog popularity (hourly), preference recompute (hourly), discipline expiration (daily 03:00), MySQL backup (daily 02:00).

---

## 7. Deployment

`docker-compose up -d` builds the PHP-FPM image, starts MySQL with both `meridian` and `meridian_test` databases (created by `docker/mysql/init.sql`), runs `composer install` and `php artisan migrate --seed` from the entrypoint, and starts the scheduler and queue worker. The API is then available on `http://127.0.0.1:8080`. Tests use `RefreshDatabase` against the real `meridian_test` MySQL — every route in `routes/api.php` and `routes/web.php` has at least one feature test exercising it.
