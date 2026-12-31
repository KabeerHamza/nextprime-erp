# NextPrime ERP

An accounting, sales, purchasing and stock system for small and medium businesses, built with PHP and MySQL. One installation can keep separate books for several companies. The companies, people and transactions in the demo are made up.

![Dashboard](docs/screenshots/dashboard.png)

## What it does

- **Accounting:** chart of accounts, journals, trial balance, bank reconciliation and financial reports. Invoices, receipts and payments post balanced double entries
- **Sales:** quotations, orders, delivery notes, invoices, receipts, credit notes and price lists
- **Purchasing:** requisitions, purchase orders with approval, goods receipts, supplier invoices and payments
- **Stock:** several warehouses, transfers, adjustments, batches and serial numbers, reorder levels and weighted average cost
- **Tax:** VAT returns and withholding tax
- **Reports:** a business dashboard, sales and purchase analysis, and a searchable report centre
- **Control:** roles and permissions, approvals inbox, audit log, notifications, database backups, and data import and export
- **User manual:** built into the app, with a worked example

## Screenshots

| Sales invoice | Stock summary |
| --- | --- |
| ![Sales invoice](docs/screenshots/sales-invoice.png) | ![Stock summary](docs/screenshots/stock-summary.png) |

![Sign in](docs/screenshots/sign-in.png)

## Run it locally

You need PHP 8.2 or newer (with PDO MySQL, OpenSSL and Argon2), MariaDB, Apache and Composer. XAMPP includes everything except Composer.

1. Clone this repository into your web folder (`htdocs` in XAMPP).
2. Run `composer install` in the project folder. It installs Dompdf, which makes the PDF documents.
3. Create a database called `nextprime_demo` and import `database/demo.sql`.
4. Copy `config.example.php` to `config.php`, enter your database details and set `settings_key` to a long random value.
5. Open `http://localhost/nextprime-erp/`.

The compiled CSS and JavaScript are included. To change the styles, run `npm install` and `npm run build`.

### Demo accounts

The password for every account is `demo1234`.

| Username | Role |
| --- | --- |
| `superadmin` | Owner, full access |
| `admin` | Administrator |
| `cashier` | Invoices, receipts and quotations |
| `storekeeper` | Stock and goods receipts |

## Built with

PHP, MariaDB/MySQL (PDO), JavaScript, Alpine.js, Tailwind CSS, Webpack and Dompdf.

## Security

- Database queries use native prepared statements
- Forms that change data carry a CSRF token
- Every page is checked against the staff member's role on the server, not only hidden from the menu
- Saved mail and API passwords are encrypted with AES-256-GCM
- New passwords are hashed with Argon2id
- The audit log records changes to vouchers, ledgers and permissions

## Known limits

- Sign-in does not yet lock an account after repeated wrong passwords. Add rate limiting before using it on a public server
- On a public server, use HTTPS and change every demo password first

## Credits

The page layout started from the free [TailAdmin](https://tailadmin.com) template (MIT, see `LICENSE-TAILADMIN`).
