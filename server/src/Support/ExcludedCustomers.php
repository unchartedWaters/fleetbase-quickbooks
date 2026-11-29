<?php

namespace Fleetbase\Quickbooks\Support;

use Fleetbase\Quickbooks\Services\CustomerPreferences;
use Fleetbase\Quickbooks\Services\SyncLedger;

/**
 * Whether the sync leaves a record alone because its customer is one the organization keeps out of
 * QuickBooks. The directory marks such customers when it loads them (CustomerPreferences::EXCLUDED_KEY);
 * a customer or invoice the ledger did not load is not excluded.
 */
final class ExcludedCustomers
{
    public static function customer(SyncLedger $ledger, string $customerUuid): bool
    {
        $customer = $ledger->customers[$customerUuid] ?? [];

        return $customerUuid !== '' && ($customer[CustomerPreferences::EXCLUDED_KEY] ?? false) === true;
    }

    /**
     * An invoice is excluded with its customer: it is not sent, and QuickBooks changes to it are not copied.
     */
    public static function invoice(SyncLedger $ledger, string $invoiceUuid): bool
    {
        return self::customer($ledger, (string) ($ledger->invoices[$invoiceUuid]['customer_uuid'] ?? ''));
    }

    /**
     * A pending or catalog row of a customer or an invoice. Payments are sent with their invoice.
     *
     * @param array<string, mixed> $row
     */
    public static function row(SyncLedger $ledger, array $row): bool
    {
        $uuid = (string) ($row['local_uuid'] ?? '');

        return match ((string) ($row['local_type'] ?? '')) {
            'customer' => self::customer($ledger, $uuid),
            'invoice'  => self::invoice($ledger, $uuid),
            default    => false,
        };
    }
}
