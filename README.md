# SUNR — Sun Reef Rentals

## 1. What this site is

The website for Sun Reef Rentals (sunreefrentals.com), a car rental company in Antigua. Customers choose dates
and a vehicle, add extras (collision insurance, driving permit, extra driver…) and send a booking request; the
company and the customer both get an email, and the customer gets a confirmation page with a key. Payment is not
taken online. Vehicles, prices, discounts and add-ons come from a MySQL database and are managed in the admin
portal; everything else on the pages is plain HTML in `app/pages/`. Built on Tropical core (`core/`, see
`core/VERSION`); the rules every site follows are in `core/STANDARD.md`.

## 2. Where it lives

| | |
|---|---|
| Production | https://www.sunreefrentals.com (branch `main`) |
| Staging | https://staging.sunreefrentals.com (branch `staging`, not indexed) |
| Server | Tropical Studios InMotion VPS, cPanel account in `site.json` |
| Code on the server | `/home/<cpanel user>/sites/sunreefrentals.com/production/` and `…/staging/`, outside `public_html`; each domain's document root is that folder's `public/` |
| Database | MySQL; name and user are in the server's `.env` (`DB_NAME`, `DB_USER`) |
| Email | PHP `mail()` from the server (`MAIL_DRIVER=mail`); addresses in `.env` |
| PHP | 8.1 or newer (version in `site.json`) |

## 3. How to edit content

**Data:** log in at `/admin`.

- **Bookings:** every booking request with the customer's details, itinerary, add-ons and prices; filter to the
  ones not yet confirmed and mark them confirmed. "View as the customer" opens their confirmation page.
- **Vehicles:** name, type, prices (US$ and EC$), collision insurance rate, seats, bags, doors, 4WD/AC/manual,
  photo (saved as AVIF), and multi-day discounts ("N days or more: this daily price"). Shown as tiles or a list,
  in home page order; the list can also be sorted by name, price or bookings (click a column heading).
  Vehicles are never deleted, because old bookings point at them: untick **Bookable** to take one off the site
  (it then appears nowhere, home page included).
- **Home page lineup:** on the Vehicles page itself. The star on each bookable vehicle adds it to the home page
  (at the end) or takes it off; a filled star shows its position. Sorted by Home page, the starred vehicles come
  first and can be dragged into order by the handle (or arrow keys on the handle), or put in price order in one
  click (Low → high / High → low, after a confirmation). Positions renumber themselves.
- Saving never reloads the page: forms are sent in the background and the result appears in place, with the
  message as a pop-up at the bottom (`public/admin/assets/admin.js`). Logging in and out are normal page loads.
- **Sorting:** click a column heading to sort any list (again to reverse). Bookings and the audit log are sorted
  by the server, across all their pages (`admin_sort()` in `app/admin/admin.php`); the shorter lists sort in the
  browser and remember the choice.
- **Audit log:** every change, with what it was before and after.
- **Add-ons:** name, short name for the booking steps, price and description. Collision insurance is charged per
  day at each vehicle's own insurance rate (set on the vehicle); every other add-on is a one-off price.
- **Admin users, Audit log, Password:** manage the admin accounts. Every change is recorded in the audit log.

**Page text** lives in `app/pages/` (`home.php`, `about.php`, `faq.php`, `contact.php`, `reservation.php`,
`confirmation.php`, `404.php`), the menus/footer in `app/partials/`, and the email wording in
`app/partials/emails/`. These are HTML files: edit the words between the tags. Leave anything inside `<?= ... ?>`
or `<?php ... ?>` alone. Then: commit → push to `staging` → check the staging site → open a pull request from
`staging` into `main` on GitHub → merge.

Styles are in `public/assets/css/site.css`; behaviour (date pickers, booking steps, menus, FAQ) in
`public/assets/js/site.js`. Prices shown in the browser are only a preview: the server works out the rental days
and prices again from the database when a booking is sent.

## 4. Running it locally

Needs PHP 8.1+ (with `mysqli` and `gd`) and a local MySQL or MariaDB (MAMP is fine).

```sh
cp .env.example .env              # set APP_ENV=local, APP_URL=http://127.0.0.1:8080, your DB_* values, MAIL_DRIVER=log
php core/bin/migrate.php          # creates all tables in an empty database
mysql -u USER -p DB_NAME < database/seeds/0001_sample_data.sql   # sample vehicles and add-ons (local only)
php app/bin/import-vehicle-photos.php                            # vehicle photos into public/uploads/vehicles/
php core/bin/create-admin.php you@example.com "Your Name"        # asks for a password
php -S 127.0.0.1:8080 -t public public/index.php
```

Then open http://127.0.0.1:8080 and http://127.0.0.1:8080/admin. Vehicle photos are not in git; the import
script above fetches the original set (photos changed later in the admin are only on the server). With `MAIL_DRIVER=log`, emails are
written to `storage/logs/mail.log` instead of being sent.

Before pushing, run `php core/bin/check-layout.php` (it checks the repo still matches the standard layout).

## 5. Deploying

Push to `staging` → staging.sunreefrentals.com within a minute or two. Merge a pull request from `staging` into
`main` → production. Nobody pushes to `main` directly.

