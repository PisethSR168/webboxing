# We Booking — 404 path fix

## Install on Mac XAMPP

1. Back up your current we-booking folder and database.
2. Extract this ZIP. Copy the inner `we-booking` folder into `/Applications/XAMPP/xamppfiles/htdocs/`.
3. The final file must be `/Applications/XAMPP/xamppfiles/htdocs/we-booking/api/index.php` — do not add another we-booking folder inside it.
4. Preserve your current `config/app.php`, `config/jwt-secret.key` and `HotelReservationSystem/uploads/` when merging with an existing installation. Do not replace your uploaded photos or reset your database.
5. Start Apache and MySQL in XAMPP.
6. Open `http://localhost/we-booking/api/index.php` on the Mac. A success JSON confirms the API path; it does not require MySQL.
7. Open `http://localhost/we-booking/api/health.php`. A database/schema failure is a separate issue from 404. Check `config/app.php`. If needed, back up the database then use `database/upgrade-existing.sql`; use `fresh-install.sql` only for a new empty database.

## Android connection

- Emulator API base: `http://10.0.2.2/we-booking/api/`
- Emulator media base: `http://10.0.2.2/we-booking/HotelReservationSystem/uploads/`
- Real phone: replace `10.0.2.2` with the Mac LAN IP; use the same Wi-Fi.
- If Apache uses a custom port, include it after the host, for example `http://10.0.2.2:8080/we-booking/api/`.
- In the debug app use Server Settings to enter the API URL above and save. Existing saved URLs may override build defaults.
- Reopen the app after saving the correct server address.
- Release builds require an HTTPS server; these HTTP instructions are for local debug builds.

## What changed

- Moved `backend/we-booking/api`, `lib`, `config` and `database` into the installation root, beside `HotelReservationSystem`.
- Added missing authenticated `api/uploads/image.php` and `api/auth/sessions.php`.
- Added a DB-independent API path check and root landing page.
- Corrected the schema upgrade filename in the health response.
- No Android APK was rebuilt. The included APK is the original uploaded build.

## Validation limits

- Static route and dependency checks only: all fixed/dynamic endpoint paths used by the current Android source exist.
- No PHP runtime, MySQL or user's XAMPP is available here. PHP execution, login, uploads and live database behavior must be checked on your Mac.
