# Tropical Studios site standard

Every Tropical Studios site repo follows this standard. `php core/bin/check-layout.php` enforces the parts a
machine can check; run it before every push (the deploy pipeline will run it too).

This file is part of core: it is the same in every repo. Change it in the core repo, never inside a site.

## 1. The stack

| Layer | Standard |
|---|---|
| Server | PHP 8.3, built-in extensions only (mysqli, gd, curl, …). No framework, no Composer. |
| Shared code | `core/`: router, database, sessions, CSRF, login security, audit log, uploads, email, migrator, the guard around admin routes. No screens or styling. Committed in each repo; its release is in `core/VERSION`. |
| Pages | PHP templates written as plain HTML with small `<?= e(...) ?>` pieces, rendered on the server. |
| CSS | Plain CSS in `public/assets/css/`. Tailwind is allowed (it compiles to plain CSS). |
| JavaScript | Plain JS in `public/assets/js/` when small; otherwise TypeScript in `frontend/`, built by Vite into `public/build/`. |
| React | The one approved library. Only for interactive parts mounted inside a server-rendered page (a booking widget, a photo sorter, a dashboard). Never renders a whole public page. |
| Database | MySQL / MariaDB. Numbered `.sql` migrations run by `core/bin/migrate.php`. |
| Admin | Custom per site, like the site itself: every screen, the layout, menu and styling live in `app/admin/` and `public/admin/assets/`. Core only supplies the plumbing (`Core\Auth`, `Audit`, `Uploads`, …) and `Core\Admin\AdminRoutes`, which puts the login check, CSRF check and no-index headers around every `/admin` route. A new site starts from the boilerplate's starter admin; its account screens (log in, admin users, audit log, password) stay on every site, restyled as the site likes. |

**The rule behind it:** everything that ships to production is code we wrote. Tools that only run while
building and ship nothing (Vite, TypeScript, Tailwind) are fine. Anything else needs a declared exception (§4).

Not allowed: Laravel, Symfony or any PHP framework (core is the framework); jQuery, Bootstrap JS, Alpine, Vue
or any other JS library besides React; CDN links or hot-linked files (fonts and images are self-hosted).

Existing Laravel repos keep their stack until they are rewritten onto this one. Until then they follow only
the reduced contract in §5.

## 2. Where code lives

| Written in | What it is | What the server runs | Web-visible |
|---|---|---|---|
| `app/` | This site's PHP: routes, pages, partials, data queries, admin screens | The same files | No |
| `core/` | Shared PHP | The same files | No |
| `frontend/` | TypeScript / React source and `package.json` (only if the site needs it) | Compiled output in `public/build/` | Output only |
| `public/assets/` | Plain CSS, small JS, fonts, logos, icons | The same files | Yes |
| `database/migrations/` | `.sql` files | Run once each by the migrator | No |

PHP is not compiled. A request goes:

```
browser → public/index.php → core router → app/routes.php → app/pages/<page>.php → HTML
```

so `public/` holds only what the browser downloads plus the one `index.php` entry point.

```
<site>/
├── public/               document root — the only web-visible folder
│   ├── index.php         the only PHP entry point (plus admin/index.php)
│   ├── admin/assets/     this site's admin CSS and JS
│   ├── .htaccess
│   ├── assets/           committed CSS, JS, fonts, small images
│   ├── build/            Vite output — git-ignored, built by the pipeline
│   └── uploads/          SERVER-ONLY — git-ignored
├── app/                  routes.php, redirects.php, pages/, partials/, data/, admin/, bin/
├── core/                 shared — never edited inside a site
├── config/config.php     reads .env; no secrets
├── database/migrations/  0001_name.sql, 0002_… — append-only
├── database/seeds/       sample data for local and staging only
├── frontend/             optional — TS/React source and package.json
├── storage/              SERVER-ONLY — logs, sessions, cache; git-ignored
├── site.json             where the site lives, what it uses, its exceptions
├── .htaccess             refuses every request: protection if a document root is ever set to the repo root
├── .env.example          every setting the site reads, without values
└── README.md             the seven standard headings
```

### Frontend builds

Configure Vite to write fixed file names (no content hashes) into `public/build/`, e.g.
`build.outDir: '../public/build'`, `rollupOptions.output.entryFileNames: '[name].js'`. Pages load them with the
`asset()` helper, which adds a `?v=` cache-buster from the file's modified time. React components mount onto
an element the PHP page renders:

```php
<div id="booking-widget" data-product="<?= e($product['slug']) ?>"></div>
<script src="<?= e(asset('../build/booking.js')) ?>" defer></script>
```

`package.json` lists runtime libraries (shipped in the bundle) under `dependencies` and build tools under
`devDependencies`. The only runtime libraries allowed without an exception are `react` and `react-dom`.

## 3. The contract (identical in every repo)

