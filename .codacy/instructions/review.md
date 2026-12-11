# PR reviewer instructions

## Purpose

- Fleetbase extension that syncs customers, invoices, payments and wallets with
  QuickBooks Online: a Laravel API package (`unchartedwaters/quickbooks-api`,
  namespace `Fleetbase\Quickbooks`) plus an Ember engine
  (`@unchartedwaters/fleetbase-quickbooks`).

## Architecture

- `QuickbooksServiceProvider` loads `server/src/routes.php`,
  `server/migrations`, observers and listeners, and schedules `quickbooks:sync`
  (every minute) and `quickbooks:prune` (daily). Defaults live in
  `server/config/quickbooks.php`.
- Outbound: observers on Fleetbase models flag rows in
  `quickbooks_pending_syncs`; jobs run `BatchRunner`/`SyncEngine` to push them.
  Rows are leased (`claimed_until`, `claimed_by`) so overlapping runs never send
  the same row twice.
- Inbound: `WebhookController` checks the Intuit signature against the
  install-wide verifier, then stale/replay checks, then queues work for every
  organization connected to that realm. `WebhookPayload` reads Intuit's
  CloudEvents array and the older `eventNotifications` body. Only a missing or
  bad signature gets 401, because Intuit retries any other answer for days. A
  signed already processed delivery gets 200 and is not applied. A signed stale
  one (older than `max_age_seconds`) gets 200 and is used only to read current
  records: creates and updates are applied, deletes and merges are not. Every
  processed body is remembered for `stale_replay_seconds`. One older than that
  window gets 200 and is not applied.
- Global settings (installation admin only, `scope=admin`) are credentials and
  a sync template. An organization (`scope=company`, rows marked
  `scope: organization`) has its own complete copy of the sync options, made
  when it connects, saves or resets. Template edits must never change or queue
  an organization that has a copy. `SyncSettingsResolver` merges config
  defaults, global row, organization row. The default Primary is QuickBooks.
- An organization can keep a customer out of QuickBooks
  (`quickbooks_customer_preferences`, `CustomerPreferenceController`, needs
  `quickbooks update settings`). `FleetbaseDirectory` marks such customers
  (`CustomerPreferences::EXCLUDED_KEY`) when it loads them; the engine reads
  only that mark (`Support\ExcludedCustomers`). A new path that sends a
  customer or invoice to QuickBooks, or applies a QuickBooks change or delete to
  one, must honor it. The preference is per organization and never read across
  companies.
- User-visible server text is a translation key in `translations/en-us.yaml`.
  Activity errors are rendered and named per record by `ActivityErrors`;
  what Intuit answered is mapped to a plain, actionable key by `IntuitFaults`
  (never show Intuit's text or an HTTP status; unknown faults keep Intuit's
  words after a plain sentence);
  a note not about its record goes in `ActivityErrors::GENERAL_NOTES`.
- Authorization: controllers extend `QuickbooksController` and call
  `authorizeQuickbooks('quickbooks <action> <resource>')` or
  `authorizeInstallationAdmin()`. The company comes from the session; a request
  naming another `company_uuid` is refused.

## Folder structure

- `server/src/Services` – `SyncEngine`, `BatchRunner`, `FleetbaseDirectory`
  (most DB queries, links and leases), `CustomerImporter`, OAuth flow, token
  refresh, settings store, `QuickBooksClient`.
- `server/src/Support` – mappers, validators, gates, `SecretCipher`, `SafeLog`,
  `FlagGuard`, webhook helpers, `PublicHttps`, `SettingsKeys`.
- `server/src/Auth/Schemas` – permission schema read by
  `fleetbase:create-permissions`.
- `server/migrations` – timestamped migrations guarded with
  `hasTable`/`hasColumn`/index checks, each with `down()`.
- `server/tests` – Pest tests; `server/tests/Support` holds `FakeQuickBooks`,
  `MemorySettingsStore`, `InstallAdminRequest`.
- `scripts/` – `pest-runner.php` prepends `pest-bootstrap.php`, which loads stub
  Fleetbase/Laravel classes from `scripts/test-support/`.
  `scripts/fleetbase-release/` holds the command-line checks that
  `.github/workflows/fleetbase-release.yml` runs inside a real Fleetbase
  release container; they print `ok`/`FAIL` lines and exit non-zero on failure.
- `addon/` – engine components, routes and `utils`; `tests/` – Ember QUnit
  tests; `translations/en-us.yaml` – UI strings.

## Stack

