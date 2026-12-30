# LUMO API v1

Laravel 13, Sanctum, Eloquent and SQLite. From lumo_api, run the local development server if it is stopped.

    php artisan serve --host=127.0.0.1 --port=8173

For a fresh checkout only, run composer install, copy .env.example to .env, run php artisan key:generate and create database/database.sqlite. Run php artisan migrate --seed. For an existing database back it up and run php artisan migrate. The migration converts legacy shopping_states JSON to relational favorites, cart_items and addresses. The remaining settings, phone and search history stay in shopping_states. Orders retain delivery and price snapshots. Product images are bundled with Flutter.

## HTTP contract

Prefix all paths with /api/v1/. Use JSON and Accept application/json. Registration and login return a one-day token. Send Authorization with Bearer followed by that token for private routes. Use synthetic details over local HTTP. Keep .env, SQLite files, logs and backups private.

### Public

- GET categories, categories/{category}/products, banners, products, products/{id}. Product lists accept q, category, min, max, color, size, rating, sort (popular, newest, price_asc, price_desc), page and per_page (1–100). Without pagination the result is a list. With pagination the object has data, total, page and pages.
- GET products/{id}/reviews. Include the token to identify your review.
- POST register (name, email, password), login (email, password).
- POST forgot-password (email), verify-otp (email, code), reset-password (email, token, password, password_confirmation). A code expires after ten minutes and allows five attempts. Verification returns a single-use reset token valid for five minutes. Reset revokes sessions.
- In local development MAIL_MAILER=log writes mail to storage/logs/laravel.log. Search the latest message for “Your LUMO reset code”. Configure a mail transport before sending to real inboxes. Never expose logs to clients.

### Signed in

- GET shop loads the account snapshot, revision, order history and stable cart and address IDs. PUT shop still accepts the original full-state payload. Flutter uses the individual writes below. Pass revision on each write to profile, cart, coupon, address or favorite. Use the returned revision for the next write. A 409 on stale data requires reloading the account.
- GET and PUT profile (name, email, phone, settings, history). POST profile/avatar (avatar as raw base64 JPEG, PNG or WebP up to 1,400,000 encoded characters and 2048 pixels per side, or null to remove).
- GET favorites, POST favorites (product_id), DELETE favorites/{product_id}.
- GET cart, POST cart/items (product_id, size, quantity), PATCH cart/items/{id} (quantity), DELETE cart/items/{id}, DELETE cart. GET cart includes prices in whole USD.
- GET addresses, POST addresses (address, optional default), PUT addresses/{id} (address), DELETE addresses/{id}, PATCH addresses/{id}/default. The address uses four lines for label, contact, street and city. First position is the default.
- POST coupons/validate and POST cart/coupon accept code LUMO8. DELETE cart/coupon removes it. Demo shipping is $6 and the coupon subtracts $8.
- POST products/{product}/reviews and PUT reviews/{id} accept body and stars from 1 to 5. DELETE reviews/{id}. One review per account per product.
- GET orders, orders/{id}, orders/{id}/tracking. POST orders (revision, request_id, expected_total) verifies stock and totals in a transaction. Reuse request_id to retry the same checkout. POST orders/{id}/cancel restores stock for processing orders.
- GET notifications, PATCH notifications/{id}/read, PATCH notifications/read, DELETE notifications/{id}. Order creation and cancellation trigger in-app notifications when order updates are enabled.
- POST payments (order_id) records the transaction simulation. POST payments/{id}/verify reads that record. No card data is collected or money transferred. The paid flag remains false. Cash is due on delivery.
- POST logout. PUT password (current, password). DELETE account (password) requires no active orders.

## Checks

Run php artisan route:list --path=api and php artisan test. The tests use a separate in-memory database. From lumo_app run dart tool/check_laravel.dart against the running local service. It creates a temporary user, exercises the shopping flow, cancels the test order and deletes the account.
