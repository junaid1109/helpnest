# HelpNest Roadmap

Small, shippable steps. Each item is one focused change with tests. Items are worked top to bottom;
tick the box in the same commit that ships the item.

## Milestone 1: Foundation

- [x] 1. Laravel API scaffold with Sanctum token auth
- [x] 2. Multi-tenant workspaces with owner, admin and agent roles
- [x] 3. Workspace and member management API with policies
- [x] 4. Vue 3 SPA scaffold (Vite, TypeScript, Pinia, Router, Tailwind)
- [x] 5. Sign in, sign up and workspace app shell (dashboard, team, settings)
- [x] 6. GitHub Actions CI for API and web app
- [x] 7. Database seeder with a demo workspace, agents and sample data (`php artisan db:seed`)
- [x] 8. Consistent JSON error format for API exceptions (404, 403, 422, 429) with tests
- [x] 9. `EnsureWorkspaceMember` middleware that resolves the current workspace once per request
- [x] 10. Workspace invitations: invite by email with role, signed token, expiry
- [x] 11. Accept invitation endpoint (existing user and new user flows)
- [x] 12. Invitation management UI on the Team page (invite, resend, revoke)
- [x] 13. Transfer workspace ownership endpoint and UI
- [x] 14. Profile page: update name, email and password

## Milestone 2: Tickets

- [x] 15. Ticket model, migration and factory (subject, status, priority, channel, per-workspace number)
- [x] 16. Customer (contact) model scoped to workspace with unique email per workspace
- [x] 17. Create and list tickets API with pagination and filters (status, priority, assignee)
- [x] 18. Show, update and soft delete ticket API with policy checks
- [x] 19. Ticket messages: public replies and internal notes
- [x] 20. Assign ticket to an agent, with validation that the agent belongs to the workspace
- [x] 21. Ticket status transitions (open, pending, on hold, solved, closed) as a state machine
- [x] 22. Ticket activity log (who changed what and when)
- [x] 23. Tickets inbox page with filters and saved views (My open, Unassigned, All)
- [x] 24. Ticket detail page with conversation thread and reply composer
- [ ] 25. Internal note composer with visual distinction from public replies
- [ ] 26. Bulk actions on tickets (assign, change status, close)
- [ ] 27. Full text search across ticket subjects and messages
- [ ] 28. File attachments on messages (local disk, size and type validation)

## Milestone 3: Productivity

- [ ] 29. Tags: CRUD API and tagging tickets
- [ ] 30. Tag management UI and tag filter in inbox
- [ ] 31. Canned replies (macros) CRUD API with placeholders like `{{customer.name}}`
- [ ] 32. Insert canned reply in the reply composer
- [ ] 33. Ticket priorities with colour badges and sorting
- [ ] 34. Agent collision detection: show who is viewing a ticket
- [ ] 35. Keyboard shortcuts for the inbox (j/k navigation, r to reply)
- [ ] 36. Customer profile page with ticket history

## Milestone 4: SLA and automation

- [ ] 37. SLA policies per priority (first response and resolution targets)
- [ ] 38. Calculate SLA due dates on ticket create and status change
- [ ] 39. Scheduled command to flag tickets breaching SLA
- [ ] 40. SLA badges and countdown in inbox and ticket page
- [ ] 41. Business hours per workspace used in SLA calculation
- [ ] 42. Auto-assignment rule: round robin among available agents
- [ ] 43. Auto-close solved tickets after N days (configurable)

## Milestone 5: Notifications and channels

- [ ] 44. Database notifications for assignment and new customer replies
- [ ] 45. Notification bell with unread count in the app shell
- [ ] 46. Email notifications (queued mailables) with per-user preferences
- [ ] 47. Inbound email webhook that creates tickets and replies
- [ ] 48. Public customer portal: submit a ticket form per workspace
- [ ] 49. Customer portal: view ticket status by secure link

## Milestone 6: Reporting

- [ ] 50. Dashboard stats endpoint (open, pending, breaching SLA, solved this week)
- [ ] 51. Wire real stats into the dashboard cards
- [ ] 52. Tickets over time chart (created vs solved, last 30 days)
- [ ] 53. Agent performance report (replies, first response time, solved)
- [ ] 54. CSV export of tickets with current filters

## Milestone 7: SaaS and billing

- [ ] 55. Plans config (Free, Pro, Business) with limits on agents and tickets
- [ ] 56. Enforce plan limits in services with clear 402/422 errors
- [ ] 57. Billing page showing plan, usage and upgrade options
- [ ] 58. Subscription model and billing-provider-ready webhook endpoint (signature verified)
- [ ] 59. Usage tracking per workspace per month

## Milestone 8: Platform and quality

- [ ] 60. Personal API tokens UI for integrations
- [ ] 61. Outgoing webhooks for ticket events with retries
- [ ] 62. OpenAPI spec for the public API
- [ ] 63. Dark mode for the web app
- [ ] 64. Docker Compose setup (PHP, MySQL, Redis, Node)
- [ ] 65. Playwright end-to-end test for sign up to first ticket
