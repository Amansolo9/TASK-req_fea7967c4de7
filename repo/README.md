# Meridian Records & Compliance Backend

Single-node, fully offline Laravel 11 + MySQL 8 backend for music catalog operations, behavioral analytics, in-app notifications, rewards/penalties governance, structured result-entry validation, and secure administration.

---

## Quickstart (one command)

After `git clone`, the entire stack — composer install, schema, seed data — bootstraps inside the containers automatically. **No host-side composer or DB setup is required.**

```
docker-compose up -d
```

(Equivalent on Compose v2: `docker compose up -d`. Both forms are supported.)

The first `up` will:
1. build the PHP-FPM image,
2. start MySQL with `meridian` and `meridian_test` databases (created by `docker/mysql/init.sql`),
3. run `composer install` and `php artisan migrate --seed` automatically inside the `app` container's entrypoint,
4. start the scheduler and queue worker.

API is then available at `http://127.0.0.1:8080`.

### Prerequisites

- Docker Engine ≥ 24, Docker Compose ≥ 2.20 (legacy `docker-compose` v1 also works).
- Linux, macOS, or Windows with WSL2.
- No internet access required after the image is built.

### Bring it down

```
docker-compose down            # keep data
docker-compose down -v         # also wipe MySQL + uploads
```

---

## Verification (deterministic API smoke test)

After `docker-compose up -d`, confirm the system works with the following exact request/response pairs. Run these on the host; `curl` is the only host requirement.

### 1. Public health

```
curl -sS http://127.0.0.1:8080/
```

Expected response (HTTP 200):
```json
{"service":"meridian","status":"ok"}
```

### 2. Login as the seeded admin

```
curl -sS -X POST http://127.0.0.1:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username":"admin","password":"admin-meridian-12!"}'
```

Expected (HTTP 200):
```json
{
  "data": {
    "access_token": "<64-char opaque token>",
    "expires_in_minutes": 720,
    "user": {"id":1,"username":"admin","role_id":1}
  },
  "meta": {"request_id":"<uuid>"},
  "error": null
}
```

Capture the token:
```
TOKEN=$(curl -sS -X POST http://127.0.0.1:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username":"admin","password":"admin-meridian-12!"}' \
  | python3 -c "import sys,json; print(json.load(sys.stdin)['data']['access_token'])")
```

### 3. Authenticated identity

```
curl -sS http://127.0.0.1:8080/api/auth/me -H "Authorization: Bearer $TOKEN"
```

Expected (HTTP 200) — `principal_type` is `user` and `role_id` is the administrator role.

### 4. Create a song (write path + audit)

```
curl -sS -X POST http://127.0.0.1:8080/api/catalog/songs \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"title":"First","artist":"Demo","duration_seconds":180,"audio_quality":"MP3_320","tags":["demo"]}'
```

Expected (HTTP 201) — body includes `"semantic_version":"0.1.0"`, `"publish_state":"draft"`, and the normalized tag `demo`.

### 5. Publish

```
curl -sS -X POST http://127.0.0.1:8080/api/catalog/songs/1/publish \
  -H "Authorization: Bearer $TOKEN"
```

Expected (HTTP 200) — `"publish_state":"published"`, `"semantic_version":"0.2.0"`.

### 6. Search idempotency

```
curl -sS "http://127.0.0.1:8080/api/catalog/songs?artist=Demo&sort=title&dir=asc&page=1&per_page=10" \
  -H "Authorization: Bearer $TOKEN"
```

Expected (HTTP 200) — same `data.data` list every time the request is replayed under unchanged data.

### 7. Logout

```
curl -sS -X POST http://127.0.0.1:8080/api/auth/logout -H "Authorization: Bearer $TOKEN"
```

Expected (HTTP 200) — `"data":{"ok":true}`. Subsequent `/api/auth/me` with the same `$TOKEN` returns 401.

If all 7 steps return the expected results, the system is verified.

---

## Demo credentials by role

The seeder (`database/seeders/DatabaseSeeder.php`) creates one administrator user; additional role users are created on demand through the admin API. Full role × permission matrix:

| Role | Username | Password | Capabilities |
|---|---|---|---|
| Administrator | `admin` | `admin-meridian-12!` | every permission key (`admin.all`, plus every other key in the seeder) |
| Catalog Operator | created via `POST /api/admin/users` with `role_id` of `catalog_operator` | operator-set | `catalog.create`, `catalog.update`, `catalog.publish`, `catalog.search` |
| Behavioral Analyst | created via admin API, role `behavioral_analyst` | operator-set | `behavior.ingest`, `behavior.analytics.view` |
| Notification Operator | created via admin API, role `notification_operator` | operator-set | `notifications.template.manage`, `notifications.send` |
| Reviewer | created via admin API, role `reviewer` | operator-set | `results.review`, `discipline.review`, `discipline.manage` |
| Guest | default for any user without a role | n/a | none — read-only on a few authenticated endpoints |
| Machine Client | `POST /api/admin/service-accounts` returns `secret` once | rotated secret | role-scoped; default 60 RPM throttle, encrypted at rest |

