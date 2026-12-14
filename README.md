# GarudaBase Sample — Internal SaaS Ticketing / Helpdesk

Enterprise B2B Internal SaaS Helpdesk reference application built on **GarudaBase**:
- **Backend (`backend/`)**: PHP 8.4 + Symfony 8.2, PostgreSQL 16, Redis 7
- **Frontend (`frontend/`)**: Astro SSR + Vue 3 + Tailwind CSS (Merah-Gold-Putih theme + Zero-Trust BFF `HttpOnly` cookies)

## Key Features

- **GarudaBase Core Security**: Argon2id passwords, RS256 JWT + Redis refresh token rotation with reuse detection, TOTP MFA, RBAC + Voters, Structured JSON Audit Logs with PII masking, RFC 9457 `application/problem+json`, Rate Limiting, **Idempotency-Key** middleware, and **Personal Access Tokens (`X-Api-Key: gb_pat_...`)**.
- **Helpdesk Domain**:
  - Ticket lifecycle (`open` → `in_progress` → `resolved` → `closed`) with unique `HD-YYYY-XXXXXX` ticket numbers
  - Automatic SLA due timestamp by priority (`critical` 2h, `high` 8h, `medium` 24h, `low` 72h)
  - Object-level `TicketVoter` isolating requesters from other users' tickets while granting support agents (`ROLE_AGENT`, `ROLE_ADMIN`, `ROLE_SUPER_ADMIN`) queue-wide triage (`tickets:read_all`, `tickets:assign`, `tickets:resolve`, `tickets:internal_note`)
  - Public replies vs **Internal Agent Notes** (`is_internal: true`) hidden from requesters
  - BFF-proxied `/app/tickets` and `/app/tickets/[id]` workspace

## Quick Start

```bash
# 1. Start PostgreSQL & Redis
docker compose up -d database redis

# 2. Backend migrations & RBAC seed
cd backend
composer install
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:seed-rbac
php bin/console app:create-admin admin@example.com --password 'ChangeMe123!'
symfony server:start --port=8000

# 3. Frontend Astro SSR
cd ../frontend
npm install
npm run dev
```
