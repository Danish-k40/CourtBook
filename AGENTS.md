# AGENTS.md: CourtBook

Instructions for AI coding agents working in this repository. Human-facing docs are in `README.md`.

## What this project is

A Laravel 12 (PHP 8.2+) **Badminton Venue Booking module**. It is an interview assignment, so **scope is fixed**: three APIs plus one bonus view. Do not add endpoints, features or packages unless the user explicitly asks.

| # | Endpoint | Purpose |
|---|---|---|
| 1 | `POST /api/bookings` | Reserve a slot exclusively (no double booking) |
| 2 | `GET /api/reports/venues` | Venues with confirmed booking counts, filters, pagination, top/bottom N |
| 3 | `GET /api/reports/venues/performance` | Monthly category (A–D) and dense rank per venue |
| Bonus | `GET /dashboard` | Blade view visualising the reports |
| Auth | `POST /api/auth/login` | `username` + `password` → Sanctum Bearer token (support only) |
| Courts | `GET /api/courts` | Court lookup with venue and `bookable` flag, so clients can get encrypted `court_id`s (support only) |

## Commands

```bash
composer setup                       # install, .env, app key, SQLite file, migrate + seed (safe to re-run)
php artisan migrate:fresh --seed     # rebuild DB + deterministic demo data (user: demo / password)
php artisan test                     # full suite (65 tests); must stay green
php artisan test --filter=ReserveSlotTest
./vendor/bin/pint                    # code style (Laravel preset); run before finishing
./vendor/bin/pint --test             # style check only
php artisan serve --port=8001        # port 8000 is used by another project on the dev machine
```

Regenerate the Postman collection whenever an API request or response shape changes. Run it against a running server on a freshly seeded DB:

```bash
php scripts/generate-postman-collection.php http://127.0.0.1:8001 docs/postman
```

The script runs every scenario for real and must end with `Mismatches: 0`. It writes the collection and the local environment. Never hand-edit either JSON file.

## Architecture (follow it for any change)

```
Route → FormRequest → DTO → Controller (+ Policy) → Service → Repository → Resource → ApiResponse
```

| Layer | Location | Rule |
|---|---|---|
| FormRequest | `app/Http/Requests/**` | Input **format** only (types, formats, `exists`). Exposes `toDto()`. |
| DTO | `app/DTOs/**` | `final readonly` classes with `fromRequest()`. Services never receive `Request` or raw arrays. |
| Controller | `app/Http/Controllers/Api/*` | Thin: authorize, call one service method, return `ApiResponse::success(Resource)`. No queries. |
| Policy | `app/Policies/BookingPolicy.php` | Only active venues/courts are bookable (403). |
| Service | `app/Services/**` | Use-case logic, transactions, logging. **Business rules live here** (`BookingRuleValidator`), not in FormRequests. |
| Repository | `app/Repositories/Contracts` (interfaces) + `Eloquent/` | **All SQL lives here.** Bind new interfaces in `RepositoryServiceProvider`. |
| Resource | `app/Http/Resources/*` | Output shape. API 3 must return exactly `venue_id, venue_name, booking_count, category, rank`. Ids are always `public_id` (see Encrypted ids). |
| Helpers | `app/Support/{ApiResponse,Time,Period,PublicId}.php` | Reuse them; don't re-implement time formatting, date ranges or the JSON envelope. |
| Errors | `app/Exceptions/ApiExceptionRenderer.php` | The only place exceptions become JSON. Domain errors extend `BookingException` (set `$status` / `$errorCode`). |

## Business rules (do not change without being asked)

- **Working hours:** `start_time >= venue.open_time` and `end_time <= venue.close_time`.
- **Overlap:** half-open `[start, end)`. Overlap means `start < :end AND end > :start`, among **confirmed** bookings on the same court. Back-to-back slots are allowed.
- **Advance window:** booking date ≤ today + 30 days (inclusive). Past slots are rejected.
- **Duration:** 30–120 minutes, inclusive. Constants are in `BookingRuleValidator`.
- **Time zone:** all dates and times are wall-clock values in the **venue timezone** (default `Asia/Kolkata`), stored as strings (`Y-m-d`, `H:i:s`). Don't add a `date` cast to `booking_date`: it would store `Y-m-d 00:00:00` on SQLite and break range queries.
- **Reports:** count only `status = confirmed`. Venues with 0 bookings must appear (LEFT JOIN). Top/Bottom N are computed over the whole filtered set, not the current page.
- **Categories:** A > 15, B 10–15, C 5–9, D < 5. `App\Enums\VenueCategory::fromCount()` is the single source of truth.
- **Ranking:** `DENSE_RANK()`. Ties share a rank (1, 1, 2), ordered by name.

