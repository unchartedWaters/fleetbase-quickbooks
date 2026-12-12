<?php

use Fleetbase\Quickbooks\Listeners\FlagInvoiceListener;
use Fleetbase\Quickbooks\Providers\QuickbooksServiceProvider;
use Fleetbase\Quickbooks\Services\FleetbaseDirectory;
use Fleetbase\Quickbooks\Services\SyncFlagger;
use Fleetbase\Quickbooks\Services\SyncLedger;
use Fleetbase\Quickbooks\Support\SyncSuppressor;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;

// Ledger 0.1.2 (Fleetbase 0.9.6) announces every invoice status change with InvoiceStatusChanged,
// including the ones it writes without a model event: an order's cancellation voiding its invoice,
// a restore, a new purchase rate superseding drafts. The model observer never sees those.

/**
 * The shape of Fleetbase\Ledger\Events\InvoiceStatusChanged at ledger-api v0.1.2:
 * public Invoice $invoice, public ?string $previousStatus, public ?string $reason.
 */
function ledgerStatusChanged(string $status, ?string $previousStatus, ?string $reason = null): object
{
    return (object) [
        'invoice'        => (object) ['uuid' => 'inv-1', 'company_uuid' => 'company-uuid', 'status' => $status],
        'previousStatus' => $previousStatus,
        'reason'         => $reason,
    ];
}

function ledgerStatusDirectory(): FleetbaseDirectory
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
            throw new RuntimeException('flag() must not save the ledger');
        }

        protected function writePending(array $row): void
        {
            $this->written[] = $row;
        }
    };
}

test('a quiet cancellation of a sent invoice flags it, so its QuickBooks copy is voided', function () {
    $directory = ledgerStatusDirectory();

    (new FlagInvoiceListener($directory, new SyncFlagger()))->handle(ledgerStatusChanged('cancelled', 'sent', 'order_canceled'));

    expect($directory->written)->toHaveCount(1)
        ->and($directory->written[0]['local_type'])->toBe('invoice')
        ->and($directory->written[0]['local_uuid'])->toBe('inv-1');
});

test('a restore that brings a voided invoice back flags it', function () {
    $directory = ledgerStatusDirectory();

    (new FlagInvoiceListener($directory, new SyncFlagger()))->handle(ledgerStatusChanged('sent', 'cancelled', 'invoice_restored'));

    expect($directory->written)->toHaveCount(1);
});

test('a draft Ledger voids is flagged, since it may be linked from before it went back to draft', function () {
    $directory = ledgerStatusDirectory();

    (new FlagInvoiceListener($directory, new SyncFlagger()))->handle(ledgerStatusChanged('void', 'draft', 'order_canceled'));

    expect($directory->written)->toHaveCount(1);
});

test('a status change back to draft is not flagged', function () {
    $directory = ledgerStatusDirectory();

    (new FlagInvoiceListener($directory, new SyncFlagger()))->handle(ledgerStatusChanged('draft', 'sent', 'send_failed'));

    expect($directory->written)->toBe([]);
});

test('a status change is not flagged while the extension is writing', function () {
    $directory = ledgerStatusDirectory();

    SyncSuppressor::pause();
    try {
        (new FlagInvoiceListener($directory, new SyncFlagger()))->handle(ledgerStatusChanged('cancelled', 'sent'));
    } finally {
        SyncSuppressor::resume();
    }

    expect($directory->written)->toBe([]);
});

test('an event without an invoice is ignored', function () {
    $directory = ledgerStatusDirectory();

    (new FlagInvoiceListener($directory, new SyncFlagger()))->handle((object) ['previousStatus' => 'sent']);

    expect($directory->written)->toBe([]);
});

test('the provider listens to Ledger status changes as well as created and paid invoices', function () {
    $events = new Dispatcher(Container::getInstance());

    QuickbooksServiceProvider::listenToLedger($events);

    expect($events->hasListeners('Fleetbase\\Ledger\\Events\\InvoiceStatusChanged'))->toBeTrue()
        ->and($events->hasListeners('Fleetbase\\Ledger\\Events\\InvoiceCreated'))->toBeTrue()
        ->and($events->hasListeners('Fleetbase\\Ledger\\Events\\InvoicePaid'))->toBeTrue();
});

test('a Ledger status change dispatched through the provider reaches the listener', function () {
    $container = Container::getInstance();
    $directory = ledgerStatusDirectory();
    $container->instance(FlagInvoiceListener::class, new FlagInvoiceListener($directory, new SyncFlagger()));
    $events = new Dispatcher($container);

    try {
        QuickbooksServiceProvider::listenToLedger($events);
        $events->dispatch('Fleetbase\\Ledger\\Events\\InvoiceStatusChanged', [ledgerStatusChanged('cancelled', 'sent')]);
    } finally {
        $container->forgetInstance(FlagInvoiceListener::class);
    }

    expect($directory->written)->toHaveCount(1);
});
