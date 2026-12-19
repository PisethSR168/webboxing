# HotelReservationSystem - ABA PayWay integration

This version adds a real ABA PayWay/KHQR payment flow to the existing PHP project.

## New files

payment/
- PaymentProvider.php
- PaymentService.php
- providers/ABAProvider.php
- status.php
- callback.php

## Modified files

- config/aba.php
- user/payment.php
- user/payment_status.php

## Flow

User -> Reservation -> Pay Now -> ABA KHQR -> Scan/Pay -> PayWay callback
-> server-side Check Transaction API -> amount/currency verification
-> payments.status = paid -> reservation.status = confirmed.

## Configuration

Edit:

config/aba.php

Set:
- sandbox = true for testing
- sandbox_merchant_id
- sandbox_api_key
- sandbox_secret_key
- base_url

For production, use the production merchant credentials and an HTTPS
domain that ABA PayWay has whitelisted.

Do not commit real API keys/secrets to GitHub.

## Database

The existing project must have a `payments` table containing at least:

reservation_id
user_id
amount
payment_method
transaction_id
qr_data
status
paid_at
created_at
updated_at

The existing project also needs `reservations.id`, `reservations.user_id`,
`reservations.room_id`, `reservations.total_amount`, and `reservations.status`.

## PHP requirements

- PHP 8+
- PDO MySQL
- cURL enabled
- HTTPS/public callback URL for PayWay
- QRCode.js is loaded from CDN on the payment status page

## Test

1. Configure Sandbox credentials.
2. Configure an HTTPS/public base_url.
3. Ask ABA PayWay to whitelist the domain/IP.
4. Login as a normal user.
5. Open My Reservations.
6. Click Pay Now.
7. Select ABA.
8. Scan the generated KHQR.
9. Complete the sandbox payment.
10. The page polls `payment/status.php`.
11. The server calls PayWay Check Transaction API.
12. Only a confirmed status with matching amount/currency changes the
    payment to `paid` and reservation to `confirmed`.

## Important

The project also contains older ACLEDA/WING/Bakong code. This integration
does not pretend those providers are live. The payment UI is intentionally
limited to ABA until their official merchant credentials/API integrations
are configured.

An existing unrelated syntax error was found in:
admin/reservations.php line 1900.
That file was not changed by this ABA integration.
