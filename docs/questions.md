# Meridian Records & Compliance Backend — Clarification Questions

## 1. Auth Token Format and Storage

**Question:** The prompt requires "forced logout via token revocation" and "credentials stored encrypted at rest" for machine clients, but does not specify the token format for human users, how it is stored server-side, or how revocation is signaled to the guard. A self-contained JWT is convenient but cannot be revoked without an additional blocklist; a server-side opaque token must be hashed at rest so a database leak does not yield live credentials. How should access tokens be issued, stored, and revoked?

**My Understanding:** Tokens for users should be opaque random strings returned only at issuance, with the server storing only a one-way digest. Revocation is a single column update — there is no need to wait for a TTL — and the same lookup path validates both "exists" and "not revoked." This is consistent with the offline-only constraint (no external IdP, no JWKS rotation problem) and keeps the audit story simple: every token ever issued has a row.

**Solution:** `App\Services\Auth\AuthService::issueToken()` generates a 64-character random string via `Str::random(64)` and writes only its SHA-256 to `auth_tokens.token_ref`. The plaintext is returned exactly once to the caller. TTL is governed by `meridian.auth.token_ttl_minutes` (default 720). On every authenticated request, `MeridianTokenGuard` re-hashes the bearer value and looks it up; `revoked_at IS NULL AND expires_at > now()` is the live-token predicate. `logout` calls `AuthService::revokeToken()` which sets `revoked_at = now()` for that single row; `logout-all` sets it on every active row for the user. Service-account credentials use the same opaque-secret pattern but additionally pass through Laravel's `Crypt` facade (`APP_KEY`-derived) before being persisted to `service_accounts.credential_ref_encrypted`, satisfying the "encrypted at rest" requirement.

---

## 2. Failed-Login Counter: Strict 15-Minute Window vs. Rolling

**Question:** The prompt specifies "lockout after 10 failed attempts per 15 minutes." This is ambiguous between (a) a strict absolute window — count attempts in the last 15 minutes regardless of prior lockouts, and (b) a rolling counter — once a previous lockout has expired, the counter resets and a fresh window begins on the next failure. The two semantics produce visibly different behavior near a lockout boundary.

**My Understanding:** A rolling counter is the more defensible interpretation. After a lockout has expired, treating the 11th historical failure as if it were still "within window" effectively bans the user permanently; the prompt says "lockout after 10 attempts," not "permanent lockout." Counting from the first failure after the last lockout boundary matches the operational intent: ten consecutive failures within fifteen minutes locks the account, then the counter resets.

**Solution:** `AuthService::registerFailedAttempt()` runs inside a DB transaction. If `lockout_until` exists and is in the past, the failed-login counter is reset to 0 before the new failure is counted. The counter increments on each failure; reaching `meridian.auth.lockout_threshold` (default 10) sets `lockout_until = now() + lockout_window_minutes` (default 15) and clears the counter. A successful login also clears both fields. The threshold and window are configurable via `AUTH_LOCKOUT_THRESHOLD` and `AUTH_LOCKOUT_WINDOW_MINUTES`.

---

## 3. Behavior Event Deduplication Key

**Question:** The prompt specifies dedupe by `(user_id, event_type, target_id, 5-second window)`. Two issues are unspecified: (a) a song with `id=42` and an album with `id=42` would collide because `target_id` alone is not unique across resource types, and (b) the "5-second window" needs a concrete bucket function (sliding vs. discrete). What scheme guarantees dedupe is meaningful and cheap to enforce?

**My Understanding:** The dedupe key needs `target_type` to disambiguate resources, and a discrete `floor(unix_ts / window_seconds)` bucket is the right choice — it is a simple integer column, indexable, and lets the database enforce uniqueness with no application-side coordination. A duplicate insert is detected by `insertOrIgnore` returning zero affected rows. Sliding windows would require either per-user locking or a probabilistic structure, both of which are overkill for the stated SLA.

