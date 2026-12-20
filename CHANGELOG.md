# Changelog

## 0.1.0 (Fleetbase 0.9 line)

This release targets Fleetbase 0.9.0 and its Extensions registry, where an
extension installs without rebuilding the console. Fleetbase 0.8 is no longer
supported.

- `@fleetbase/ember-core` moves to `^0.4.3`, the version Fleetbase 0.9.4 ships.
  Fleetbase 0.9.0 to 0.9.3 (ember-core 0.4.0 to 0.4.2) are still supported.
- The prebuilt engine the registry serves is built on Fleetbase 0.9.4. Its
  ember-core leaves out the copy of the console's translations that each
  engine used to carry (about 7.7 MB), and the release is checked by mounting
  it in a Fleetbase 0.9.0 console.
- The engine no longer imports `ember-lifeline`. A console loads a prebuilt
  engine only when it defines every module the engine imports, and 0.9.0's
  console does not define that one.
- The Composer package now ships `translations/` (a `classmap` entry), which
  the PHP side reads from the package root. The registry's api archive holds
  only the folders `composer.json` autoloads, so without it an install from the
  registry showed message keys instead of text.
- `extension.json` declares `compat`: console `>=0.9.0 <0.10.0`, API `^2.0.5`.
- On Fleetbase 0.9.6 (Ledger 0.1.2) and later, the extension listens to
  Ledger's `InvoiceStatusChanged` event, which also covers the status
  changes Ledger writes without a model event. A sent invoice Ledger cancels
  because its order was cancelled is now voided in QuickBooks, and an invoice
  Ledger restores is queued again. Earlier releases keep working as before.
- Composer now refuses to install this extension beside Fleetbase's own
  QuickBooks Online extension (`fleetbase/quickbooks-api`, published with
  Fleetbase 0.9.7). Their service provider class names differ only in letter
  case, so with both installed one of them silently never started.

## 0.0.3

Upgrading from 0.0.2: read the one-time effects in
[docs/SETUP.md](docs/SETUP.md#install-from-the-registry) first.

- Invoices in currencies Fleetbase keeps in whole units (such as JPY or KRW)
  were sent to QuickBooks at 1/100 of their amount. They are now sent in full.
  Where QuickBooks is Primary, set invoices and payments to Fleetbase Primary
  until those invoices have synced once.
- QuickBooks payments are dated with the organization's own day, and a part
  payment with the day Ledger recorded it. Existing QuickBooks payments whose
  date differs are updated once where Fleetbase is Primary for payments.
- New permission `quickbooks change-company connection`: run
  `php artisan fleetbase:create-permissions`.
- An organization can keep individual customers out of QuickBooks sync, from
  QuickBooks Setup (see [Customers kept out of
  QuickBooks](docs/SETUP.md#customers-kept-out-of-quickbooks)).
  It adds the table `quickbooks_customer_preferences`: run
  `php artisan migrate` after updating.
- Removed the empty `WebhookSubscriptions` class. Fleetbase never called Intuit
  to register webhooks; the endpoint is still set in the Intuit developer
  portal.

## 0.0.2 and earlier

Not recorded here.
