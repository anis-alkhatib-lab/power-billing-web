# Power Billing

Power Billing is a bilingual electricity billing and financial management platform for providers serving residential and commercial customers. It connects meter readings, subscription charges, collections, and expenses in one workspace so operators can issue consistent invoices, follow up on unpaid balances, and reconcile revenue with cash movement.

![Power Billing dashboard showing billed revenue, expenses, collections, and financial charts](docs/screenshots/dashboard.jpg)

## Billing and operations

| Workflow               | Capabilities                                                                                                                                                              |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dashboard and reports  | Monitor weekly performance, invoiced revenue, collections, outstanding balances, expenses, profitability, and cash movement. Drill into the records behind report totals. |
| Customers and metering | Manage customer accounts, service addresses, meter readings, ampere subscriptions, and customer-specific rate overrides.                                                  |
| Invoicing              | Apply dated tariffs and discounts to energy and subscription charges. Review weekly or monthly drafts, issue invoices, and record cancellations or corrections.           |
| Collections            | Record SYP or USD payments, including partial payments. Payments cover the oldest outstanding invoices first, and excess amounts remain as customer credit.               |
| Expenses               | Record staff expenses, track reimbursements, and compare incurred costs with cash paid.                                                                                   |
| Documents and data     | Print issued invoices as 80 mm receipts in Arabic, English, or both. Preview CSV imports, export records and reports, and manage backups as an Owner.                     |
| Workspace controls     | Owner, Accountant, and Auditor roles govern access. Audit events record key changes. The interface supports Arabic RTL, English LTR, and mobile layouts.                  |

## Architecture

Laravel 13 handles routing, Fortify authentication, request validation, authorization, and SQLite persistence. Inertia connects Laravel controllers to React and TypeScript pages, and Vite builds the frontend. Laravel Wayfinder generates typed routes for the client.

- Money is stored in integer minor units. Decimal calculations round charges explicitly, and issued invoices retain snapshots of rates and customer details.
- Billing actions and database transactions enforce invoice periods and payment allocations. Payment and expense submissions use request keys to handle retries.
- The demo seeder uses the same actions as the application to create customers, calculate and issue invoices, allocate payments, and record expenses.
- Owner-only restoration requires password confirmation, a matching application key and schema, and integrity checks. The application creates a recovery backup before replacing the workspace database.

## Run locally

Use Composer 2, PHP 8.4.1 or later with the standard Laravel extensions plus PDO SQLite, SQLite3, and Zip, and Node.js 22.18+ on the 22.x line, 24.11+ on the 24.x line, or 26+ with npm.

```sh
git clone https://github.com/anis-alkhatib-lab/power-billing-web.git
cd power-billing-web
composer setup
```

`composer setup` installs dependencies, creates `.env` and the local SQLite file if needed, generates an application key for a new workspace, runs migrations, and builds assets. Keep the application key with your workspace configuration for backups and restores.

### Try the demo

Set `BILLING_DEMO_MODE=true` in `.env`.

```sh
composer demo
composer dev
```

Open [Power Billing locally](http://127.0.0.1:8000) or use the Laravel URL printed in the terminal. The demo username is **`demo`** and the password is **`PowerBilling-Demo2026!`**.

The local demo contains **120 synthetic customers** (90 residential and 30 commercial), **three tariffs**, **629 issued invoices**, **574 payments**, and **24 expenses** across six months. It includes fully paid, partially paid, and unpaid invoices. Rerunning the seeder keeps the existing demo data. Demo mode allows routine billing and restricts backups, account management, configuration changes, and destructive actions.

For a regular workspace, use a fresh database with demo mode off and run `php artisan billing:create-owner` from the server terminal.

## Verification

```sh
composer validate
composer test
npm run check
npm run types:check
npm run build
```

The PHP suite passes **394 tests with 6,491 assertions**. Eight tests are skipped for disabled Fortify features. PHP formatting and static analysis, frontend linting, TypeScript checks, and the production build pass. Playwright checks covered authentication, invoice issuance and printing, partial payment, expenses, reports, CSV import and export, and narrow layouts in both languages.

## Screenshots

| Customer management                                                                  | Invoice creation                                                                                              |
| ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------- |
| ![Customer directory with search and status filters](docs/screenshots/customers.jpg) | ![Invoice creation form with customer and meter reading fields](docs/screenshots/invoice-creation.jpg)        |
| **Printable invoice**                                                                | **Payment collection**                                                                                        |
| ![Bilingual invoice receipt print preview](docs/screenshots/printable-invoice.jpg)   | ![Payment register with received amounts and currencies](docs/screenshots/payments.jpg)                       |
| **Staff expenses**                                                                   | **Financial reports**                                                                                         |
| ![Expense ledger with reimbursement status](docs/screenshots/expenses.jpg)           | ![Profit report with revenue, expense, and profit totals](docs/screenshots/financial-reports.jpg)             |
| **Arabic RTL**                                                                       | **Mobile dashboard**                                                                                          |
| ![Arabic profit report in a right-to-left layout](docs/screenshots/arabic-rtl.jpg)   | <img src="docs/screenshots/mobile.jpg" width="175" alt="Power Billing dashboard on a narrow mobile viewport"> |
