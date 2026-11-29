# Changelog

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
