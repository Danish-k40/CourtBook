# CourtBook: Badminton Venue Booking Module

A Laravel 12 REST API for booking badminton courts, with venue reports, monthly rankings and a dashboard.

**📘 API documentation:** https://documenter.getpostman.com/view/34638933/2sBYPy2XDU

---

## Setup

**Requirements:** PHP 8.2+ (with `pdo_sqlite`) and Composer 2. No Node.js or database server is needed.

```bash
composer setup        # installs dependencies, creates .env, app key and SQLite database, loads demo data
php artisan serve     # http://127.0.0.1:8000
```

- **Demo login:** `demo` / `password`
- **Dashboard:** http://127.0.0.1:8000/dashboard
- **Tests:** `php artisan test` (65 tests)

`composer setup` is safe to re-run: it keeps your `.env` and resets the demo data.

<details>
<summary>Manual setup, or MySQL instead of SQLite</summary>

```bash
composer install
cp .env.example .env              # Windows: copy .env.example .env
php artisan key:generate
touch database/database.sqlite    # Windows: type nul > database\database.sqlite
php artisan migrate:fresh --seed
```

For MySQL 8 / MariaDB 10.6+, set `DB_CONNECTION=mysql` and the `DB_*` values in `.env`, then run `php artisan migrate:fresh --seed`. No code changes are needed.
</details>

---

## Try the API

**Postman (easiest):** import both files from `docs/postman/` and select the **CourtBook – Local** environment. Every request then works on **Send**: the collection logs in and looks up ids automatically. To check every rule at once, run the **Test Scenarios** folder.

**curl:**

```bash
# 1. Log in, copy data.token
curl -X POST http://127.0.0.1:8000/api/auth/login -H "Accept: application/json" \
  -H "Content-Type: application/json" -d '{"username":"demo","password":"password"}'

# 2. Get a court id (data[].id)
curl "http://127.0.0.1:8000/api/courts?bookable=true" -H "Accept: application/json" -H "Authorization: Bearer <token>"

# 3. Book it
curl -X POST http://127.0.0.1:8000/api/bookings -H "Accept: application/json" -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" -d '{"court_id":"<court id>","booking_date":"2026-12-20","start_time":"10:00","end_time":"11:00"}'
```

---

## Endpoints

All endpoints except login need `Authorization: Bearer <token>`.

| Endpoint | Purpose |
|---|---|
| `POST /api/auth/login` | Get a token |
| `GET /api/courts` | List courts and their ids. Filters: `bookable`, `venue_id` |
| `POST /api/bookings` | **API 1:** reserve a slot |
| `GET /api/reports/venues` | **API 2:** venues with booking counts, plus top and bottom N |
| `GET /api/reports/venues/performance` | **API 3:** monthly category and rank |
| `GET /dashboard` | **Bonus:** visual report |

**API 1: booking rules**
- Must fall within the venue's working hours.
- Must not overlap a confirmed booking on the same court. Back-to-back slots are fine.
- At most 30 days ahead, and not in the past.
- Duration from 30 minutes to 2 hours.

**API 2: filters**
- `month`, `year`, `venue_id`, `min_count`, `max_count`, `sort_by`, `sort_dir`, `top_n`, `page`, `per_page`.
- Only confirmed bookings are counted.

**API 3: categories and rank**
- Categories: A > 15 · B 10–15 · C 5–9 · D < 5 bookings in the month.
- Rank 1 = most bookings. Ties use **dense rank** (1, 2, 2, 3).

**Errors** all use one format: `{ "success": false, "message", "error_code", "errors" }`.

| Status | When |
|---|---|
| 401 | Missing or invalid token |
| 403 | Venue or court is inactive |
| 409 | Slot already booked |
| 422 | Invalid input or a booking rule broken |
| 429 | Too many requests |

**IDs are encrypted.** Every id is a 22-character string, never a database number. Get court ids from `GET /api/courts`. Plain numbers are rejected.

---

## How it's built

| Requirement | Implementation |
|---|---|
| Clean architecture | Route → FormRequest → DTO → Controller → Service → Repository → API Resource |
| Policies | `BookingPolicy`: only active venues and courts can be booked |
| No double bookings | A database transaction locks the court row before checking for overlaps. A test fires 10 parallel requests and exactly 1 succeeds |
| Validation & errors | FormRequests, `BookingRuleValidator`, and one JSON error handler |
| Logging | Every request is logged (`storage/logs/api-*.log`), and so is every booking result (`bookings-*.log`) |
| Database | Required fields, constraints and indexes, in `database/migrations` |

**Demo data:** 9 venues and 21 courts (one venue is inactive). Confirmed bookings this month are 16, 10, 10, 5, 4, 2, 1, 0, 0, which covers every category and includes ties.

**Assumptions:**
- Times are in the venue's timezone (default Asia/Kolkata).
- Limits are inclusive.
- An overlap returns 409 and a rule violation returns 422.