**Solution:** `App\Services\Behavior\BehaviorIngestService::ingest()` builds the key `(user_id, event_type, target_type, target_id, window_bucket)` where `window_bucket = floor(now()->timestamp / dedupe_window_seconds)` and `target_type` defaults to `'unknown'` when not supplied. The composite is the primary key of `behavior_event_dedupe_keys`; `DB::insertOrIgnore` is the contention-free dedupe primitive. When the insert returns 0, the response is `{accepted: false, reason: "duplicate_in_window"}` at HTTP 200 — a duplicate is a successful no-op, not a client error. Window length is configurable via `BEHAVIOR_DEDUPE_WINDOW_SECONDS`.

---

## 4. Time Decay: Continuous vs. Stepped

**Question:** A "30-day half-life" can be implemented as discrete daily decay or continuous exponential decay. The discrete form is simpler but produces visible jitter at midnight; the continuous form is smooth but requires recomputation rather than stored intermediate state. Which fits the analytics goal — recommendations and interest profiling — better?

**My Understanding:** Continuous exponential decay is the right model: scores are derived on demand from raw events plus elapsed seconds, so two consecutive recomputes produce nearly identical results and there is no boundary artifact. The implementation only needs to scan events from the recent past — beyond ~6 half-lives, the contribution is < 1.5% and can be safely truncated for performance.

**Solution:** `App\Services\Behavior\PreferenceModelService::recompute()` defines `lambda = ln(2) / halflife_days` and weights every event by `exp(-lambda * age_days) * event_weight[event_type]`. The query is bounded to the last `6 * halflife_days` (default 180 days) so an indexed scan stays small. Per-event-type weights live in `meridian.behavior.event_weights`: browse 0.2, search 0.3, click 0.5, favorite 1.0, rate 0.8, comment 0.7. The aggregated `{tags: {...}, artists: {...}}` map is persisted as JSON to `preference_vectors.vector_blob` and `interest_tags` is rebuilt from the tag map.

---

## 5. Cold-Start Recommendation Fallback Order

**Question:** The prompt names two cold-start strategies — "popular in last 7 days" and "content-similar by shared tags/artist" — but does not say which is primary, how the system detects "cold," or what to return when both signals are unavailable (e.g. brand-new deployment, no events at all).

**My Understanding:** Content similarity should win when the user has any interest tags, because tag overlap is a personalised signal. Popularity-7d is the right second tier — it is anonymous and works from the moment any user starts engaging. A third-tier "latest published" guarantees the endpoint never returns an empty list, which is important because clients build UI around the presence of data.

**Solution:** `App\Services\Behavior\RecommendationService::recommendFor()` first consults `interest_tags` for the user; if non-empty, candidates are ranked by tag-overlap count desc with `id asc` as the deterministic tiebreaker. If `interest_tags` is empty, it falls through to the rolling 7-day popularity table (`popularity_aggregates`, refreshed hourly by the scheduler). If popularity is also empty (clean deploy), the service returns the most recently published songs. All three branches return at most `min(50, limit)` rows.

---

## 6. Catalog Lifecycle and Semantic Version Bumps

**Question:** The prompt requires "publish/unpublish" and "semantic versioning (major.minor.patch)" but does not specify which lifecycle action bumps which segment, nor whether the caller can override. Always-bumping `major` would inflate version numbers; always-bumping `patch` would hide meaningful publish events.

**My Understanding:** The default should match the semantic intent of the action: publishing makes a new version visible to consumers, which is a `minor` event by SemVer convention; unpublishing is a corrective action on the same content, which is a `patch`. A `major` bump is reserved for breaking metadata changes the operator declares explicitly, so the API must accept an override.

**Solution:** `App\Services\Catalog\CatalogLifecycleService::transition()` accepts a `bump` argument; `SongController::publish()` passes `$request->input('bump', 'minor')` and `unpublish()` passes `'patch'`. The state machine itself is encoded in `CatalogLifecycleService::ALLOWED`: `draft → {published, archived}`, `published → {unpublished, archived}`, `unpublished → {published, archived}`, `archived` terminal. `App\Services\Catalog\SemVerService::bump()` parses the current version with the regex `^(\d+)\.(\d+)\.(\d+)$`, applies the named bump, and the new version is persisted alongside the new state. Every transition writes a row to `catalog_lifecycle_history` capturing old/new state, old/new version, and actor.

---

## 7. Tag Normalization Across Catalog Resources