How it works: on every push GitHub runs the `ci` workflow. Its `checks` job checks PHP syntax and the layout.
When that passes on `staging` (or on `main`, for a merged pull request from `staging`), the `deploy` job rings
the site's deploy doorbell (`https://<domain>/_deploy`) and waits. The server then runs `core/bin/deploy.sh`,
which verifies the commit with GitHub again, backs up the database to `storage/backups/`, runs the new
migrations and switches the site to the new commit. If anything is wrong (uncommitted changes on the server,
failed checks, a failed migration) the site stays as it was and the `deploy` job fails on GitHub with the reason.
A direct push to `main` is never deployed. Log: `storage/logs/deploy.log`. Deploys never touch `public/uploads/`,
`storage/` or `.env`.

**Setting up a checkout on the server** (once per branch; production uses `main` and `production/`):

1. cPanel → Git Version Control → Create: clone `https://github.com/<owner>/<repo>.git` into
   `/home/<cpanel user>/sites/sunreefrentals.com/staging`, branch `staging`.
2. Database: staging gets its own copy of the live database (export from phpMyAdmin, import into a new one);
   production keeps the existing database. Give the user SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX,
   REFERENCES on it.
3. Create `.env` from `.env.example` and `chmod 600 .env`:
   - `APP_ENV=staging`, `APP_URL=https://staging.sunreefrentals.com` (production: `APP_ENV=production`,
     `APP_URL=https://www.sunreefrentals.com`) and the `DB_*` values.
   - `MAIL_DRIVER=mail`, `MAIL_FROM=bookings@sunreefrentals.com`, `MAIL_FROM_NAME=Sun Reef Rentals`.
   - `BOOKINGS_EMAIL` and `CONTACT_EMAIL`: the addresses that get booking requests and contact messages (on the
     old site these were `$email_string` and `$contact_email_string` in `includes/env.php`). Several are allowed,
     comma-separated.
   - On staging, set `MAIL_REDIRECT_TO` to your own address: every email (customers' included) then goes only
     to you. Leave it empty to send nothing and only log.
4. Point the domain's document root at `…/staging/public` (untick "Share document root") and set its PHP
   version in MultiPHP Manager. If cPanel changes `public/.htaccess`, commit that change so the checkout stays clean.
5. In Terminal, from the checkout:
   - `php core/bin/migrate.php --mark-applied=site/0001_baseline.sql` first (the tables already exist and the
     file would fail on them), then `php core/bin/migrate.php` (runs `0002_vehicles_image.sql`, which points each
     vehicle at its photo, plus core's admin tables).
   - `php app/bin/import-vehicle-photos.php`: puts the vehicle photos in `public/uploads/vehicles/` (`700/` for
     the site, `original/`) and checks every vehicle has one. It downloads them from GitHub, from the last commit
     that still had the old `assets/` folder (the old repo kept them in Git LFS, so a clone only has placeholders;
     no git-lfs is needed). To copy from the old site's folder on the server instead, give that folder:
     `php app/bin/import-vehicle-photos.php /path/to/old/site`. `--dry-run` shows what it would do.
   - `php core/bin/create-admin.php <email> "<name>"`.
6. Doorbell: generate a secret (`openssl rand -hex 32`), put it in the checkout's `.env` as `DEPLOY_SECRET=…` and
   in the GitHub repo as the Actions secret `DEPLOY_SECRET` (same value for staging and production).
7. Optional: cPanel → Cron Jobs → every 15 minutes, a safety net that retries a deploy if a ring was lost (without it, re-run the failed `deploy` job on GitHub):
   `/bin/bash /home/<cpanel user>/sites/sunreefrentals.com/staging/core/bin/deploy.sh`

Old addresses keep working: `/about/`, `/faq/index.php`, `/book-now.php`, `/assets/images/…` and the like
redirect to the new ones (`app/redirects.php` and `app/routes.php`).

## 6. Server-only data and backups

None of these are in git; they exist only on the server and must be backed up there:

- `.env` — settings, database password, email addresses
- `public/uploads/` — vehicle photos (`vehicles/700/` for the site, `vehicles/original/` as uploaded)
- `storage/` — logs, sessions, cache, and the database backup taken before each deploy (`storage/backups/`, newest 10)
- the MySQL database (bookings and customers' contact details are personal data)

## 7. Database

Schema changes are plain SQL files in `database/migrations/`, applied in file-name order by
`php core/bin/migrate.php` (core's own tables come from `core/migrations/`). Applied files are recorded in the
`schema_migrations` table and never run twice. `--dry-run` lists what would run.

To change the schema, add the next numbered file (e.g. `0003_add_vehicle_colour.sql`) with one change in it.
Never edit a migration that has already run anywhere.

**Additive only:** during a deploy, the old code may briefly run against the new schema. Add tables and nullable
columns; do not rename or drop anything in the same release as the code that stops using it.

`0001_baseline.sql` describes the tables that already existed. On a database that already has them, record it
without running it: `php core/bin/migrate.php --mark-applied=site/0001_baseline.sql`.

Tables: `vehicles`, `vehicle_discounts`, `add_ons` (managed in the admin); `order_requests`,
`order_request_add_ons`, `contact_info` (one set per booking request).

`database/seeds/` holds sample data for local development only. Never load it on staging or production.
