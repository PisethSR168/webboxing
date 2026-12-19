# Admin full functions

Use `admin/user_management.php` to create, edit, delete, activate, deactivate, and assign hotel access for all accounts.

- **Admin**: leave Hotel empty; access every hotel and every Admin page.
- **Manager**: select exactly one Hotel; can operate only that hotel.
- **Staff**: select exactly one Hotel; can work only on bookings, rooms, payments, check-in and check-out for that hotel.
- **User**: leave Hotel empty; customer booking account.

Before using the role pages, import `role_permissions_fix.sql` into `hotel_management_db`.
