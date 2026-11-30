# Architecture Decisions

This file contains the main technical decisions I made while building the Flash-Drop API and why I chose them.

## 1. UUIDs instead of auto-increment IDs

I used UUIDs as primary keys for users, drops, and reservations because the assignment requires them. They also avoid exposing predictable IDs in API URLs.

## 2. Laravel Sanctum for authentication

I went with Sanctum because it is built into the Laravel ecosystem and works well for API token authentication. Each token has two abilities: `drops:read` and `drops:reserve`, so users can only perform actions their token allows.

## 3. Keeping controllers thin

I separated the code into controllers, services, repositories, Form Requests, and API Resources.

Controllers handle HTTP requests, services contain the main logic, repositories handle database queries, and resources format API responses. This keeps things easier to follow and maintain.

## 4. MySQL and Redis have different responsibilities

MySQL is the main source of truth for drops, reservations, and stock.

Redis is used for catalogue caching, live stock values, drop metadata, and locks. I chose this approach because the catalogue needs quick responses, while actual inventory changes still need database transactions.

## 5. Handling concurrent reservations

Checking stock and updating it without protection could allow two users to reserve the same remaining items.

To avoid that, I use Redis locks to coordinate operations on a drop and MySQL transactions with row locking when updating stock. This keeps concurrent reservations from overselling inventory.

## 6. Why I added idempotency

A client might retry a reservation request because of a timeout or a lost response. Without protection, that retry could create another reservation.

I require an `Idempotency-Key` for reservation requests. The key, request fingerprint, and response are stored in MySQL, while Redis locks prevent simultaneous requests using the same key from being processed twice.

If the same key is sent with different request data, the API returns a conflict.

## 7. Reservation expiry

A reservation stays pending for five minutes. If it is not confirmed in time, a queued job marks it as expired and returns its quantity to available stock.

The job uses locking and a database transaction so running it more than once does not restore the same stock twice.

## 8. Stock reconciliation

I added an Artisan command:

`php artisan drops:reconcile`

It compares the current stock with the stock calculated from confirmed and active reservations.

There is also a `--dry-run` option to preview differences without changing anything, and a `--force` option to skip waiting for the reconciliation lock.

I included this because inventory systems need a way to identify and correct inconsistencies.

## 9. Drop window validation

The reservation middleware checks whether a drop is currently open using metadata stored in Redis.

I kept this check out of the database because the assignment requires the middleware to work without SQL queries. If Redis metadata is missing or Redis is unavailable, the request fails rather than allowing an unverified reservation.

## 10. PHP 8.5 features

I used the PHP 8.5 pipe operator to trim the idempotency key and the `#[\NoDiscard]` attribute on the catalogue method.

These are included as part of the PHP 8.5 requirements without adding unnecessary complexity to the application.

## 11. API documentation

I used Dedoc Scramble to generate the API documentation from the Laravel routes and request definitions. This avoids maintaining a separate API specification manually.
