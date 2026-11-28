# Flowdesk — Multi-tenant Customer Support Workspace

Flowdesk is a Laravel 12 portfolio project for technology teams and small SaaS businesses. It provides an organization-scoped support ticket workflow with a responsive dashboard, ticket search and filters, status and priority tracking, conversation history, and a versioned REST API.

## Why this project

Recent Taiwan Laravel/PHP job listings commonly mention Laravel, MySQL, REST APIs, testing, Docker, and CI/CD. Flowdesk is designed to demonstrate those day-to-day backend skills in a product-shaped example rather than as disconnected CRUD screens.

## Features

- Create an isolated workspace during registration; login and logout with session regeneration.
- Dashboard metrics and recent tickets.
- Create, search, filter, view, edit, and respond to tickets.
- Tenant isolation: every ticket query is scoped to the signed-in user's organization; database constraints also enforce organization-local ticket numbers.
- Validated, versioned JSON API under `/api/v1`; protected with Laravel Sanctum personal access tokens.
- PHPUnit is included so workflow and tenant-isolation tests can be extended as the product grows.
- Demo seed data and responsive Chinese UI.

## Stack

Laravel 12 · PHP 8.2+ · SQLite for quick local setup (MySQL-compatible schema) · Blade · Laravel Sanctum · PHPUnit

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Open `http://127.0.0.1:8000`.

Demo login: `demo@flowdesk.test` / `password`

Run the Laravel test suite with `php artisan test`.

## API

Create a personal access token for a signed-in user with `php artisan tinker`:

```php
App\Models\User::where('email', 'demo@flowdesk.test')->first()->createToken('portfolio-demo')->plainTextToken;
```

Send it as `Authorization: Bearer <token>`.

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/v1/me` | Current account and workspace |
| GET | `/api/v1/tickets?status=open` | Paginated, workspace-scoped tickets |
| POST | `/api/v1/tickets` | Create ticket (`subject`, `description`; `priority`, `category` optional) |
| GET | `/api/v1/tickets/{id}` | Ticket and conversation |

## Architecture notes

The organization is the tenant boundary. A signed-in user's `organization_id` is the sole source of tenant context; request payloads cannot choose the tenant. Web and API reads first scope tickets by that value, then resolve the requested ticket. This avoids relying on a guessed ID being secret and prevents cross-workspace reads. Registration creates the organization and its first user in one database transaction. Ticket creation validates input before persisting it and generates a workspace-local public ticket number.

For a production deployment, use a managed MySQL/PostgreSQL database, object storage for attachments, email notifications, rate limiting, audit events, and organization membership/invitation management. The current portfolio MVP deliberately keeps the workflow easy to run locally.

## Interview walkthrough

See [`docs/INTERVIEW_GUIDE.md`](docs/INTERVIEW_GUIDE.md) for the data model, request lifecycle, tenant-isolation tradeoffs, API, testing strategy, and sample interview answers.
