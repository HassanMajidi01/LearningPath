# MajidiSchool live baseline

Snapshot from the live ParsPack site, 2026-12-11. Keep `public_html/` and
`majidischool-platform/` as siblings. The web server document root is
`public_html/`; production's front controller loads the sibling application.
The older deployment notes inside the application describe a different layout.

## Running in a new environment

- PHP 8.2+ with PDO MySQL (or PDO SQLite for local schema checks), mbstring,
  OpenSSL and the PHP ZIP extension for game packages. Serve behind HTTPS
  with Apache/LiteSpeed rewrite support, or recreate the rewrite rules.
- Use a new MySQL/MariaDB database and a limited database account. Copy
  `majidischool-platform/.env.example` to an untracked `.env` in that directory.
  Set the environment, URL, database connection, and a new random APP_KEY.
  Create writable runtime storage outside the document root as needed.
- Run `php majidischool-platform/bin/migrate.php` for the archived migrations.
  The host's migration directory contains versions 001–004 only. The live games
  registry uses additional columns including `designer_name`, `activity_type`
  and `published_at` that are absent from these migration files. Reconcile the
  missing schema on a new database before using hosted-game registration.
- An administrator can be seeded with explicitly supplied
  `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD`. Keep real payment disabled
  while setting up and use separate test mail and payment credentials if needed.
- No Composer or npm manifest or lockfile was present in the exported source
  paths. Browser assets and game bundles are shipped as deployed.

The snapshot excludes live configuration, credentials, runtime storage,
backups, logs, production database contents, user uploads and product files,
two nested legacy exercise ZIPs and screenshots from the deployment docs.
The seed administrator credential defaults and import author address were
removed for this baseline. Public site contact information remains in the
site content. No local development changes were merged.
