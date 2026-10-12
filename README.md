# Therapy Booking API (Laravel)

A small Laravel API for booking online therapy sessions: therapists publish time slots, clients book them, a payment provider confirms the booking through a signed webhook, and unpaid bookings expire on their own.

I built it while learning Laravel. The problems it solves are the ones I already handle in production in **Dirs** (dirsapp.com), the healthtech platform I co-founded and built on Node.js: bookings that must never be double-sold, payments that must never be applied twice, and sensitive user data.

![CI](https://github.com/OsamaAlRantisi9/therapy-booking-api/actions/workflows/ci.yml/badge.svg)

## Endpoints

| Method | Route | What it does |
|---|---|---|
| `GET` | `/api/therapists` | List therapists with their session rate |
| `GET` | `/api/therapists/{id}/slots` | Free future slots, soonest first |
| `POST` | `/api/sessions` | Book a slot → `201` (awaiting payment), `409` if someone else just took it, `422` if it already started |
| `GET` | `/api/sessions/{id}` | One session |
| `POST` | `/api/sessions/{id}/cancel` | Cancel more than 24 h ahead and free the slot (flags a refund if it was paid) |
| `POST` | `/api/webhooks/payments` | Payment provider webhook (`payment.succeeded`, `payment.failed`) |

## The interesting parts

**No double booking.** Booking claims the slot with one conditional `UPDATE … WHERE is_booked = 0 AND starts_at > now` inside a transaction ([`BookingService`](app/Services/BookingService.php)). Two requests can both *read* a slot as free, but only one `UPDATE` can match; the other gets `409`. As a last line of defence the database itself refuses a second active session for a slot: MySQL has no partial indexes, so a **generated column** holds `slot_id` only while a session is active and carries a unique index ([migration](database/migrations/2026_10_12_000100_create_therapy_tables.php)).

**Payments applied exactly once.** Providers retry webhooks. Each event id is stored with a unique index *before* anything else happens, inside the same transaction, so a duplicate delivery is acknowledged and ignored ([`PaymentWebhookService`](app/Services/PaymentWebhookService.php)). The webhook is verified with an HMAC-SHA256 of the raw body (constant-time compare), and the paid amount and currency must match the price fixed at booking time.

**Money in minor units.** Prices are integers in fils/cents with an explicit currency, and the price is copied onto the session when it is booked, so a later rate change never alters an existing booking.

**Abandoned checkouts free their slots.** `php artisan sessions:expire-unpaid` (scheduled every minute) cancels sessions still unpaid after 15 minutes, re-checking each one under a row lock in case the payment arrived meanwhile.

## Run it

Requires PHP 8.3+ and Composer. It uses SQLite by default; set `DB_CONNECTION=mysql` in `.env` for MySQL.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

## Tests

```bash
php artisan test
```

15 feature tests cover booking, the database-level double-booking guard, cancellation rules, expiry of unpaid bookings, and the webhook (bad signature, success, duplicate delivery, wrong amount, failed payment). CI runs them on SQLite and on **MySQL 8**.

## Not done yet

- Authentication (Sanctum) and authorization, so a client can only see and cancel their own sessions.
- Real-time updates (Laravel Reverb) so a therapist's calendar refreshes when a slot is booked.
- Issuing the refund itself; cancelling a paid session only flags `refund_due`.
