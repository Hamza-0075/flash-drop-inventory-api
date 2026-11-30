# Flash-Drop Inventory API

## About the project

Flash-Drop is a Laravel API for managing limited-stock product drops. Users can view available drops, reserve items, and confirm their reservations.

The main focus of this project is handling concurrent reservations safely, preventing overselling, and keeping stock information up to date using Redis.

## Requirements

Make sure the following are installed:

- PHP 8.5
- Composer
- MySQL 8 or newer
- Redis (or Memurai on Windows)
- Git

## Installation

Clone the repository:

```bash
git clone https://github.com/Hamza-0075/flash-drop-inventory-api.git
cd flash-drop
```

Install dependencies:

```bash
composer install
```

Create the environment file:

```bash
copy .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

## Database configuration

Create a MySQL database named `flash_drop`.

Update the database settings in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=flash_drop
DB_USERNAME=root
DB_PASSWORD=
```

Adjust the username and password if your local MySQL configuration is different.

## Redis configuration

Make sure Redis or Memurai is running.

Update the following settings in `.env`:

```env
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1

CACHE_STORE=redis
QUEUE_CONNECTION=redis
```

## Run migrations and seed data

```bash
php artisan migrate --seed
```

The seeder creates a test user and sample drops, including active, upcoming, and expired drops.

**Test account:**

- Email: `test@example.com`
- Password: `password`

The seeder uses `firstOrCreate`, so running it again does not reset existing drop stock.

## Start the application

Start the Laravel development server:

```bash
php artisan serve
```

Run the queue worker in another terminal:

```bash
php artisan queue:work redis
```

The queue worker processes reservation expiry jobs.

## API documentation

Once the application is running, open:

- API documentation: `/docs/api`
- OpenAPI JSON: `/docs/api.json`

## API endpoints

All API endpoints use the `/api/v1` prefix.

| Method | Endpoint | Description |
|---|---|---|
| POST | `/auth/token` | Generate an API token |
| GET | `/drops` | Get active and upcoming drops |
| POST | `/drops/{drop}/reserve` | Reserve drop stock |
| POST | `/reservations/{reservation}/confirm` | Confirm a reservation |

Protected endpoints require a Bearer token.

The token is issued with `drops:read` and `drops:reserve` abilities.

Reservation requests also require an `Idempotency-Key` header.

## Stock reconciliation

To check whether drop stock is consistent:

```bash
php artisan drops:reconcile --dry-run
```

To apply the required corrections:

```bash
php artisan drops:reconcile
```

To run without waiting for the reconciliation lock:

```bash
php artisan drops:reconcile --force
```

## Running tests

Run the test suite:

```bash
php artisan test
```

The test environment uses a separate MySQL database and Redis databases configured in `.env.testing`.

Make sure the test database exists and Redis is running before executing the tests.

## Notes

- MySQL is the source of truth for inventory and reservations.
- Redis handles caching, live stock projections, and distributed locks.
- Reservations expire after five minutes if they are not confirmed.
- A reservation can contain a maximum of two items.
- The API uses UUIDs for users, drops, and reservations.