## Concurrency (critical, keep intact)

`BookingService::reserve()` runs inside `DB::transaction(..., 3)`. `BookingRepository::lockCourt()` takes `SELECT … FOR UPDATE` on the court row **before** the overlap check and the insert.

- On **SQLite**, the repository first does a no-op `UPDATE courts SET id = id`. SQLite has no row locks, and on PHP < 8.4 Laravel ignores `transaction_mode`. Removing that line re-introduces "database is locked" failures.
- `tests/Feature/ConcurrentBookingTest.php` starts 10 real PHP processes and asserts exactly 1 success. Run it after touching booking, locking or DB config.

## Encrypted ids (every id, in and out)

No database id may cross the API boundary. `App\Support\PublicId` encrypts `(model type, id)` with AES-256 keyed from `APP_KEY`: deterministic, 22 URL-safe chars, typed (a venue id never decodes as a court id), tamper-evident.

- **Output:** every model uses `HasPublicId`. Resources return `$model->public_id` (or `PublicId::encode(Model::class, $id)` for raw query rows). Never `$this->id`. This includes ids inside messages (e.g. the 409 text) and echoed filters.
- **Input:** FormRequests `use DecodesPublicIds` and list fields in `publicIds()` (`field => Model::class`). Values are decrypted in `validationData()`, so rules (`exists`), DTOs and repositories keep working with integers. Invalid values become `0` and fail `exists`. The request input is not modified, so pagination links stay encrypted.
- **Inside the app** (DB, DTOs, repositories, logs) ids stay integers.
- Login tokens are returned without Sanctum's `id|` prefix.
- `EncryptedIdsTest` fails if any `id` / `*_id` in a response is not encrypted. Add new endpoints to it.

## API conventions

- Success: `{ success: true, message, data, [links, meta] }`. Error: `{ success: false, message, error_code, [errors] }`.
- Status codes: 401 `UNAUTHENTICATED`, 403 `FORBIDDEN`, 404 `NOT_FOUND`, **409 `SLOT_UNAVAILABLE`** (overlap), 422 `VALIDATION_ERROR` / `BOOKING_RULE_VIOLATION`, 429, 500 `SERVER_ERROR`.
- Paginated lists use Laravel paginators with `->withQueryString()`.
- `BookingException`s are in `dontReport` (expected outcomes). They are logged to the `bookings` channel instead.

## Testing

- Tests use in-memory SQLite, and the clock is frozen at **2026-12-14 10:00 Asia/Kolkata** (`tests/TestCase.php`). Use the helpers there: `makeCourt()`, `bookFor()`, `seedBookings()`.
- `Log` is a spy in tests: `Log::channel(...)` returns the spy.
- Every behaviour change needs a test. Feature tests go under `tests/Feature`; pure logic (validator, enum) goes under `tests/Unit`.
- Seeded data is deterministic and documented in `database/seeders/BookingSeeder.php`. The README and Postman examples depend on it, so keep the counts (16, 10, 10, 5, 4, 2, 1, 0, 0) and keep the data small unless asked.

## Code style

- PSR-12 via Pint. Constructor property promotion, `readonly`, typed signatures, `match` over `switch`.
- Keep comments rare. Explain **why** (locking, overlap math, ranking), never restate the code. No boilerplate docblocks.
- Name things like the existing code: `fromRequest()`, `toDto()`, `toArray()`, `*Repository` / `*RepositoryInterface`, `*Service`, `*Resource`, `*Request`.

## Docs that must stay in sync

If you change behaviour, update all three in the same change:

1. `README.md`: keep it short. Update setup, the endpoints table, rules and the test count. Detailed examples belong in Postman.
2. `docs/postman/CourtBook.postman_collection.json`: regenerate it with the script; don't hand-edit.
3. Tests.

## Don'ts

- Don't add endpoints, roles, packages or abstractions beyond the assignment unless asked.
- Don't return or accept a plain database id anywhere in the API.
- Don't put queries in controllers or business rules in FormRequests.
- Don't remove the court-row lock or the SQLite no-op `UPDATE`.
- Don't commit `.env`, `database/database.sqlite` or `storage/logs/*`.
- Don't run `migrate:fresh` against a non-local database.

## Environment notes (dev machine)

- Windows with PHP 8.2 (XAMPP). The Git Bash and PowerShell shells are both available.
- Default DB is SQLite (`database/database.sqlite`). MySQL 8 / MariaDB 10.6+ is supported with no code changes.
- Port **8000 is taken** by another local project. Use `--port=8001` (or any free port) and set the Postman `base_url` to match.
