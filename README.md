# Pu d'Puff!

A small, self-hosted progressive web app (PWA) to help one person cut down on smoking, then quit.

It tracks the cigarettes of the day, cravings (with a short timer and tips), a gradual reduction plan,
the carton countdown, weekly progress, money spent and saved, a path toward quitting, and push notifications.
It is built for a single user on an Android phone and keeps working offline.

> The user interface is written in Quebec French on purpose: it is the author's daily tool.
> The code, comments and documentation are in English.

## Features

- **Today**: day counter, a row of cigarettes for the day, trigger picker, craving timer with tips, undo.
- **Reduction methods**: several built-in plans (fixed target, weekly steps, spacing schedule, and more) whose
  numbers all live in `src/calc.php` and are covered by tests.
- **Carton countdown** and **money**: what was spent, what was saved, per week and per carton.
- **Progress**: week view, past weeks, 30/90/365 day trends, streaks and badges.
- **Quit path**: target, "when X, then Y" plans, curated help resources, quit preparation checklist.
- **Android widget** (`android/`): count of the day, time since the last one, a button to record one. Works offline too.
- **Offline first**: every event gets an ID created on the phone and is queued in IndexedDB, so a resend never
  creates a duplicate.
- **Notifications**: Web Push (VAPID), with a discreet mode that shows no numbers on the lock screen.
- **Sign-in**: passkeys (WebAuthn) or password (Argon2id), single account, one-time setup link.

## Tech stack

- PHP 8.4 or newer (runs on 8.6 in production), no framework, no Composer dependency, no build step.
- MariaDB 10.6 or newer (MySQL 8 should work but is not tested).
- Apache 2.4 with PHP-FPM (any web server that can send every non-file request to `public/index.php` will do).
- Vanilla JavaScript, a service worker and IndexedDB on the client.
- PHP extensions: `pdo_mysql`, `gd` (with WebP), `openssl`, `mbstring`, and `posix` for the tests.
- Node.js, only to syntax check the JavaScript in `bin/test.sh`.

## Getting started

1. **Database**

   ```sh
   mariadb -e "CREATE DATABASE pudpuff CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mariadb pudpuff < db/schema.sql
   mariadb pudpuff < db/depart.sql        # default settings and content
   for f in db/migrations/*.sql; do mariadb pudpuff < "$f"; done
   mariadb -e "CREATE USER 'pudpuff'@'localhost' IDENTIFIED BY '...';
               GRANT SELECT, INSERT, UPDATE, DELETE ON pudpuff.* TO 'pudpuff'@'localhost'"
   ```

   The application account only needs `SELECT, INSERT, UPDATE, DELETE`. Migrations run as an administrator.

2. **Configuration**: copy `deploy/pudpuff.env.example` to `/etc/pudpuff/pudpuff.env` (mode 640, readable by
   the PHP pool only) and fill it in. Generate the VAPID key pair for Web Push with OpenSSL (P-256), store the
   public key in `VAPID_PUBLIC` and the private PEM, base64 encoded, in `VAPID_PRIVATE_B64`.

3. **Web server**: point the document root to `public/`. Sample Apache vhost, PHP-FPM pool, cron and logrotate
   files are in `deploy/`. Only `storage/` needs to be writable by the app.

4. **Cron**: run `php bin/cron.php` every minute as the app user (day rollover, catch-up and notifications).

5. **First sign-in**: `php bin/lien-acces.php` prints a one-time link, valid 24 hours, to create the account
   (password and passkey). Run it again later to recover access.

## Project layout

| Path | Purpose |
|---|---|
| `public/index.php` | Front controller, `/sante` health check, routing to `src/routes/*.php`, sign-in guard |
| `src/calc.php` | All the number rules as pure functions (logical day, reduction methods, schedule, carton, money, streaks, badges) |
| `src/donnees.php` | Database reads and writes, daily plan (creation, catch-up, frozen days), purchases, pauses, slips |
| `src/bootstrap.php` | Secrets, database access (`q()`, prepared statements), settings, session, origin check, rate limiting |
| `src/vues.php` | Page template (`page()`), icons, UI components, SVG charts. Strict CSP: no inline script or style |
| `src/routes/` | One file per tab: today (`jour`), progress (`suivi`), money (`argent`), quit path (`plan`), more (`plus`), admin, sign-in, public pages |
| `src/webauthn.php`, `src/push.php` | Passkeys and Web Push, no third party library |
| `src/images.php` | Logo and icon generation with GD |
| `src/changelog.php` | `APP_VERSION` and the in-app "What's new" list |
| `public/app.js`, `public/app.css`, `public/sw.js` | Client UI, offline queue, service worker |
| `android/` | Home screen widget: a small Java app without dependency, built by `android/build.sh`. It uses `/api/widget` (`src/routes/widget.php`) with its own key |
| `bin/cron.php` | Per-minute job |
| `bin/lien-acces.php` | One-time access link |
| `bin/icones.php` | Rebuild icons from a logo |
| `bin/test.sh` | Code checks: syntax, unit tests, end-to-end tests, static file versions |
| `bin/smoke-test.sh` | Checks of a deployed instance (server config, HTTP smoke test, headers) |
| `db/` | Schema, default data, migrations |
| `deploy/` | Sample server configuration (no secrets) |
| `tests/` | Unit tests (`run.php`) and end-to-end tests (`e2e.php`) |

Naming note: database tables, columns, settings keys and URLs are in French and stay that way, because renaming
them would need a data migration on a live install.

## Tests

```sh
sudo bash bin/test.sh
```

It runs `php -l` and `node --check` on every file, the unit tests of the number rules (`tests/run.php`) and the
end-to-end tests (`tests/e2e.php`). The end-to-end tests start PHP's built-in server on `127.0.0.1:8099` and use a
throwaway database named `pudpuff_test`; they never touch the real database. They need root to create that database.
The script must end with `All tests passed.`

## Versioning

The version lives in `src/changelog.php` (`APP_VERSION`) and follows semantic versioning. When `app.js` or `app.css`
changes, bump `VERSION_JS` or `VERSION_CSS` in `src/vues.php` and the matching numbers in `public/sw.js`; the service
worker cache name must contain `pudpuff-v` followed by `APP_VERSION`. `bin/test.sh` checks this.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Security issues: see [SECURITY.md](SECURITY.md).

## License

See [LICENSE](LICENSE).

Third party component included in this repository:

| Component | File | License |
|---|---|---|
| Bricolage Grotesque (font) | `public/bricolage.woff2` | SIL Open Font License 1.1, see `docs/font-OFL.txt` |
