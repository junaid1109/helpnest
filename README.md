<div align="center">

# HelpNest

**Multi-tenant helpdesk and customer support SaaS.**
Shared inbox, SLAs, canned replies and reporting for support teams.

![CI](https://github.com/junaid1109/helpnest/actions/workflows/ci.yml/badge.svg)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777bb4)
![Laravel](https://img.shields.io/badge/Laravel-13-ff2d20)
![Vue](https://img.shields.io/badge/Vue-3-42b883)
![License](https://img.shields.io/badge/license-MIT-blue)

</div>

---

## Overview

HelpNest lets a company create a **workspace**, invite its support **agents**, and handle customer
**tickets** with priorities, SLAs, internal notes, tags and canned replies. Every workspace is fully
isolated, with role based access for owners, admins and agents.

> Screenshots coming soon.

## Features

| Area | Status |
| --- | --- |
| Token authentication (register, login, logout, profile) | ✅ |
| Multi-tenant workspaces with roles (owner, admin, agent) | ✅ |
| Team management (invite by email, change role, remove member) | ✅ |
| Vue 3 app shell with workspace switcher | ✅ |
| Tickets, conversations, internal notes, attachments and full text search | ✅ |
| Tags, canned replies, bulk actions, collision detection | ✅ |
| Keyboard shortcuts in the inbox (press `?` in the app) | ✅ |
| SLA policies and breach alerts | 🚧 |
| Customer portal and inbound email | 🚧 |
| Reporting dashboard | 🚧 |
| Plans, usage limits and billing | 🚧 |

See [ROADMAP.md](ROADMAP.md) for the full plan.

## Tech stack

**API** (`backend/`)
- Laravel 13, PHP 8.3+
- Laravel Sanctum token auth
- Service classes, Form Requests, Policies and API Resources
- PHPUnit feature and unit tests, Laravel Pint

**Web app** (`frontend/`)
- Vue 3 with `<script setup>` and TypeScript
- Vite, Pinia, Vue Router
- Tailwind CSS v4
- Vitest and Vue Test Utils, ESLint, oxlint, Prettier

## Architecture

```
helpnest/
├── backend/                  Laravel REST API (/api/v1)
│   ├── app/Enums             Domain enums (WorkspaceRole, ...)
│   ├── app/Http/Controllers  Thin controllers, versioned under Api/V1
│   ├── app/Http/Requests     Validation and authorization
│   ├── app/Http/Resources    JSON response shapes
│   ├── app/Policies          Tenant aware authorization
│   ├── app/Services          Business logic
│   └── tests/                Feature and unit tests
├── frontend/                 Vue 3 SPA
│   ├── src/lib               HTTP client and helpers
│   ├── src/services          Typed API calls
│   ├── src/stores            Pinia stores
│   ├── src/layouts           Auth and app layouts
│   └── src/views             Pages
└── .github/workflows         CI for both apps
```

Tenancy works by workspace slug in the URL (`/api/v1/workspaces/{slug}/...`). Policies return
`404` to non-members so other tenants' data is never revealed.

## Getting started

Requirements: PHP 8.3+, Composer, Node 22+.

```bash
git clone https://github.com/junaid1109/helpnest.git
cd helpnest

# API
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # includes demo data
php artisan serve            # http://localhost:8000
php artisan schedule:work    # SLA breach check every minute, auto-close every hour
php artisan queue:work      # sends queued emails (invitations, ticket notifications)

# Web app (new terminal)
cd frontend
cp .env.example .env
npm install
npm run dev                  # http://localhost:5173
```

### Demo accounts

`php artisan db:seed` creates two demo workspaces (Acme Support and Globex Help Center) with a
small team. Sign in as `demo@helpnest.test` with the password `password`. The demo seeder never
runs in production.

## API

All endpoints are prefixed with `/api/v1` and return JSON. Authenticated routes need
`Authorization: Bearer <token>`.

| Method | Endpoint | Description |
| --- | --- | --- |
| POST | `/auth/register` | Create an account and first workspace |
| POST | `/auth/login` | Get an API token |
| GET | `/auth/me` | Current user and their workspaces |
| POST | `/auth/logout` | Revoke the current token |
| PATCH | `/profile` | Update name and email; a new email needs your current password |
| GET | `/portal/{slug}` | Public: the workspace name and whether its portal takes requests |
| POST | `/portal/{slug}/tickets` | Public: a customer opens a ticket with name, email, subject and message (5 a minute per address) |
| POST | `/inbound/email` | Webhook for your mail provider: turns an email into a ticket or a reply. Signed with `X-HelpNest-Signature` (HMAC-SHA256 of the body with `HELPNEST_INBOUND_SECRET`) |
| GET | `/notifications` | Your notifications, newest first, with the unread count; `unread=1` for unread only |
| GET | `/notifications/unread-count` | How many notifications you have not read |
| POST | `/notifications/{id}/read` | Mark one notification as read |
| POST | `/notifications/read-all` | Mark every notification as read |
| PUT | `/profile/password` | Change password and sign out other devices |
| GET | `/profile/notifications` | Which notifications also reach you by email |
| PUT | `/profile/notifications` | Turn email on or off for one or more kinds of notification |
| GET | `/workspaces` | Workspaces you belong to |
| POST | `/workspaces` | Create a workspace |
| GET | `/workspaces/{slug}` | Workspace details |
| PATCH | `/workspaces/{slug}` | Update name, time zone, settings (owner, admin) |
| DELETE | `/workspaces/{slug}` | Delete workspace (owner) |
| POST | `/workspaces/{slug}/transfer-ownership` | Hand ownership to a member; needs your password (owner) |
| GET | `/workspaces/{slug}/customers` | Customers, most recently in touch first, with ticket counts; `q` searches name, email or company |
| GET | `/workspaces/{slug}/customers/{id}` | One customer with total and open ticket counts |
| PATCH | `/workspaces/{slug}/customers/{id}` | Correct a customer's name, email, phone, company or time zone |
| GET | `/workspaces/{slug}/canned-replies` | Saved replies, most used first; `q` searches title or `/shortcut` |
| GET | `/workspaces/{slug}/canned-replies/placeholders` | Placeholders a reply can use, such as `{{customer.first_name}}` |
| POST | `/workspaces/{slug}/canned-replies` | Save a reply (`title`, `body`, optional `shortcut`); unknown placeholders are refused |
| PATCH | `/workspaces/{slug}/canned-replies/{id}` | Edit a reply (its author, owner or admin) |
| DELETE | `/workspaces/{slug}/canned-replies/{id}` | Delete a reply (its author, owner or admin) |
| POST | `/workspaces/{slug}/canned-replies/{id}/render` | Fill the placeholders for a `ticket` number and return the text |
| GET | `/workspaces/{slug}/auto-assignment` | Whether new tickets are handed out round robin, and who is available |
| PUT | `/workspaces/{slug}/auto-assignment` | Turn round robin assignment on or off (owners and admins) |
| PUT | `/workspaces/{slug}/availability` | Step yourself in or out of auto-assignment, for example while on leave |
| GET | `/workspaces/{slug}/business-hours` | Working hours and time zone the SLA clocks run in, or round the clock |
| PUT | `/workspaces/{slug}/business-hours` | Set a start and end time for each day, or a day off (owners and admins) |
| DELETE | `/workspaces/{slug}/business-hours` | Go back to working round the clock (owners and admins) |
| GET | `/workspaces/{slug}/sla-policies` | First response and resolution targets for each priority, with defaults filled in |
| PUT | `/workspaces/{slug}/sla-policies` | Set targets for one or more priorities (owners and admins) |
| DELETE | `/workspaces/{slug}/sla-policies` | Go back to the default targets (owners and admins) |
| GET | `/workspaces/{slug}/tags` | Tags with how many tickets use each |
| POST | `/workspaces/{slug}/tags` | Create a tag (`name`, `color`) |
| PATCH | `/workspaces/{slug}/tags/{id}` | Rename or recolour a tag (owner, admin) |
| DELETE | `/workspaces/{slug}/tags/{id}` | Delete a tag from every ticket (owner, admin) |
| GET | `/workspaces/{slug}/tickets` | Tickets, paginated; filter by `status` (or `active`), `priority`, `assignee` (id, `me`, `none`), `customer`, `tag`, `q` (words in the subject, messages, notes or customer, or `#number`); `sort` by urgency, newest, oldest or updated |
| POST | `/workspaces/{slug}/tickets` | Open a ticket for `customer_id` or a `customer` email (found or created) |
| POST | `/workspaces/{slug}/tickets/bulk` | Run `assign`, `status` or `close` on up to 100 ticket `numbers`; returns updated and skipped (with reasons) |
| GET | `/workspaces/{slug}/tickets/{number}` | One ticket, by its number in the workspace |
| PATCH | `/workspaces/{slug}/tickets/{number}` | Edit subject, priority, channel or customer |
| DELETE | `/workspaces/{slug}/tickets/{number}` | Soft delete a ticket (owner, admin) |
| PUT | `/workspaces/{slug}/tickets/{number}/assignee` | Assign to a member (`assignee_id`, `"me"`, or `null` to unassign) |
| PUT | `/workspaces/{slug}/tickets/{number}/status` | Move to open, pending, on_hold, solved or closed; only allowed steps (see `next_statuses`) |
| PUT | `/workspaces/{slug}/tickets/{number}/tags` | Set the ticket's `tags` by name; new names become tags |
| GET | `/workspaces/{slug}/tickets/{number}/activity` | History of the ticket: who changed what and when, with a readable summary |
| POST | `/workspaces/{slug}/tickets/{number}/presence` | Heartbeat while a ticket is open (`composing` true or false); returns the other people viewing it |
| DELETE | `/workspaces/{slug}/tickets/{number}/presence` | Say you have left the ticket |
| GET | `/workspaces/{slug}/tickets/{number}/messages` | The conversation, oldest first; `type=reply` leaves out internal notes |
| POST | `/workspaces/{slug}/tickets/{number}/messages` | Add a public `reply` or an internal `note`, with up to 5 `attachments[]` (10 MB each) |
| GET | `/workspaces/{slug}/tickets/{number}/attachments/{id}` | Download an attachment (members only) |
| GET | `/workspaces/{slug}/members` | List team members |
| PATCH | `/workspaces/{slug}/members/{id}` | Change a member's role (owner, admin) |
| DELETE | `/workspaces/{slug}/members/{id}` | Remove a member (owner, admin) |
| GET | `/workspaces/{slug}/invitations` | Pending invitations (owner, admin) |
| POST | `/workspaces/{slug}/invitations` | Invite by email with a role; re-inviting sends a fresh link |
| DELETE | `/workspaces/{slug}/invitations/{id}` | Revoke an invitation |
| GET | `/invitations/{token}` | Preview an invitation (public) |
| POST | `/invitations/{token}/accept` | Accept as the signed-in user with the invited email |
| POST | `/invitations/{token}/register` | Create an account for the invited email and join |

### Errors

Every error uses the same shape, with a stable `code` clients can rely on:

```json
{ "message": "The email field is required.", "code": "validation_failed", "errors": { "email": ["..."] } }
```

Codes include `unauthenticated` (401), `forbidden` (403), `not_found` (404),
`validation_failed` (422, with `errors`), `too_many_requests` (429, with `retry_after`) and
`server_error` (500, details hidden outside debug mode).

## Testing

```bash
cd backend && php artisan test && vendor/bin/pint --test
cd frontend && npx vitest run && npm run type-check
```

## License

MIT. See [LICENSE](LICENSE).
