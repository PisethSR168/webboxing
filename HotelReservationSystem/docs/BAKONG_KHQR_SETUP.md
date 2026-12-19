# Bakong KHQR setup

## 1. Update the database

Open phpMyAdmin, select the hotel database, then import:

`docs/bakong_payment_migration.sql`

The migration checks columns before adding them, so it avoids duplicate-column errors.

## 2. Configure the merchant

Do not paste the token in `config/bakong.php`. Copy
`config/bakong.local.example.php` to `config/bakong.local.php`, then paste the
token there:

```php
'merchant_name' => 'CHHOY SOYA',
'account_id' => 'soya_chhoy@bkrt',
'token' => 'PASTE_YOUR_REAL_TOKEN_HERE',
'api_base_url' => 'https://api-bakong.nbc.gov.kh/v1',
```

Use the sandbox URL while testing:

`https://sit-api-bakong.nbc.gov.kh/v1`

The project is configured with `soya_chhoy@bkrt`. Request an API token from the Bakong Open API portal. Keep the token secret and never commit it to a public Git repository.

Alternatively, for XAMPP Apache, add this line to the applicable virtual host
or Apache environment configuration, then restart Apache:

```apache
SetEnv BAKONG_API_TOKEN "PASTE_YOUR_REAL_TOKEN_HERE"
```

`config/bakong.local.php` is already excluded by `.gitignore`. Do not upload or
commit that file to GitHub. After saving it, restart Apache and open a new
payment page; the existing payment verifier will then call Bakong every five
seconds.

## 3. Payment flow

1. Booking redirects to `payment/create.php?reservation_id=ID`.
2. The server reads the amount from the reservation (never from the browser).
3. `BakongProvider` creates a dynamic KHQR payload and MD5.
4. `user/payment.php` renders the QR and checks `payment/verify.php` every five seconds.
5. Verification calls Bakong `check_transaction_by_md5`.
6. A verified payment changes `payments.status` to `paid`, `reservations.payment_status` to `paid`, and a pending reservation to `confirmed`.

## Requirements

- PHP 8.2+
- PHP cURL extension enabled
- HTTPS and internet access for live verification
- Valid Bakong merchant Account ID and API token
