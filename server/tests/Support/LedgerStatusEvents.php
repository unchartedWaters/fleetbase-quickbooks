<?php

namespace Fleetbase\Quickbooks\Tests\Support;

use Fleetbase\Quickbooks\Listeners\FlagInvoiceListener;
use Fleetbase\Quickbooks\Services\FleetbaseDirectory;
use Fleetbase\Quickbooks\Services\SyncFlagger;
use Fleetbase\Quickbooks\Services\SyncLedger;

/**
 * Ledger's InvoiceStatusChanged for the status event tests, and a directory that keeps the
 * pending rows it would write.
 */
class LedgerStatusEvents
{
    /**
     * The shape of Fleetbase\Ledger\Events\InvoiceStatusChanged at ledger-api v0.1.2:
     * public Invoice $invoice, public ?string $previousStatus, public ?string $reason.
     */
    public static function changed(string $status, ?string $previousStatus, ?string $reason = null): object
    {
        return (object) [
            'invoice'        => (object) ['uuid' => 'inv-1', 'company_uuid' => 'company-uuid', 'status' => $status],
            'previousStatus' => $previousStatus,
            'reason'         => $reason,
        ];
    }

    public static function directory(): FleetbaseDirectory
    {
        return new class extends FleetbaseDirectory {
            /** @var array<int, array<string, mixed>> */
            public array $written = [];

            public function connection(string $companyUuid): ?array
            {
                return ['company_uuid' => 'company-uuid', 'realm_id' => 'realm-1'];
            }

            public function save(SyncLedger $ledger): void
            {
                throw new \RuntimeException('flag() must not save the ledger');
            }

            protected function writePending(array $row): void
            {
                $this->written[] = $row;
            }
        };
    }

    public static function listener(FleetbaseDirectory $directory): FlagInvoiceListener
    {
        return new FlagInvoiceListener($directory, new SyncFlagger());
    }
}