**Question:** Songs, albums, and playlists all carry tags. The prompt mandates "up to 20 normalized tokens (lowercase, 2–24 chars)" but says nothing about deduplication, ordering, allowed punctuation, or whether the same vocabulary is shared across resource types. Without these answers tag pivots can drift apart over time.

**My Understanding:** A single shared vocabulary table is correct because cross-resource queries ("all content tagged `jazz`") are an obvious search pattern; per-resource tag tables would force union queries. Normalization should be aggressive — lowercase, restrict to `[a-z0-9_-]`, trim, dedupe, sort — and applied at the same code point for every resource so the database state is always canonical.

**Solution:** `App\Services\Catalog\TagNormalizer` is the single normalization path used by `SongController`, `AlbumController`, and `PlaylistController`. It lowercases, restricts to `[a-z0-9_-]`, validates length 2–24, deduplicates, sorts, and caps at `meridian.catalog.tag_max_count` (default 20). Tokens persist into the shared `catalog_tags` table; per-resource pivots `song_tags`, `album_tags`, `playlist_tags` reference `catalog_tags.id` so the same `jazz` row is reused everywhere.

---

## 8. Notification Frequency Limit Under Concurrent Sends

**Question:** The prompt requires "send-frequency limits of 3 per user per hour per template." Two simultaneous bulk sends targeting the same user could each read `count = 2` and both insert, producing 4 messages in the hour — a textbook race. How is the limit enforced under concurrency without serialising every send through a global lock?

**My Understanding:** A row-level pessimistic lock on the `(user_id, template_id, hour_bucket)` counter is the right granularity: contention is bounded to the same recipient + template + hour, never across the whole table. Per-recipient locks fan out naturally because most batches address mostly distinct users. The skipped recipients should be returned to the caller, not silently dropped — the operator needs to see the cap was hit.

**Solution:** `App\Services\Notifications\NotificationService::send()` runs the entire batch inside a DB transaction. For each recipient it issues `DB::table('notification_frequency_counters')->where(user_id, template_id, hour_bucket)->lockForUpdate()->first()`, compares against `meridian.notifications.frequency_per_hour` (default 3), and either inserts the notification + increments the counter or appends `{user_id, reason: "frequency_limit"}` to `data.skipped`. The recipient cap (default 10000) is checked twice — once at request validation and once at service entry — and exceeding it raises `DomainValidationException(NOTIFICATION_RECIPIENT_CAP_EXCEEDED)` returning HTTP 422.

---

## 9. Notification Templating Engine Surface

**Question:** Templates with "variable placeholders" can mean anything from `{{var}}` substitution to a full expression language (Twig, Handlebars). The bigger the surface, the bigger the injection blast radius — a template author who can include other templates or evaluate expressions has effectively code-execution against every notification request.

**My Understanding:** `{{var}}` substitution only, with no expressions, no includes, no conditionals. Missing variables render as empty strings rather than throwing, because notification sends must not fail because of an upstream data gap. Anything more sophisticated should be done in the caller before invoking the API.

**Solution:** `NotificationService::render()` is implemented as a single `preg_replace_callback` over `/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/`. The replacement looks up the variable in the `$variables` array and returns `(string) ($vars[$name] ?? '')` — missing variables become empty strings. There is no expression evaluation, no nested templates, and no escaping behavior beyond what the caller supplies, because templates are rendered into in-app messages with no HTML context.

---

## 10. Discipline Record Expiration

**Question:** The prompt specifies "expiration rules (default 365 days)" but leaves several details unspecified: per-type override, per-record override, who runs the expiration, and what state the record transitions to.

**My Understanding:** Three layers of override (global, type, per-record) gives operators the right knobs without forcing a schema change for every new policy. Expiration must run on a schedule rather than at read time, because reporting queries should never lazily mutate state. The `expired` status is distinct from `cleared` — the latter implies an explicit administrative decision.

**Solution:** `meridian.discipline.default_expiration_days` (env `DISCIPLINE_DEFAULT_EXPIRATION_DAYS`, default 365) is the global default. `DisciplinaryType.default_expiration_days` overrides it per type. `expires_in_days` on the create request overrides both per record. A scheduled job runs daily at 03:00 and transitions `active` records past `expires_at` to `expired` via `App\Services\Discipline\DisciplineService::transition()`, writing both the `disciplinary_records.status` change and a row to `disciplinary_history`. `cleared` is reserved for explicit administrative transitions invoked through `POST /discipline/records/{id}/transition`.

