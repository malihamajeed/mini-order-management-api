# Mini Order Management API

A REST API where authenticated users manage a product catalog and place orders against it, built with Laravel 11 for the "Mini Order Management API" take-home assignment.

## Tech stack

- **Laravel 11**, **PHP 8.2**
- **MySQL 8.4** (via Eloquent, foreign keys, migrations)
- **Laravel Sanctum** for token-based API authentication
- **Database queue driver** for async order post-processing
- Standard library only otherwise — no extra framework beyond Laravel itself

## Setup instructions

1. **Requirements**: PHP 8.2+, Composer, MySQL 8+ reachable from PHP (any host/port is fine, just update `.env`).

2. **Install dependencies**

   ```bash
   composer install
   ```

3. **Configure environment**

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Then edit `.env` and point the `DB_*` variables at your MySQL server, e.g.:

   ```
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=order_management_api
   DB_USERNAME=root
   DB_PASSWORD=
   ```

   Create the database itself first (Laravel doesn't create it for you):

   ```sql
   CREATE DATABASE order_management_api CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

4. **Migrate and seed**

   ```bash
   php artisan migrate --seed
   ```

   This creates all tables and seeds two demo users and ~20 demo products (see below).

5. **Run it**

   ```bash
   php artisan serve
   ```

   API is now at `http://127.0.0.1:8000/api`.

6. **Process queued jobs** (needed for order status to flip from `processing` to `completed`, and for confirmation emails — see [Queue + email](#4-queue-for-order-processing--email-notification-implemented) below):

   ```bash
   php artisan queue:work
   ```

   Leave this running in a second terminal while you exercise the order endpoints. Without it, orders will just stay in `processing` status (which is a safe, correct state — nothing is broken, the async step just hasn't run).

> **Note for WAMP/XAMPP users on Windows**: WAMP's default `php`/`composer` on `PATH` are often a very old bundled PHP version. If `php -v` shows anything below 8.2, either switch WAMP's active PHP version (tray icon → PHP → Version) or run `composer`/`artisan` commands with an explicit path to a PHP 8.2+ binary, e.g. `C:\wamp64\bin\php\php8.2.29\php.exe artisan migrate --seed`. If your MySQL service won't start via WAMP's manager, you can launch it directly: `mysqld.exe --defaults-file="<path-to-my.ini>"`.

### Demo credentials

Seeded by `php artisan migrate --seed`:

| Email | Password | Purpose |
|---|---|---|
| `demo@example.com` | `password` | Primary demo account |
| `alice@example.com` | `password` | Second account, useful for proving order isolation between users |

## API endpoints

All routes are prefixed with `/api`. 🔒 = requires `Authorization: Bearer <token>` header (obtained from register/login).

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| POST | `/register` | throttled | Create a user, returns user + token |
| POST | `/login` | throttled | Authenticate, returns user + fresh token |
| POST | `/logout` | 🔒 | Revoke the current token |
| GET | `/user` | 🔒 | Return the authenticated user |
| GET | `/products` | public | List products (paginated, filterable — see below) |
| GET | `/products/{id}` | public | Show a single product |
| POST | `/products` | 🔒 | Create a product |
| PUT/PATCH | `/products/{id}` | 🔒 | Update a product |
| DELETE | `/products/{id}` | 🔒 | Soft-delete a product |
| POST | `/orders` | 🔒 | Place an order (see business logic below) |
| GET | `/orders` | 🔒 | List the authenticated user's own orders |
| GET | `/orders/{id}` | 🔒 | Show one of the authenticated user's own orders |

**Design choice**: product browsing (`index`/`show`) is intentionally public, like a storefront — only mutating the catalog or touching orders requires a token. Nothing in the spec calls for admin/customer roles, so any authenticated user can manage the catalog.

**`GET /products` query params**: `search` (matches name/description), `min_price`, `max_price`, `in_stock` (boolean), `sort_by` (`name`/`price`/`stock`/`created_at`), `sort_dir` (`asc`/`desc`), `per_page` (1-100).

**`POST /orders` body**: `{"items": [{"product_id": 1, "quantity": 2}, ...]}`

A full request/response reference is in [`openapi.yaml`](openapi.yaml), and a ready-to-import [`postman/Mini-Order-Management-API.postman_collection.json`](postman/Mini-Order-Management-API.postman_collection.json) (its Login/Register requests auto-save the returned token into a collection variable, so every other request in the collection just works after you run one of them).

## Business logic: placing an order

`App\Services\OrderService::createOrder()` is the heart of the app. For each `{product_id, quantity}` line:

1. Locks the product row (`lockForUpdate()`) inside a DB transaction, so two concurrent orders for the last unit of a product can't both succeed (no overselling).
2. Checks `stock >= quantity`; if not, throws `InsufficientStockException` → HTTP 422 with a message naming the product and the requested/available quantities. The whole transaction rolls back — nothing is partially applied.
3. Decrements stock and snapshots the product's **current price** onto the order item as `unit_price` (so a later price change never rewrites history for orders already placed).
4. Computes `subtotal`/`total_price` using `bcmath` (string-based decimal math) rather than floats, to avoid rounding drift on money.
5. Saves the `Order` (status `processing`) and its `OrderItem` rows, all inside the same transaction.
6. Only after that transaction commits, dispatches `ProcessOrderJob` onto the queue — see below.

A user can only ever list or view their **own** orders (`$request->user()->orders()`); requesting someone else's order id returns 404, not 403, so a non-owner can't even confirm the id exists.

## R&D task

The assignment asks to pick from: Redis caching, rate limiting, queued order processing, email notification, product search filters. All five were implemented:

### 1. Product search filters (implemented)
`GET /products` supports `search`, `min_price`, `max_price`, `in_stock`, `sort_by`, `sort_dir`, `per_page` — see [`IndexProductRequest`](app/Http/Requests/IndexProductRequest.php). `sort_by`/`sort_dir` are validated against a whitelist before being used in `orderBy()`, so a client can never smuggle an arbitrary column/SQL fragment through them.

### 2. API rate limiting (implemented)
Two named limiters registered in [`AppServiceProvider::boot()`](app/Providers/AppServiceProvider.php):
- `api`: 60 requests/minute, keyed by user id (or IP for guests) — applied to every `/api/*` route.
- `auth`: 5 requests/minute per IP — applied specifically to `/register` and `/login`, since those are the endpoints credential-stuffing/brute-force attempts actually target.

Exceeding either returns HTTP 429.

### 3. Redis caching (implemented, driver-agnostic)
`GET /products` and `GET /products/{id}` responses are cached for 60 seconds via [`App\Support\ProductCache`](app/Support/ProductCache.php). Rather than `Cache::tags()` (which only `redis`/`memcached` support — it throws on the `database`/`file` drivers), invalidation uses a version counter embedded in every cache key: any product write bumps the version, instantly orphaning every previously-cached key without needing to enumerate or pattern-delete them. This means the exact same code works whether `CACHE_STORE` is `database` (the local default, zero extra infra) or `redis` (as configured under Docker Compose — `predis/predis` is already a dependency). To actually run it against Redis locally, install/run a Redis server and set `CACHE_STORE=redis` in `.env`; no code changes needed.

### 4. Queue for order processing + email notification (implemented, combined)
These two R&D bullets are naturally the same mechanism: after an order's stock/pricing transaction commits, [`ProcessOrderJob`](app/Jobs/ProcessOrderJob.php) is dispatched onto the `database` queue. It flips the order's status to `completed` and emails the placing user an `OrderConfirmationMail` (which, with `MAIL_MAILER=log`, is written to `storage/logs/laravel.log` rather than requiring real SMTP — inspect that file after running `queue:work` to see the rendered email).

This split is deliberate: stock-checking and price calculation happen **synchronously** in the request (the client needs the real total/stock outcome immediately, and the response would otherwise lie about the order's state), while the notification — which has no bearing on whether the order succeeded — happens **asynchronously** so a slow mail server can never make the order API itself slow or unreliable.

## Tests

```bash
php artisan test
```

26 feature tests cover auth (register/login/logout + validation), products (public browsing, auth-gated mutations, every search/filter/sort combination, soft delete), and orders (correct stock/total math, the 422+rollback path for insufficient stock, that a user only ever sees their own orders, and that `ProcessOrderJob` actually completes the order and sends the email). Tests run against an in-memory SQLite database (configured in `phpunit.xml`), so they never touch your real MySQL data.

## Docker

`Dockerfile` + `docker-compose.yml` provide `app` (PHP 8.3 CLI serving the API), `queue` (same image running `php artisan queue:work`), `db` (MySQL 8.4), and `redis` (Redis 7) containers, wired together via `.env.docker` (which points `CACHE_STORE`/`REDIS_HOST`/`DB_HOST` at the compose network instead of localhost).

```bash
docker compose up --build
```

The app is then reachable at `http://localhost:8000`. Run migrations/seeders inside the `app` container once it's up: `docker compose exec app php artisan migrate --seed`.

> These files were written and reviewed carefully but **not** execution-tested — this environment doesn't have a Docker engine available. Please sanity-check on first run.

## Project structure notes

- `app/Http/Requests/*` — all input validation lives in FormRequests, never inline in controllers.
- `app/Http/Resources/*` — all output shaping lives in API Resources, so controllers never hand-roll response arrays.
- `app/Services/OrderService.php` — the one place order business logic lives; the controller is a thin adapter between HTTP and the service.
- `app/Support/ProductCache.php` — cache key/versioning logic, kept out of the controller so `ProductController` stays about HTTP, not caching strategy.
- `bootstrap/app.php` — all exception → JSON mapping lives here (Laravel 11 removed the old `Handler.php`), so every error path (validation, 404, 401, 403, 422, 500) returns a consistent `{"message": ...}` (plus `errors` for validation) shape instead of Laravel's default HTML error pages.