- PHP 8.2 (CI), Laravel 12 via `fleetbase/core-api ^2.0.1`,
  `fleetbase/fleetops-api ^0.7.1`, `fleetbase/ledger-api ^0.1.0`. Supports
  only Fleetbase 0.9.0 or later; 0.8, 0.7 and core-api 1.x are not supported.
  QuickBooks HTTP goes through Laravel's `Http` client in `QuickBooksClient`.
- Ember 5.4 engine (`ember-engines`, Glimmer), Node 22+, pnpm.
  `ember-engines` is a peer and dev dependency only: as a runtime dependency
  it bundles ember-asset-loader into the engine, which then fails to boot in
  the console.
- Fleetbase serves the API with Octane: a request runs on a copy of the
  container, but the event dispatcher and statics outlive it. Listeners that
  keep state resolve from `Container::getInstance()` inside a closure, not as
  `[Class::class, 'handle']`. The Fleet-Ops console saves customers as
  `Contact` (type `customer`), so customer observers cover both models.
- Tooling: php-cs-fixer, PHPStan (level max), PHPMD (`phpmd.xml`), ESLint +
  Prettier, ember-template-lint, Stylelint; Codacy (`.codacy.yml`).

## Testing

- PHP: Pest 3 in `server/tests` (`composer test` = php-cs-fixer + PHPStan +
  Pest). Tests use `FakeQuickBooks` and `Http::swap`; no real Intuit calls. They
  run against stubs, not a real Fleetbase app, so code relying on new core-api
  behavior may need a stub in `scripts/test-support/`.
- Ember: QUnit unit and integration tests in `tests/` (`pnpm test:ember`, needs
  Chrome).
- Real Fleetbase: `fleetbase-release.yml` installs the package into each new
  Fleetbase release (published API image, console built at the tag) and runs
  `scripts/fleetbase-release/`. It uses no secrets and must never reach Intuit;
  `smoke-sync.php` binds `FakeQuickBooks` and deletes its made-up connection.
- Behavior changes and bug fixes need tests. Refactors keep the existing tests
  passing unchanged.
- Security- and tenancy-sensitive changes need explicit tests: company scoping,
  admin-only access, webhook signature/replay, secret redaction.

## Code style & conventions

- PHP: php-cs-fixer `@Symfony` plus aligned `=>`/`=`, single quotes, one space
  around `.`. Boolean checks are written `=== true`/`=== false`, not `!`.
- User-facing PHP text is a key in `translations/en-us.yaml`
  (`quickbooks.messages.*`, `quickbooks.validation.*`), read through
  `Support\Translation`. Flag hard-coded English in responses, validation
  errors, notifications or Activity errors. Text that is stored or thrown
  holds the key (`Translation::encode`) and is rendered where it reaches a
  reader (`Translation::get`/`render`). Never build a key or a message by
  concatenating English. Console output, logs and Intuit-facing webhook
  replies stay English.
- php-cs-fixer covers `server/src` and `server/tests`; PHPStan covers
  `server/src` only (PHPStan 2). New code must not add `phpstan-baseline.neon`
  entries; its entries are bare `array` where `array<string, mixed>` is
  declared. `is_array()`-style guards on decoded or queued data are kept on
  purpose (`treatPhpDocTypesAsCertain: false`).
- A sync run's batch is a `Support\Batch` object with typed counters, not an
  array. Count a row with `$batch->add($outcome)`; do not add array keys.
- Codacy runs Lizard's 50-line function limit on `server/src`; split long
  methods rather than suppressing.
- JS: Prettier from the `prettier` key in `package.json` (4 spaces, width 190,
  single quotes in JS), ESLint `plugin:ember/recommended`.
- Behavior changes update `CONTRIBUTING.md` (Behavior) and `docs/SETUP.md`.
  `server/tests/DocumentationTest.php` fails when an environment variable, a
  public route, a console command, a config key, a package version or a
  relative link or anchor in the docs does not match the code.

## PR-specific rules

- Branch from `main`; PRs target `main`. One concern per PR, minimum change.
- `package.json`, `composer.json` and `extension.json` versions must match
  (`check-versions.py`).
- The npm pack must keep `package.json`, `composer.json`, `extension.json`,
  `server/src/routes.php`, the service provider, `Auth/Schemas/Quickbooks.php`
  and `server/migrations/` (`check-registry-manifest.py`).
- Schema changes go in a new migration with idempotent `up()` and a `down()`; do
  not change the schema effect of an existing one.
