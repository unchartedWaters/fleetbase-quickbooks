# Fleetbase QuickBooks Extension
[![Codacy Badge](https://app.codacy.com/project/badge/Grade/1d28a0f1672c4fe2af45ced113b3c176)](https://app.codacy.com/gh/unchartedWaters/fleetbase-quickbooks/dashboard?utm_source=gh&utm_medium=referral&utm_content=&utm_campaign=Badge_grade)

QuickBooks is a [Fleetbase](https://www.fleetbase.io) extension that syncs
customers, invoices, payments, wallets, and products with QuickBooks Online.

## What syncs

- Customers
- Invoices
- Payments
- Wallets (QuickBooks accounts)
- Products (Storefront products and Fleet-Ops fees, to QuickBooks only)

## Requirements

This package works only with **Fleetbase 0.9.0 or later**, the release that
brings the new Extensions registry. Fleetbase 0.8.x and earlier, including
0.7.x and `core-api` 1.x, are not supported.

- Fleetbase 0.9.0 or later (`fleetbase/core-api` `^2.0.1`,
  `fleetbase/fleetops-api` `^0.7.1`, `fleetbase/ledger-api` `^0.1.0`)
- PHP `>=8.2 <8.5` on the API, Node `>= 22` for the console build
- A [QuickBooks app](docs/SETUP.md#create-a-quickbooks-app) on the Intuit
  Developer Portal
- A public https address for the console and the API, which Intuit's sign-in
  and webhooks need

Do not install this extension and Fleetbase's own QuickBooks Online extension
(`fleetbase/quickbooks-api`, which syncs Ledger invoices) on the same instance.
Their service providers have the same class name apart from letter case, so one
of the two would silently never start, and they also share the console's
`quickbooks` route. Composer refuses to install them into the same Composer
project, but not when one is in core's `api/composer.json` and the other in
`api/extensions`. Uninstall one before installing the other.

## Install

Fleetbase 0.9 installs extensions from the Extensions registry. The API
installs the Composer package into `api/extensions`, and the console mounts the
extension's prebuilt engine at boot, so there is no console rebuild. The
instance must be registered with the registry (Admin → Registry Service) and run
a worker on the `installer` queue, which Fleetbase's Docker setup runs.

1. Install the extension. Either open Extensions in the console, find
   QuickBooks and choose Install, or from a shell with the Fleetbase CLI 2:

   ```bash
   flb install @unchartedwaters/fleetbase-quickbooks
   ```

   Pass `--path` with the Fleetbase directory, or `--docker`, when you are not
   in it. This adds the Composer package `unchartedwaters/quickbooks-api` to
   `api/extensions` and mounts the engine `@unchartedwaters/fleetbase-quickbooks`.
   To install from a checkout instead, see
   [Install from a checkout](docs/SETUP.md#install-from-a-checkout).

2. The installer only adds the packages. From the Fleetbase API directory, run
   `php artisan migrate --force` and `php artisan fleetbase:create-permissions`
   (both are part of Fleetbase's `api/deploy.sh`).
3. Reload the console. It loads the engine on the next page load.
4. Make sure queue workers and the Laravel scheduler (cron every minute) run,
   and set `CONSOLE_HOST` on the API to the console address.

## Set up

1. Create the QuickBooks app on the Intuit Developer Portal. Intuit's guide is
   [Create and start developing your app](https://developer.intuit.com/app/developer/qbo/docs/get-started/start-developing-your-app),
   and [docs/SETUP.md](docs/SETUP.md#create-a-quickbooks-app) lists the app
   settings the extension needs.
2. As an installation administrator, open Admin → QuickBooks → Settings and
   save the Intuit Client ID and Client secret.
3. As an organization administrator, or a user with the QuickBooks
   Administrator role, open Organization settings → QuickBooks Setup and
   connect. A QuickBooks Operator can connect again only the company the
   organization already uses; a first connection or a different company needs
   `quickbooks change-company connection`. See
   [Permissions](docs/SETUP.md#permissions).

The rest of setup is in [docs/SETUP.md](docs/SETUP.md).

## Documentation

Setup, permissions, sync behavior, data resolution, and publishing are in [docs/SETUP.md](docs/SETUP.md).
