# Queens Art student API

This Laravel application provides the Person 3 API and the student portion of the shared artwork catalogue.

## Local setup

1. Run `composer install` in `backend` with PHP 8.4 and the PDO MySQL and SQLite extensions.
2. Copy `.env.example` to `.env`. Set the database connection to a new MySQL database and supply its credentials.
3. Run `php artisan key:generate`, `php artisan migrate`, and `php artisan serve`.
4. From the Angular project root, run `npm ci` and `npm start`. In deployment, serve Angular and forward `/api/*` to Laravel on the same origin.

## Shared sign-in

Use the normal Queens Art login form with a Laravel account's username or email. Signup creates a student account. A developer or deployment operator with server access can provision accountant and admin accounts with a role assigned on the server:

```bash
php artisan artspace:create-user alice_accounting alice@example.test accountant
php artisan artspace:create-user artspace_admin admin@example.test admin
```

The `artspace:create-user` Artisan command is registered from `app/Console/Commands` and prompts for a password. Each teammate can choose a separate password in their local environment. Existing browser-only accounts and records are not imported into Laravel.

- `GET /api/auth/session` returns `{ user: null }` for a guest or `{ user: { id, username, name, email, role, picture, cardLast4, preferences } }`.
- `POST /api/auth/session` accepts `identifier` and `password`, creates the Laravel session, and returns the same user envelope.
- `DELETE /api/auth/session` invalidates the session and returns 204.
- `POST /api/auth/register` creates a student from `username`, `name`, `email`, `password`, optional `picture` and `cardLast4`, and `preferences` containing `theme` and `newsletter`.
- Authenticated `GET /api/auth/profile` reads the current profile. `PATCH /api/auth/profile` accepts `name`, `email`, optional `picture`, and `preferences`, and returns the updated user envelope. `DELETE /api/auth/profile` requires the current password; it refuses deletion when the account owns financial sales records or is the last administrator, then invalidates the session and deletes the account.

Angular uses relative URLs, the Laravel session cookie, and the standard `XSRF-TOKEN` cookie and `X-XSRF-TOKEN` header. Fetch the session before issuing writes to initialize the CSRF cookie. Protect each feature's private Laravel routes with session authentication and its server-side role check.

## Endpoints

Public routes include `GET /api/artworks` for active unsold student listings and `GET /api/artwork-images/{filename}` for validated uploaded images attached to active artwork records.

Student routes require an authenticated Laravel session and a student role. Record lookups are scoped to the current user.

- `GET /api/student/dashboard` returns profile, course names, current or most recent studio membership, outstanding balance, paid fees, and earnings.
- `GET /api/student/fees` returns course and studio fees, balances, statuses, and payment history.
- `GET /api/student/invoices` lists invoices. `GET /api/student/invoices/{id}` returns one invoice.
- `POST /api/student/invoices` accepts `feeId` and returns the invoice. Each student fee can be invoiced once.
- `POST /api/student/invoices/{id}/payments` simulates full payment. The server sets the date and amount, and a retry returns the recorded payment.
- `GET /api/student/artworks` lists owned artwork. `POST /api/student/artworks` creates a listing. `PATCH /api/student/artworks/{id}` updates it, and `DELETE` at the same path removes it from active listings. Multipart edits send `POST` with `_method=PATCH`. Artwork fields are `title`, `description`, `category`, `price`, and either `imageUrl` or multipart `image`. An edit can retain the existing image.
- `GET /api/student/sales` returns the current student's recorded sales, payout status, 15% commission, and earnings from `artwork_sales`. The accountant/admin API uses the same sale records for payout processing.

## Accounting API and role checks

Every `/api/accounting/*` endpoint requires a Laravel session and an `accountant` or `admin` role. The role is checked by server middleware on every request; Angular route guards only control navigation and are not the authorization boundary. Public signup always creates a `student`. Provision accountant/admin accounts from a trusted server terminal with `php artisan artspace:create-user ...`.

- `GET /api/accounting` returns database-backed payroll staff and adjustments, department ledger entries, monthly financial bases, marketplace seller sales, and paid payout dates.
- `PATCH /api/accounting/staff/{id}` updates a staff member's base salary.
- `POST /api/accounting/staff/{id}/adjustments` adds an allowance or deduction. `DELETE /api/accounting/staff/{staffId}/adjustments/{adjustmentId}` removes one.
- `POST /api/accounting/ledger` adds a monthly income or expense entry. `DELETE /api/accounting/ledger/{id}` removes it.
- `POST /api/accounting/payouts/process` accepts `saleIds`; the server locks those `artwork_sales` rows, marks pending payouts paid with its current date, and returns the updated accounting state. Repeated requests are safe and do not change an already paid date.

Money is stored as integer piasters. The server returns EGP display amounts and the authoritative per-sale commission in piasters so the client does not recalculate financial payouts with floating-point arithmetic. Accounting tables and local-only seed fixtures are created by the migrations and `AccountingDemoSeeder`.

## Storage

MySQL is the source of truth for users, server sessions, enrollment, membership, fees, invoices, invoice payments, artworks, and sales. Money is stored as integer piasters and returned in EGP. Uploaded files are stored on Laravel's local disk with generated names. The database stores their paths. Soft-deleted artwork stays available to financial references. Replaced and removed files remain on disk for potential cleanup and are unavailable at their former image URLs.

Laravel uses an HttpOnly session cookie and a separate readable CSRF cookie. Session data is encrypted before it is written to the database (`SESSION_ENCRYPT=true`). The session cookie uses SameSite=Lax; `SESSION_SECURE_COOKIE` defaults to enabled when `APP_ENV=production`, so deploy over HTTPS. Angular sends the CSRF cookie in the `X-XSRF-TOKEN` header on same-origin writes. API-backed student and accounting records stay in Angular memory and clear when the signed-in identity or role changes. Marketplace uses a Laravel session cart.

## Marketplace

See [Person 2 Marketplace documentation](../docs/marketplace-milestone-2.md) for session-cart endpoints,
transactional simulated checkout, local fixtures, concurrency tests, monitoring and manual demo steps.
Checkout writes the existing artwork_sales contract without changing its schema; seller payouts remain pending.
Keep `SESSION_DRIVER=database` and `SESSION_CONNECTION` unset (or equal to the default DB connection).
Sales and session receipts commit together on that connection; MySQL tables must use InnoDB.
Shared session locking is enabled for all web routes to prevent stale parallel requests overwriting cart/auth state.
Use the database cache store locally, or another shared atomic lock store in deployment. See the Marketplace
document for portable fresh-clone commands and the Person 4 financial integration contract.

## Tests

After generating the local application key, run `php artisan test` from this directory. The default suite creates its own in-memory SQLite database. Run Angular tests and the production build with `npm test -- --watch=false --browsers=ChromeHeadless` and `npm run build` from the project root.

## Local demo records

Set `ARTSPACE_DEMO_PASSWORD` in your terminal to a local-only password of at least 12 bytes, then run `php artisan migrate --seed` from `backend` in the local environment. This creates three student users (`portal-demo-one`, `portal-demo-two`, and `portal-demo-three`), course and studio fees, sale records, three database-backed artworks, and local accounting fixtures for payroll, ledger, and monthly bases. Rerunning the seeders preserves existing passwords and edited accounting records. With Laravel running locally and Angular using the development proxy, sign in through the normal Queens Art login form with a seeded username or email and the password you supplied. Provision an accountant/admin with the Artisan command before accessing `/accounting`.
