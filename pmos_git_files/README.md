# PMOS - Property Management Operations System

A WhatsApp-first building operations platform for Malaysian condos and apartments.
Built on plain PHP 8.3 + MySQL, deployable on Hostinger shared hosting.

Brand: BuildingOps | Powered by SLV Group

## Modules

- **Visitor Management** - registration, QR passes, guard check-in/out, blacklist
- **Complaints** - resident reporting with photos, manager resolution workflow
- **Announcements** - building notices and broadcasts
- **Accounts & Billing** - double-entry GL, maintenance + sinking fund invoicing, manual payments, trial balance & income/expenditure reports
- **Document Library** - manager uploads PDFs/files (bylaws, financials, minutes); residents browse & download
- **Data Import** - CSV bulk migration (units, residents, opening balances, chart of accounts) with preview-then-commit
- **Dahua DEPP Integration** - access-control/barrier, ANPR plate auto-check-in, and device event capture (adapter in `config/dahua.php`, fill in endpoints/auth from the DEPP protocol doc)
- **Multi-role** - resident, guard, manager, JMB/MC

## Tech Stack

- PHP 8.3 (no framework, no Composer)
- MySQL / MariaDB
- Plain CSS (mobile-first, purple theme)
- html5-qrcode for QR scanning
- Hostinger shared hosting

## Setup

1. Create a MySQL database
2. Import `sql/000_INSTALL_ALL.sql`, then `sql/100_accounting.sql`, `sql/110_documents.sql`, then `sql/120_dahua.sql` via phpMyAdmin
3. Copy `config/db.example.php` to `config/db.php` and fill in your credentials
4. Upload all files to `public_html`
5. Visit `/login.php`

Demo accounts (password: `password`):
- Manager: manager@demo.my
- Guard: guard@demo.my
- Resident: resident@demo.my

## Important

- `config/db.php` is gitignored - it holds real credentials, never commit it
- Change all demo passwords after first login

## License

Proprietary - SLV Group Sdn. Bhd.