1. `public/` is the document root and the only web-visible folder. The only PHP files in it are `index.php`
   and `admin/index.php`. The repo root has the standard `.htaccess` that refuses every request
   (`RewriteRule ^ - [F]`), so a document root set to the repo root by mistake shows 403 instead of the code,
   and every script in `core/bin/` and `app/bin/` starts with
   `if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }`.
2. Never in git: secrets (`.env`), `public/uploads/`, `storage/`, `public/build/`, `vendor/`,
   `node_modules/`, Git LFS pointers or rules, files over 10 MB, `phpinfo()` calls.
3. `core/` is never edited inside a site: it must match `core/MANIFEST`. Fix core in the core repo and copy the
   new release into each site.
4. Migrations are append-only. Never edit a migration that has run anywhere; add a new one.
5. `.env.example` lists every key the site reads.
6. `README.md` has the seven standard headings: What this site is · Where it lives · How to edit content ·
   Running it locally · Deploying · Server-only data and backups · Database.
7. `site.json` has `name`, `repo`, `domain`, `staging_domain`, `cpanel_user`, `php`, `database`, `admin`
   and `exceptions`.
8. Branches: a push to `staging` deploys to the staging site; a pull request from `staging` merged into `main`
   deploys to production. Nobody pushes to `main` directly.
9. `.github/workflows/ci.yml` runs the `checks` job (`php -l` and the layout check) on every push. A commit that
   fails it is never deployed.

**Email** goes through `Core\Mail::send()` only (never `mail()` or a mail library directly). Outside production it
delivers every message to `MAIL_REDIRECT_TO`, or only writes it to `storage/logs/mail.log`, so staging and local
copies can never email real customers. Sending through Brevo (`MAIL_DRIVER=brevo`) is an outside service: declare it
as an exception.

## 4. How much a site can differ

**Free — no approval needed:** pages, CSS, routes and redirects, admin screens, tables and migrations, whether
`frontend/` exists, whether the site has a database or an admin at all (`"database": false`, `"admin": false`).

**Declared exception — allowed with a reason:** any third-party code (a payment SDK, a map library), an
outside email or API service, an unusual server need. List each one in `site.json`:

```json
"exceptions": [
  { "name": "leaflet", "why": "Interactive map on the contact page" },
  { "name": "stripe-php", "path": "lib/stripe-php", "why": "Card payments for deposits" }
]
```

- Third-party JS goes in `frontend/package.json` `dependencies`; `name` is the package name.
- Third-party PHP is copied (with its licence) into `lib/<name>/`, outside `public/`; give its `path`.
- The layout check fails on any runtime package or `lib/` folder that is not listed.

The list is the one place to see every outside dependency a site has.

**Never:** editing `core/` inside a site, adding a framework, committing secrets or uploads, extra PHP files
in `public/`, loading anything from a CDN.

## 5. Reduced contract for existing Laravel repos

Until a Laravel repo is rewritten onto this stack it follows only: `public/` as the document root, `site.json`,
`.env.example`, the README headings, and the branch rules. The layout check does not run on them.

## 6. Servers and deploys

Each site lives outside `public_html`, one checkout per branch:

```
/home/<cpanel user>/sites/<domain>/
├── production/     git checkout of main      → document root of <domain>:           production/public
└── staging/        git checkout of staging   → document root of staging.<domain>:   staging/public
```

Each checkout has its own `.env`, database, `public/uploads/` and `storage/`. Staging gets copies of
production's data, never the other way. In cPanel set the PHP version per domain (MultiPHP Manager) and
commit the handler block it writes into `public/.htaccess`.

Deploys: after the `checks` job passes, the `deploy` job in `ci.yml` rings the site's **deploy doorbell**
(`POST https://<domain>/_deploy`, signed with `DEPLOY_SECRET`, handled by `core/src/Deploy.php`) and waits for
the result. The doorbell only starts `core/bin/deploy.sh` for that checkout; the script itself verifies
everything against GitHub before deploying, so the doorbell cannot be used to deploy anything else. No SSH, no
open ports, no server credentials on GitHub. A cron job every 15 minutes runs the same script as a safety net.

`deploy.sh` backs up the database (`storage/backups/`), runs the new commit's migrations, then fast-forwards the
checkout. It refuses when the server has uncommitted changes, the history was rewritten, checks failed, or a
migration failed; the site stays on the old commit and the `deploy` job fails on GitHub with the reason. Log:
`storage/logs/deploy.log`.

Production (`main`) deploys only a commit that is the merge of a pull request from `staging`, and only when the
merged result is identical to `staging`. A direct push to `main`, or a merge that carries changes staging never
had, is refused and reported. The fix is always the same: merge `main` into `staging`, check the staging site,
then merge a new pull request.

## 7. Updating core

Core lives in its own repo with tagged releases. To update a site: replace its `core/` with the new release,
including `VERSION` and `MANIFEST`, run its migrations locally, and test. After changing core in the core repo,
run `php core/bin/build-manifest.php` before tagging the release.
