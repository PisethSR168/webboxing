# We Booking

Hotel reservation web application (`HotelReservationSystem/`) and REST API (`api/`) built with PHP 8.2+ and MySQL / MariaDB.

## Project Structure

- `index.html` — server installation check landing page
- `HotelReservationSystem/` — web portal for `admin`, `manager`, `staff`, and `user` (customer) roles
- `api/` — REST API endpoints (health, auth, hotels, rooms, room types, reservations, payments, reviews, favorites, notifications, uploads, dashboard)
- `lib/` — shared database, booking, dashboard, room management, admin, and media helpers
- `config/` — shared DB and JWT configuration (`config/app.php`)
- `database/` — fresh install and schema upgrade SQL scripts
- `hotel_management_db (3).sql` — current populated database dump matching the bundled uploads
- `tests/` & `verification/` — unit/regression tests and static dump-to-code audit script

## Setup & Installation

### 1. Database

Import one of the SQL files into a database named `hotel_management_db` (or set `WE_BOOKING_DB_NAME`):

- **Sample data (matches `HotelReservationSystem/uploads/`)**: import `hotel_management_db (3).sql`
- **Clean empty/starter schema**: import `database/fresh-install.sql`
- **Existing database upgrade**: back up first, then run `database/upgrade-existing.sql` (and `database/update-manager-staff.sql` if upgrading manager/staff panel columns)

### 2. Configuration & Secrets

`config/app.php` reads environment variables first and falls back to local defaults (`localhost:3306`, DB `hotel_management_db`, user `root`, empty password):

- `WE_BOOKING_DB_HOST`
- `WE_BOOKING_DB_PORT`
- `WE_BOOKING_DB_NAME`
- `WE_BOOKING_DB_USER`
- `WE_BOOKING_DB_PASSWORD`
- `WE_BOOKING_JWT_SECRET` (required for `api/`, at least 32 characters)

Instead of `WE_BOOKING_JWT_SECRET`, you can generate a local `config/jwt-secret.key` (gitignored):

```bash
php -r "echo bin2hex(random_bytes(32));" > config/jwt-secret.key
```

For optional payment gateways, see:

- `HotelReservationSystem/docs/BAKONG_KHQR_SETUP.md` (copy `HotelReservationSystem/config/bakong.local.example.php` to `HotelReservationSystem/config/bakong.local.php`, which is gitignored)
- `HotelReservationSystem/docs/ABA_PAYWAY_SETUP.md`

### 3. Run Locally

#### Option A: XAMPP / Apache
1. Place or link this folder into your web server root (e.g., `htdocs/we-booking`).
2. Start Apache and MySQL/MariaDB.
3. Open:
   - `http://localhost/we-booking/`
   - `http://localhost/we-booking/api/index.php` (API path check)
   - `http://localhost/we-booking/api/health.php` (database & schema check)
   - `http://localhost/we-booking/HotelReservationSystem/` (web app)

#### Option B: PHP Built-in Server
```bash
php -S 127.0.0.1:8080 -t .
```
Then open `http://127.0.0.1:8080/` or `http://127.0.0.1:8080/HotelReservationSystem/`.

## Verification

Run the PHP syntax check and regression tests (macOS/Linux):

```bash
bash CHECK-SERVER.command
```

Or on Windows / any environment with PHP 8.2+ and Python 3:

```powershell
php tests/media_test.php
php tests/room_permissions_test.php
php tests/dashboard_test.php
python verification/audit_package.py "hotel_management_db (3).sql"
```
