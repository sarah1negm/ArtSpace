# Person 1 — Backend, Authentication, and Integration Report

## Completed scope

| Responsibility | Status | Implementation |
|---|---|---|
| Laravel and MySQL setup | Implemented | Laravel API, MySQL default, Docker Compose database, environment template, and database migrations. |
| User table and migrations | Implemented | User profiles, usernames, roles, reset tokens, and database-backed sessions. |
| Signup, login, and logout | Implemented | Laravel session APIs; public signup always assigns the student role. |
| Profile CRUD | Implemented | Authenticated profile read/update/delete. Deletion confirms the password, protects the last administrator and accounts with financial sales, then invalidates the session. |
| Server-side authentication and role authorization | Implemented | Laravel session auth protects student endpoints; `RequireRole` protects accounting APIs for accountant/admin roles. Roles are assigned on the server and cannot be chosen during signup. |
| Secure cookies and storage | Implemented and tested | Database sessions with session payload encryption enabled, HttpOnly session cookie, readable CSRF cookie/header, SameSite=Lax, and Secure cookies in production. Automated tests assert cookie attributes, encrypted database session payloads, and Angular's CSRF request header. A live production HTTPS deployment was not available for browser-level verification. |
| Angular authentication integration | Implemented | Login, signup, profile changes/deletion, session restore, and logout use Laravel. |
| Accountant/admin integration | Implemented | Payroll, allowances/deductions, department ledger, monthly bases, seller payout reads and payout processing use authenticated Laravel APIs and MySQL-backed tables. Accounting records clear from Angular memory when identity/role changes. |
| Combine work and resolve integration gaps | Implemented | Marketplace checkout sales feed the same `artwork_sales` records used by student earnings and Accounting payouts. Server calculates payout commission and stores payout dates. |
| Final report and setup guide | Implemented | This report plus the root, backend, and Marketplace integration guides. |

## Role and data flow

- Provision accountant/admin accounts from the trusted backend terminal with `php artisan artspace:create-user <username> <email> <role>`; the password is entered through a hidden prompt.
- The `student` role can access only its own student APIs. `accountant` and `admin` can access Accounting endpoints. Other roles receive HTTP 403 from those endpoints, even if they bypass Angular route guards.
- The Accounting API stores salary and adjustment amounts, monthly financial bases, and ledger amounts as integer piasters. Seller payouts use the existing `artwork_sales` table; the server locks sale rows while processing payments and preserves the original paid date on retries.
- Set `USE_ACCOUNTING_API` to true in the running Angular app configuration (enabled by default here). Local component/service tests retain their isolated mock provider.

## Home and Gallery integration

- Home reads up to three artworks from the Laravel catalogue and links to the Gallery with its Home-entry marker.
- A successful artwork submission displays `Posted`, refreshes the catalogue, navigates to Gallery, and places the new artwork first.
- Direct visits to the Gallery listing route return Home. The listing route permits entry from Home or a successful post; sort and filter controls start unset, so the initial catalogue remains visible in server order.
- Local database seeders define three student accounts and three database-backed sample artworks. The sample artworks use local SVG assets. Seeding requires a configured local database and `ARTSPACE_DEMO_PASSWORD`; this report does not claim that a developer's database has been seeded.

## Local setup and verification

1. Copy `backend/.env.example` to `backend/.env`, set MySQL credentials and a private `ARTSPACE_DEMO_PASSWORD`, and generate `APP_KEY`.
2. Install backend dependencies, then run `php artisan migrate --seed` from `backend` in `APP_ENV=local`.
3. Start the backend and Angular dev server using the instructions in [backend README](../backend/README.md).
4. Create an accountant or admin account with the Artisan command before opening `/accounting`.

Verification in this workspace:

| Check | Result |
|---|---|
| Laravel PHPUnit suite | Passed: 32 tests, 248 assertions, including explicit session cookie and at-rest payload encryption checks. |
| Angular unit suite | Passed: 262 tests, including Accounting API and role-change coverage. |
| Angular production build | Passed after Accounting integration changes; reports the existing CommonJS `logrocket` optimization warning. |
| Session security checks | Passed: Laravel cookie/encrypted-storage tests and Angular CSRF-header test. |
| MySQL migration and seed against a developer database | Not run here; the local `.env` credentials/database are not part of the source workspace. |

Backend API endpoints and role protections are documented in [backend README](../backend/README.md). The Marketplace-to-Accounting contract is described in [Marketplace milestone report](./marketplace-milestone-2.md).