---

## 11. Result Entry: Future-Clock Tolerance

**Question:** The prompt requires "observed_at cannot be in the future by more than 5 minutes," but does not say what happens at exactly 5 minutes, whether the boundary is configurable, what error code clients should react to, or whether the failure is a 4xx (client-correctable) or 5xx (server inconsistency).

**My Understanding:** This is unambiguously a client-correctable validation condition — the client supplied a bad timestamp, possibly because of clock drift. It should be a 422 with a structured error code so a client can present a useful message (or auto-retry after re-syncing its clock) rather than treating it as an opaque server error. The boundary should be configurable because deployment environments differ in clock-sync rigour.

**Solution:** Configured via `meridian.results.observed_future_grace_seconds` (env `RESULT_OBSERVED_FUTURE_GRACE_SECONDS`, default 300). `App\Services\Results\ResultEntryService::ingest()` raises `App\Exceptions\DomainValidationException` with `code = RESULT_OBSERVED_AT_TOO_FAR_IN_FUTURE` and `details = {observed_at, grace_seconds}` when the boundary is exceeded. The exception renders to HTTP 422 through the standard validation envelope. Past timestamps are accepted without restriction (back-dated entries are a valid clinical use case).

---

## 12. Outlier Detection Reference Population

**Question:** "Outliers are flagged using configurable z-score thresholds (default |z| ≥ 3.0)" requires defining the population the score is computed against. Computing z over all results would mix codes with different units and scales — meaningless. Computing it over too small a population produces unstable means. How is the reference population chosen, and what happens when there is not enough data?

**My Understanding:** The population must be `(code, normalized_unit)`-scoped — a glucose result and a hemoglobin result share no statistics. Restricting to finalized rows avoids feedback loops where flagged-then-rejected values poison the mean. A minimum sample size protects against early-deployment instability: better to skip flagging than to flag based on five points.

**Solution:** `App\Services\Results\OutlierDetector::evaluate()` computes `AVG`, `STDDEV_SAMP`, `COUNT(*)` over `result_entries` filtered by the entry's own `code` and `normalized_unit`, restricted to `state = 'finalized'` and `observed_at >= now() - 365 days`. Detection runs only when `n >= 30` and `sd > 0`; otherwise the function returns `null` (no flag, not an error). When `|z| >= meridian.results.outlier_z_threshold` (default 3.0), a `result_outlier_flags` row is written with the z-score and the threshold used at the time, and the entry transitions to `flagged_outlier` requiring reviewer sign-off.

---

## 13. Service Account Throttling Scope

**Question:** "Configurable throttling (default 60 requests/min per account)" raises three questions: per-account vs. per-IP, per-minute vs. sliding window, and what storage backs the counter. A naïve implementation could put the counter in MySQL and double its load; a process-local in-memory counter would not survive a `php-fpm` worker hop.

**My Understanding:** Per-account is the correct scope — the throttle is an authorization concern, not an L4 concern, and a single account on multiple machines should still respect its budget. A discrete one-minute bucket is sufficient (sliding windows have a much higher implementation cost for marginal accuracy gain at this rate). The shared cache is the natural store: it is fast, atomic for `increment`, and operationally invisible.

**Solution:** `App\Http\Middleware\ServiceAccountThrottle` builds the cache key `svc:<service_account_id>:<YmdHi>` (one-minute discrete buckets) and reads `Cache::get($key, 0)`. If the count is at or above `principal.throttle_per_minute ?? meridian.service_accounts.default_throttle` (default 60), the request returns HTTP 429 with `error.code = SERVICE_ACCOUNT_THROTTLED`. Otherwise the count is incremented with a 90-second TTL (long enough to span the bucket boundary). Per-account override is stored on `service_accounts.throttle_per_minute` and admin-rotatable.

---

## 14. Field Masking in Logs and Exports

**Question:** The prompt requires "field-level masking for sensitive identifiers in logs and exports" but leaves unspecified: which fields, what masking algorithm (truncation, hashing, redaction), whether the masked output is correlatable across log lines, and whether the underlying database is also masked.

