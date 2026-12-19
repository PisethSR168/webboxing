# Role permissions

| Role | Access |
|---|---|
| Admin | All hotels, users, managers, staff, rooms, reservations, payments and reports. |
| Manager | Only assigned `users.hotel_id`: rooms CRUD, hotel staff CRUD, hotel reservations, guests and reports. |
| Staff | Only assigned `users.hotel_id`: view room status, check bookings, confirm/cancel a pending booking, check payment, confirm payment, check-in and check-out. |

Run `manager_hotel_migration.sql`, then assign a `hotel_id` to every manager and staff account. Never assign a manager or staff account without a hotel.
