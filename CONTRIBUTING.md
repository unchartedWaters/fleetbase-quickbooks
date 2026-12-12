# Contributing

This package syncs Fleetbase customers, invoices, payments, wallets (QuickBooks
accounts), and products with QuickBooks Online.

## Setup

- PHP 8.2. This is the supported version, it matches Fleetbase, and CI runs it
- Node.js 22 or newer (CI runs Node.js 24)
- Composer dependencies: `composer install` in this package
- Node dependencies: `pnpm install --frozen-lockfile` in this package

## Behavior

- Activity lists batch counts. Errors are shown on the line under the row.
- Server messages come from `translations/en-us.yaml`, the same file the
  console uses. Keys are under `quickbooks.messages` and
  `quickbooks.validation`. API messages use the signed-in user's console
  language. Activity errors are stored as keys and shown in the reader's
  language. Rows saved before this change keep their English text.
- The Ledger dashboard widget is QuickBooks Sync. Its Sync now button requires a connection and a saved Client ID and Client secret. A public https redirect is required to connect, not to run Sync now.
- Organization settings lists QuickBooks Setup
  (`/settings/quickbooks-setup?view=index`) and QuickBooks Activity
  (`/settings/quickbooks-activity?view=index`) with Organization, Two Factor,
  and Notifications. The QuickBooks header item opens QuickBooks Setup. Engine
  routes `connection`, `activity`, and `actions` redirect to
  `console.quickbooks.settings`.
- Connect without Client ID, Client secret, and a public https console address
  returns HTTP 422 and does not open Intuit.
- The Connection card on QuickBooks Setup shows only the actions that apply:
  Connect when not connected or when QuickBooks must be connected again,
  Sync now when connected, and Disconnect when a company is saved. An action
  the user lacks permission for stays visible but disabled. Reset to global
  defaults sits next to Save Changes in the page header.
- Sync now with no QuickBooks connection returns HTTP 422 and does not save an activity row. Reconcile uses that same gate. A stored realm that needs reconnect returns HTTP 422 and saves a skipped activity row.
- Import customers with no connection returns HTTP 422 with a message to connect
  from QuickBooks Setup, and does not save an activity row. A stored realm that
  needs reconnect saves a skipped activity row.
- The OAuth redirect is the console's QuickBooks page, `CONSOLE_HOST` plus
  `/quickbooks`, for example `https://fleet.example.com/quickbooks`. There is
  no OAuth route on the API. Sandbox uses Development keys and
  `https://sandbox-quickbooks.api.intuit.com`. Production uses Production keys
  and `https://quickbooks.api.intuit.com`. `CONSOLE_HOST` (or
  `QUICKBOOKS_CONSOLE_HOST`, checked first) must be set;
  `fleetbase.console.host` counts only when it is set to something other than
  its default `fleetbase.io`, so set `CONSOLE_HOST` (or
  `QUICKBOOKS_CONSOLE_HOST`) explicitly. An `http://` or `https://` prefix is
  kept, and `https://` is added when there is none. Intuit returns to that page
  with `code`, `state` and `realmId`, and the page finishes the connection with
  `POST /quickbooks/int/v1/oauth/complete`, which checks the signed-in user and
  organization.
- When Intuit returns `error` instead, the page posts the state with the error
  so the API drops it, and shows a fixed message: cancelled for
  `access_denied`, a generic failure otherwise.
- Global settings (Client ID, Client secret, environment, webhook verifier) are
  edited only by an installation administrator on Admin → QuickBooks →
  Settings, with `scope=admin` on the system settings rows. The OAuth redirect
  and webhook receiver URLs are computed, shown there as text, and not stored.
  The sync options on that screen are only a template. Changing them does not
  change any organization's sync settings, and a global save queues nothing for
  organizations. A blank system field stays blank. QuickBooks Setup uses
  `scope=company`: it shows the connection controls and the organization's own
  sync options, and saves only sync options (with `quickbooks update settings`).
  Sending `reset` copies the current template over the organization's settings
  once. An `auth` or unknown key at company scope returns HTTP 422. Older
  organization rows without the `scope: organization` marker are ignored.
  Existing installs re-seed permissions with
  `php artisan fleetbase:create-permissions`. Environment may fall back to
  `QUICKBOOKS_ENVIRONMENT`, which defaults to `production`.
- Tokens are refreshed before each sync or import when they expire within 5
  minutes (the admin-only `POST connection/test` API endpoint does the same; the
  console has no Test connection button). Reconnection is requested only when
  Intuit refuses the refresh token (`invalid_grant`). Other refresh failures
  keep the old tokens, record a refresh error, and leave the rows pending for a
  later run. During a sync or import, a skipped activity row says to connect
  from QuickBooks Setup.
- A 401 from QuickBooks during a sync first refreshes the token and retries the
  call once. The batch stops and the console asks to connect again only when
  Intuit refuses the refresh token (`invalid_grant`) or the new token is also
  refused.
- Turning an entity on or connecting queues the existing records in a background
  job, not in the request. Queue workers must be running. Changing the global
  sync template queues nothing.