**My Understanding:** Masked output should be deterministic per deployment so an investigator can group log lines for the same user without ever seeing the user's raw identifier — that requires a keyed HMAC, not a random salt. The DB rows themselves must remain intact; masking is a serialization concern, not storage. The list of masked fields must be configurable because deployments differ in what counts as sensitive.

**Solution:** `App\Support\FieldMasker` HMAC-SHA256s the value with `meridian.logging.mask_key` (env `LOG_MASK_KEY`) and replaces it with `MASK:<first16-hex-of-hmac>`. The list lives at `meridian.logging.masked_fields` and currently includes credentials/secrets (`email`, `password`, `password_hash`, `token_ref`, `credential_ref_encrypted`, `access_token`, `secret`) and identifiers (`username`, `user_id`, `subject_user_id`, `recipient_user_id`, `actor_id`, `reviewer_id`, `created_by`, `initiated_by`, `owner_id`, `subject_id`, `subject_ref_id`, `leader_profile_id`, `evaluation_cycle_id`, `service_account_id`). The same masker is applied by `StructuredJsonFormatter` (logs), `ExportController::run()` (export files), and `AuditLogger::record()` (`before_redacted`/`after_redacted` snapshots). DB columns are never altered.

---

## 15. Audit Before/After Hashes vs. Full Snapshots

**Question:** The prompt requires audit tables capturing "before/after hashes." A pure hash is enough to detect tampering but not to investigate an incident — a forensic question like "what was the user's role two weeks ago" is unanswerable from a hash. Should the audit log carry both hashes and full snapshots, and how should snapshots interact with the masking policy?

**My Understanding:** Both. The hash provides integrity (you can verify the snapshot has not been edited), the snapshot provides forensic context, and the masking policy means the snapshot does not reintroduce sensitive identifiers. Storing them in the same row keeps audit reads simple and means a single index on `request_id` returns the full picture for a given request.

**Solution:** `App\Services\AuditLogger::record()` writes one row to `audit_entries` containing `actor_type`, `actor_id`, `action`, `resource_type`, `resource_id`, `request_id`, `before_hash` (SHA-256 of the unredacted JSON), `after_hash` (same), and `before_redacted` / `after_redacted` JSON columns produced by `FieldMasker::maskArray`. The hashes are computed against the unredacted bytes so they verify the actual state at the moment of the action; the redacted columns are what an investigator reads. Admin endpoints (`/api/admin/*`) are also wrapped in `AuditAdminActions` middleware to capture the route layer in addition to the controller's own `AuditLogger::record` call.

---

## 16. Data Scopes: Subject, Time-Range, and Out-of-Scope Rows

**Question:** The prompt names "data scopes (campus/organization, subject, and time-range)" but does not specify how scopes interact (intersection or union), how out-of-scope rows are filtered (404 vs. empty), or whether scopes are enforced at the query level or the row level. Inconsistent enforcement is a common source of horizontal-privilege bugs.

**My Understanding:** Scopes intersect — a user with `subject in {A,B}` and `time >= X` should see only rows matching both. Filtering must happen at the query layer for list endpoints (so out-of-scope rows are never serialized) and at the row layer for show/transition endpoints (so guessing an id does not leak information). Out-of-scope rows on a direct fetch should return an authorization error, not a 404, because a 404 would still leak the row's existence.

**Solution:** `App\Services\ScopedAccess::fromRequest()` reads the materialized `data_scope` request attribute set by `EnforceDataScope` middleware. `ScopedAccess::applyTo($query, $scope, $opts)` adds `WHERE` clauses for subject inclusion and time-range bounds; every list endpoint (catalog, behavior timeline, results, discipline records, exports) calls it. `ScopedAccess::permits($scope, $row, $opts)` is the row-level guard called from `show`, `update`, `publish`, `transition`, and `review` endpoints; failure raises `Illuminate\Auth\Access\AuthorizationException` (HTTP 403). Discipline stats additionally constrain `whereIn('subject_user_id', $scope['subject'])` so cross-subject aggregates respect the principal's view.

---

## 17. Deterministic Pagination Tiebreaker