**Change `admin-meridian-12!` immediately on first run** — it is a development bootstrap value, not a production password. Resolve `role_id` values via `GET /api/admin/permissions`.

To create a non-admin user:
```
curl -sS -X POST http://127.0.0.1:8080/api/admin/users \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"username":"analyst1","password":"AnalystPass-12345","role_id":3}'
```

---

## Test suite

Run the full test suite end-to-end against real MySQL with one command:

```
bash run_tests.sh
```

This script:
1. Generates ephemeral `APP_KEY`, `LOG_MASK_KEY`, `SERVICE_ACCOUNT_CREDENTIAL_KEY` into a local `.env` (gitignored — secrets are never committed).
2. Builds the `app` image, starts MySQL, waits for health.
3. Runs `migrate:fresh --force` against the production DB.
4. Runs `php artisan test` against the `meridian_test` database.

No mocks. Every API test goes through the real Laravel HTTP kernel against real MySQL via `RefreshDatabase`. Coverage as of the latest passing run: **every route in `routes/api.php` and `routes/web.php` has at least one feature test that exercises it**.

What is *not* claimed:
- 100% line/branch coverage (some defensive branches not directly tested).
- Concurrency races on notification frequency counters under heavy parallel load (single-node test harness).
- p95 latency at 200 RPS — verified separately via a benchmark harness, not phpunit.
- LDAP/Kerberos connector adapters (interface-only; deployment-specific).

---

## API endpoints

Endpoints are grouped by domain. Every authenticated endpoint accepts `Authorization: Bearer <token>` issued by `POST /api/auth/login`. Service-account clients use `X-SA-Id` + `X-SA-Secret` headers.

| Endpoint | Method | Permission |
|---|---|---|
| `/` | GET | (public) health probe |
| `/api/auth/login` | POST | (public) local username + password |
| `/api/auth/logout` | POST | authenticated |
| `/api/auth/logout-all` | POST | authenticated |
| `/api/auth/me` | GET | authenticated |
| `/api/catalog/songs` | GET / POST | authenticated / `catalog.create` |
| `/api/catalog/songs/{id}` | GET / PUT | authenticated / `catalog.update` |
| `/api/catalog/songs/{id}/publish`, `/unpublish` | POST | `catalog.publish` |
| `/api/catalog/albums` | GET / POST | authenticated / `catalog.create` |
| `/api/catalog/albums/{id}` | GET / PUT | authenticated / `catalog.update` |
| `/api/catalog/albums/{id}/publish`, `/unpublish` | POST | `catalog.publish` |
| `/api/catalog/playlists` | GET / POST | authenticated / `catalog.create` |
| `/api/catalog/playlists/{id}` | GET / PUT | authenticated / `catalog.update` |
| `/api/catalog/playlists/{id}/publish`, `/unpublish` | POST | `catalog.publish` |
| `/api/behavior/events` | POST | `behavior.ingest` |
| `/api/behavior/timeline` | GET | `behavior.analytics.view` |
| `/api/behavior/profile/recompute` | POST | `behavior.analytics.view` |
| `/api/behavior/recommendations` | GET | `behavior.analytics.view` |
| `/api/notifications/templates` | GET / POST | `notifications.template.manage` |
| `/api/notifications/send` | POST | `notifications.send` |
| `/api/notifications/inbox` | GET | authenticated (recipient-only filter) |
| `/api/notifications/{id}/read` | POST | authenticated (recipient-only) |
| `/api/notifications/subscriptions` | GET / POST | authenticated |
| `/api/notifications/subscriptions/{id}` | PATCH / DELETE | authenticated (owner-only) |
| `/api/discipline/types` | GET / POST | authenticated / `discipline.manage` |
| `/api/discipline/records` | GET / POST | authenticated / `discipline.manage` |
| `/api/discipline/records/{id}` | GET | authenticated (scope-checked) |
| `/api/discipline/records/{id}/transition` | POST | `discipline.manage` |
| `/api/discipline/stats` | GET | authenticated |
| `/api/results` | GET / POST | authenticated / `results.entry` |
| `/api/results/import-csv` | POST | `results.entry` |
| `/api/results/{id}` | GET | authenticated (scope-checked) |
| `/api/results/{id}/review` | POST | `results.review` |
| `/api/exports` | POST | `exports.run` |
| `/api/admin/*` | * | `admin.all`, route-layer audited |

---

## Operations

- **Logs**: `storage/logs/meridian.log` — structured JSON, request-id correlated, sensitive identifiers HMAC-masked.
- **Backups**: `BACKUP_TARGET_PATH` (default `/var/lib/meridian/backups`) — nightly `mysqldump | gzip` via the scheduler container at 02:00 UTC.
- **Schedule**: catalog popularity (hourly), preference recompute (hourly), discipline expiration (daily 03:00), backup (daily 02:00).
- **Workers**: `worker` container runs `php artisan queue:work` (database driver) for any deferred jobs.

See `ASSUMPTIONS.md` for non-trivial decisions, configurable defaults, and explicit interpretations.