- An organization gets its own complete copy of the sync settings when it
  connects (before its existing records are queued), when it saves its settings,
  or when it uses Reset to global defaults (a one-time copy of the current
  template). Reconnecting keeps the existing copy. There is no override toggle
  and no per-field inheritance. Before an organization has a copy, its settings
  screen shows the current global defaults as starting values.
- Run `php artisan migrate` to create the tables. One migration builds all of
  them, with their indexes.
- An import does not run while a sync is running.
- Home currency comes from QuickBooks Preferences.
- QuickBooks Setup → Data Resolution lists Customers, Invoices, Payments, and
  Accounts / Wallets. Each has a switch, then Primary (Fleetbase or QuickBooks)
  and Sync direction. Primary decides which system wins when records differ and
  which system supplies identifiers. The Schedule panel holds Sync frequency and
  the retry fields. There is no Enable schedule control. The schedule runs when
  a connection does not need reconnect, QuickBooks is not rate limited, and
  either Sync frequency has elapsed with at least one due pending row, or at
  least 20 pending rows are already due. The customer catalog can also start a
  minute, and it is skipped when Customers is off. Sync now still runs before
  that interval. One flagged row does not start the next minute. Sync now
  processes one pending page. When that page was full and rows are still due,
  it queues a drain that works through the rest of the queue a page at a time
  (see [docs/SETUP.md](docs/SETUP.md#sync)).
- Deletes: a Fleetbase customer or wallet delete makes the linked QuickBooks
  record inactive, and a deleted invoice line is removed from the QuickBooks
  invoice (item `meta` keeps each line's QuickBooks id). A QuickBooks delete
  that the sync settings do not apply writes a skipped Activity row. A
  QuickBooks merge moves the link to the surviving record. A deleted QuickBooks
  payment re-reads the invoice balance for its amount paid. See
  [docs/SETUP.md](docs/SETUP.md#webhooks).

## Design

UI changes follow [docs/DESIGN.md](docs/DESIGN.md): voice, colours, type,
spacing and the components the extension builds from. Colours used in
`addon/styles/quickbooks-engine.css` must be tokens in
[docs/design-tokens.json](docs/design-tokens.json);
`python3 .github/workflows/check-design-tokens.py` checks this in CI.

## Tests

PHP 8.2 is the supported and CI version, matching Fleetbase.

Back end versions follow Fleetbase. Its API requires PHP `>=8.2 <8.5`, so
`composer.json` requires the same range and resolves the lock for PHP 8.2
(`config.platform.php`). `composer.lock` pins the `fleetbase/*` packages to
the versions the newest supported release requires (v0.9.4 now: `core-api`
2.0.6, `fleetops-api` 0.7.4, `ledger-api` 0.1.1). Other packages, the
`illuminate/*` ones included, follow Dependabot's patch and minor updates, so
they can be newer than the ones Fleetbase's image installs. `composer/pcre`
3.4.0, which Fleetbase ships, conflicts with PHPStan before 2.2.2, so the dev
dependency is PHPStan 2. When a Fleetbase release moves a `fleetbase/*`
package, run a partial update of only those packages, for example
`composer update fleetbase/core-api --with fleetbase/core-api:2.0.6`, then
refresh the license list below. A plain `composer update` drifts from
Fleetbase.

PHPStan 2 no longer accepts a bare `array` (for example a decoded JSON body)
where `array<string, mixed>` is declared. About 160 of those sites are in
`phpstan-baseline.neon`; the rest of its first run on this code was fixed or
is covered by `treatPhpDocTypesAsCertain: false`, because records from
QuickBooks and the queue are checked at run time on purpose.

Back end: run `composer install`, then `composer test`. `composer test` runs lint, PHPStan, and Pest. The parts can run alone:

```bash
composer test:unit
composer test:types
```

`composer test:unit` runs Pest from `server/tests`. `composer test:types` runs PHPStan on `server/src`.

`composer test:sandbox` runs the live tests in
`server/tests/SandboxLiveTest.php` against a real QuickBooks sandbox company.
`composer test:unit` and CI leave them out. They need four environment
variables: `QB_SANDBOX_CLIENT_ID` and `QB_SANDBOX_CLIENT_SECRET` from the
sandbox app, and `QB_SANDBOX_REFRESH_TOKEN` and `QB_SANDBOX_REALM_ID` from
Intuit's OAuth 2.0 Playground for that app. The run fails and names any that
are missing. The machine must reach `oauth.platform.intuit.com`,
`sandbox-quickbooks.api.intuit.com`, `appcenter.intuit.com` and
`accounts.intuit.com`.

The connect test follows the link the Connect button opens as far as Intuit's
sign-in page. Intuit checks the app's keys and redirect URL only after someone
signs in, so the test cannot catch a wrong key or an unregistered redirect URL.

Each run adds its own customers, invoices, payments and accounts to the
sandbox company, so an empty company works. Turn off automated sales tax there,
or the invoice totals will not match. Intuit replaces the refresh token about
once a day and the old one then stops working. When a run fails with
`invalid_grant`, get a new refresh token from the Playground.

Front end: run `pnpm install --frozen-lockfile`, then `pnpm lint` and `pnpm test:ember`. Ember tests need Chrome. Skip them when Chrome is not installed.

## Rerail rules

`.rerail/` holds rules for [Rerail](https://neralabs.github.io/rerail/), which
steers a coding agent back when it breaks a convention in this guide, such as
the QuickBooks spelling, 120-column PHP, or a skipped test. Each rule has a
draft with the cases that prove it. See [`.rerail/README.md`](.rerail/README.md)
for how to test, add or change one.

## Third-party licenses

`THIRD-PARTY-LICENSES.md` lists every package in `composer.lock` with its
version and license. After a `composer.lock` change, refresh it:

```bash
php scripts/third-party-licenses.php > THIRD-PARTY-LICENSES.md
```

A test fails when the file is out of date.

## Runtime engine check

Fleetbase 0.9 mounts an installed extension's prebuilt engine release in a
console that was built without it, and refuses a release that imports a module
the console does not define. `.github/workflows/runtime-engine.yml` guards
that: it builds the console of Fleetbase `v0.9.0`, the oldest supported
release, without the engine, and the console of `v0.9.4`, the release the
published engine is built on (`FLEETBASE_REF` in `deploy.yml`), with it. It
extracts the release from the second with `@fleetbase/ember-core`'s
`fleetbase-build-engine-release`, checks it against the first with
`fleetbase-check-engine-compat` and mounts it there in headless Chrome
(`scripts/runtime-engine/mount-check.mjs`). It runs on pull requests that
touch the engine, by hand, and before a tag release publishes to the registry.
If it reports a
missing module, the engine imports something the console does not ship: use
`@ember/*`, `@fleetbase/*` or another package the console defines, not a new
dependency of this package.

## Fleetbase release check

`.github/workflows/fleetbase-release.yml` checks this extension against each
new Fleetbase release. Fleetbase does not notify this repository, so every 6
hours the workflow looks up the newest release of `fleetbase/fleetbase` and
checks it only when it is new: published in the last 14 days, not checked by
any run yet, and with its `fleetbase/fleetbase-api` image on Docker Hub.
Otherwise the run stops after the lookup. The rules are in
`scripts/fleetbase-release/decide.sh`, tested by `FleetbaseReleaseCheckTest`.

Each run that checks a release keeps its screenshots and logs for 90 days as
the `fleetbase-<version>-results` artifact, such as
`fleetbase-v0.9.4-results`, passed or failed. A release with that artifact
counts as checked, so the schedule does not retry a failed release: run the
workflow by hand from the Actions tab after a fix. A run by hand always
checks; to check an older release, give its tag, such as `v0.8.1`, as
`fleetbase_version`. A release of this extension (a `v*` tag) is also checked
against the newest Fleetbase release. Pull requests do not run it. The
schedule runs only on the default branch, and the Actions tab offers the run
by hand once the workflow is on the default branch. GitHub
emails a failed scheduled run to whoever last changed the schedule, and turns
scheduled workflows off after 60 days with no activity in the repository.

The check:

1. Builds the console at the release tag with this engine added from
   `npm pack`, and checks the engine is in the build.
2. Runs the release's published API image with MySQL and Redis, installs this
   extension's npm package (the files the Fleetbase registry serves) with
   `docker/ensure-quickbooks-extension.sh`, and runs the release's own
   `api/deploy.sh`.
3. `verify-install.php` checks the provider, migrations, tables, permissions,
   policies, roles, routes, commands and schedule, and that every Fleetbase
   class or event this package names in a string exists in the release. A
   class listed in `ReleaseChecks::INTRODUCED` is expected only from the
   package version that added it.
4. `smoke-sync.php` saves a Fleet-Ops customer and a Ledger invoice, checks
   both are queued, and runs Sync now against the test suite's
   `FakeQuickBooks`. On Ledger 0.1.2 or later it then cancels the invoice the
   quiet way Ledger does for a cancelled order and checks it is queued again.
   Nothing reaches Intuit and no credentials are used.
5. `http-smoke.php` signs in through Fleetbase and calls this package's API
   through Octane, each call twice. Then the queue and scheduler run once.
6. `browser-check.mjs` signs in to the built console in headless Chrome and
   opens QuickBooks Setup and QuickBooks Activity, with a screenshot of each.

The scripts read these environment variables:

- `RELEASE_CHECK_EMAIL` and `RELEASE_CHECK_PASSWORD`: the administrator that
  `http-smoke.php` creates and both it and `browser-check.mjs` sign in as.
- `FLEETBASE_API_PATH`: the Fleetbase API directory (default `/fleetbase/api`).
- `RELEASE_CHECK_API_URL`: the API address (default `http://127.0.0.1:8000`).
- `CONSOLE_HOST`: the console address; its QuickBooks page is the OAuth
  redirect.
- `RELEASE_CHECK_CONSOLE_URL`: the console address (default
  `http://localhost:4200`).
- `CHROME_PATH`: the browser binary, when it is not Playwright's own.
- `RELEASE_CHECK_SCREENSHOTS`: a directory for a screenshot of each page.

## Lint

```bash
composer test:lint
pnpm lint
```