- `.rerail/rules/*.json` and `.rerail/drafts/*.json` change together: a draft
  holds the same rule plus its caught and passed cases, and `RerailRulesTest`
  fails when they differ. A new rule starts as a draft.
- Permission changes in `Auth/Schemas` need
  `php artisan fleetbase:create-permissions` on existing installs; the PR must
  say so.

## Common pitfalls

- Tenant leaks: queries on links, pending rows, batches, connections and
  Fleetbase records must be scoped by `company_uuid`. Webhooks fan out per
  connected organization; never act across companies.
- Missing authorization: every protected endpoint needs an `authorize*` call.
  `v1/webhooks` is the only public route (outside `fleetbase.protected`);
  treat any change there as security-sensitive. The OAuth redirect is the
  console's QuickBooks page, which posts the code to the protected
  `oauth/complete`; flag any new public OAuth route.
- Settings scope: Client ID/secret, webhook verifier and environment are global
  and admin-only. The OAuth redirect and webhook receiver URLs are computed
  from server config (`CONSOLE_HOST`, `APP_URL`), shown read-only and never
  stored; flag any input, payload key or stored field that sets them. Flag any
  org-level endpoint, payload or UI that reads, returns or writes these global
  settings. The one exception is the organization view's read-only
  `environment`, `client_id_hint` (last four characters, `SecretHint::tail`)
  and `defaults` (sync fields only, to mark differences); flag a full Client
  ID, secret, verifier or URL there. Organization rows may hold only
  `SettingsKeys::SYNC_FIELDS`.
- Secrets: OAuth tokens and secrets are encrypted at rest and never returned.
  Client secret and webhook verifier surface only as
  `client_secret_set`/`webhook_verifier_set`, plus `client_secret_hint`/
  `webhook_verifier_hint` (last four characters of a value 16 or longer) on
  the admin view only. A blank Client secret keeps the
  saved one only while the Client ID is unchanged; a changed Client ID needs
  its own secret, in the form and on the server. The same holds for a saved
  webhook verifier; with none saved, the verifier stays optional.
- Logging: context carries ids, exception class and code only, never tokens,
  payloads or DB error messages (they contain SQL and customer data). The
  `getMessage()` log in `FleetbaseDirectory` lease release is not a precedent.
- Observers and `Flag*` listeners must wrap work in `FlagGuard`; nothing may
  throw into a Fleetbase save.
- Outbound URLs and redirects must pass `PublicHttps` (no localhost, private,
  link-local or other non-public IPv4/IPv6).
- Sync correctness: respect row leases, link-first transactions,
  Primary/direction settings, and one QuickBooks Payment per invoice.
- Tax: sync field `tax_source` is `quickbooks` (default) or `fleetbase`, one
  choice for all taxes. Fleetbase's tax applies only to invoices whose link has
  `tax_source` `fleetbase` (first sent while the setting was Fleetbase), wins
  over QuickBooks' tax whichever side is Primary, and a tax QuickBooks refused
  is kept in `refused_tax` so it is not sent again unchanged. A sync field
  added after organizations had copies goes in `SettingsKeys::LATER_SYNC_FIELDS`
  with the value that keeps the old behaviour.
- The Customers and Invoices QuickBooks columns (`SyncColumns`,
  `SyncColumnsTransformer`, `addon/extension.js`): data stays in the
  `quickbooks_*` tables and reaches the console only as `meta.quickbooks` of an
  internal HTTP list response (never public API, webhook or broadcast), only for
  a user holding `quickbooks see extension`, and only on the row's own endpoint
  so nested customers cost no queries. Sort and search join links by
  `company_uuid`, `local_type` and `local_uuid`. Sort handlers and relations are
  registered per exact model class (`Contact` and `Customer`); relations use
  `expand()`, because Fleetbase models skip `resolveRelationUsing`.
- A 401 gets one refresh and retry, then the connection is marked for reconnect;
  no unbounded retries.
- Gates: connect returns 422 without Client ID, secret and a public https
  console address. Sync,
  reconcile and import return 422 without a usable connection; with no realm no
  activity row is saved, a realm needing reconnect saves a skipped row.

## Out of scope

- Existing `phpstan-baseline.neon` entries and PHPMD rules excluded in
  `phpmd.xml` (`StaticAccess`, `ElseExpression`, `BooleanArgumentFlag`).
- Paths excluded in `.codacy.yml`: JSHint on Ember/JS code, Lizard on
  `server/tests` and `tests`, PHPMD on `server/tests` and
  `scripts/test-support`.
- Lockfile contents (`composer.lock`, `pnpm-lock.yaml`).
