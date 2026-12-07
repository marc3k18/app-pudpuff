# Contributing

Thanks for your interest in Pu d'Puff! This is a small personal project, so please open an issue to discuss a
change before you spend time on a pull request.

## Ground rules

- **No dependencies.** The app is plain PHP and vanilla JavaScript on purpose: no framework, no Composer or npm
  package, no build step.
- **Numbers live in `src/calc.php`** as pure functions, with tests in `tests/run.php`. Any change to a rule
  (targets, methods, money, streaks) comes with a test.
- **Strict CSP.** No inline script, no inline style, no third party resource.
- **Database changes** go in a new, replayable file in `db/migrations/` (`IF NOT EXISTS`, `INSERT IGNORE`, and so on)
  and are listed in `db/migrations/README.md`. Never edit an applied migration.
- **User interface text** stays in Quebec French, uses "tu", and is never guilt inducing. Do not use the
  em dash or the en dash anywhere; `bin/smoke-test.sh` rejects them.
- **Code, comments and docs** are in English. Database tables, columns, settings keys and URLs keep their French
  names (renaming them would need a data migration).
- **Static files.** When `public/app.js` or `public/app.css` changes, bump `VERSION_JS` or `VERSION_CSS` in
  `src/vues.php` and in `public/sw.js`. For a visible change, add an entry at the top of `src/changelog.php`.

## Before you open a pull request

```sh
sudo bash bin/test.sh      # must end with "All tests passed."
```

The end-to-end tests need root to create the throwaway `pudpuff_test` database and a local MariaDB server.

## Style

- PHP: `declare(strict_types=1);`, typed parameters and return values, prepared statements only (`q()`).
- Shell: `set -uo pipefail`, quote every variable, `printf` rather than `echo` for data.
- One logical change per commit, with a short first line that says what changes.

## Code of conduct

Be kind and assume good faith. Harassment or personal attacks are not tolerated.