**Question:** The prompt requires "results returned in deterministic order for idempotent pagination." Sorting by `updated_at desc` is not deterministic — two rows with identical timestamps can swap between requests, breaking page boundaries (a row appears on page 1 in one request and page 2 in the next). What tiebreaker keeps pagination stable, and how does it apply when the user supplies an arbitrary sort?

**My Understanding:** The primary key, ascending, appended after every user-supplied sort, is the smallest sufficient tiebreaker. It is unique by definition, indexed, and cheap to add to any compound order-by. Defaulting `per_page` to a moderate value (20) and capping it (200) keeps the response payload bounded.

**Solution:** `App\Services\Catalog\DeterministicPaginator::paginate()` accepts an explicit `[[field, dir], ...]` sort spec from the controller and always appends `id ASC` before issuing the query. `per_page` defaults to 20 and is capped at 200. Every catalog list endpoint passes through this paginator; behavior timeline, notification inbox, results list, and discipline records list use the equivalent inline pattern (`->orderByDesc('created_at')->orderByDesc('id')`) for the same effect.

---

## 18. CSV Import: All-or-Nothing vs. Partial Success

**Question:** "CSV import" for results entry can mean either transactional (one bad row aborts the entire file) or row-by-row with a per-line outcome. Each has trade-offs: transactional protects against partial state but loses 999 good rows because of one bad one; row-by-row preserves data but requires a structured response so the operator knows which rows failed.

**My Understanding:** Row-by-row is the right model for a clinical-style import because the cost of redoing an import is high and rejected rows are often correctable in isolation. The response must enumerate per-row outcomes so the operator can reconcile. A persistent batch entity makes the import auditable.

**Solution:** `App\Services\Results\CsvImportService::import()` opens a `result_import_batches` row, then iterates the file writing one `result_import_rows` row per line carrying the input payload and the outcome (`accepted` with the resulting `result_entry_id`, or `rejected` with the validation error). Successful rows go through the same `ResultEntryService::ingest()` path as manual creates, so unit normalization, future-clock guard, and outlier detection apply uniformly. The endpoint returns the batch with `->load('rows')` so the caller sees per-row status in a single response.

---

## 19. Backups and Single-Node Deployment

**Question:** "Nightly local backups" leaves the format, storage, retention, and consistency model open. A simple `mysqldump` is portable but not point-in-time-consistent under load; binlog shipping is overkill for a single-node deployment. Where do backup files go, and what guarantees the backup is internally consistent?

**My Understanding:** `mysqldump --single-transaction --quick` is the right balance — a single-transaction snapshot is consistent against a transactional engine (InnoDB) without locking writers, and gzip-compressed dumps are trivial to ship to external storage later if the operator chooses. Retention of the backup files belongs to the host (logrotate / file-system housekeeping); the application should not delete its own backups, because that is one bug away from data loss.

**Solution:** A scheduled task runs daily at 02:00 (container time) and executes `mysqldump --single-transaction --quick | gzip > $BACKUP_TARGET_PATH/<date>.sql.gz`. The target path is configurable via `BACKUP_TARGET_PATH` (default `storage/app/backups` or `/var/lib/meridian/backups` in container). Each run records to `backup_runs` so `/api/admin/backups` returns the recent history. Retention is handled at the OS level — the application never deletes a successfully-written dump.

---

## 20. SSO Adapter Surface and Offline Guarantee

**Question:** "Optional offline SSO explicitly limited to on-prem LDAP/Kerberos connectors" is a strong constraint: any code path that could resolve a hostname externally must be unreachable. How is the SSO surface kept minimal, and what happens when the configured LDAP/Kerberos endpoint is unreachable — fail closed, fall back, or block login?

**My Understanding:** The connector should be a stub interface in this build (deployment-specific adapters are written against `sso_connectors` rows by the operator) so the codebase carries no networking code by default. When unreachable, the system must fall back to local credentials only — never to an internet IdP, because the prompt forbids external calls. Login should not block on SSO availability for users with valid local credentials.

**Solution:** `sso_connectors` rows describe the connector type and parameters; the adapter is a stub in this codebase and the local username/password path in `AuthService::login()` is always authoritative. There is no fallback to an external IdP under any failure mode. `meridian.offline = true` (env `OFFLINE_MODE`, default true) is a static flag asserting the offline posture, and `App\Support\AssertSecrets` validates at boot that no credentials reference external services.
