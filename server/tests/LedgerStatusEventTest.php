<?php

use Fleetbase\Quickbooks\Listeners\FlagInvoiceListener;
use Fleetbase\Quickbooks\Providers\QuickbooksServiceProvider;
use Fleetbase\Quickbooks\Support\SyncSuppressor;
use Fleetbase\Quickbooks\Tests\Support\LedgerStatusEvents;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;

// Ledger 0.1.2 (Fleetbase 0.9.6) announces every invoice status change with InvoiceStatusChanged,
// including the ones it writes without a model event: an order's cancellation voiding its invoice,
// a restore, a new purchase rate superseding drafts. The model observer never sees those.

test('a quiet cancellation of a sent invoice flags it, so its QuickBooks copy is voided', function () {
    $directory = LedgerStatusEvents::directory();

    $event     = LedgerStatusEvents::changed('cancelled', 'sent', 'order_canceled');

    LedgerStatusEvents::listener($directory)->handle($event);

    expect($directory->written)->toHaveCount(1)
        ->and($directory->written[0]['local_type'])->toBe('invoice')
        ->and($directory->written[0]['local_uuid'])->toBe('inv-1');
});

test('a restore that brings a voided invoice back flags it', function () {
    $directory = LedgerStatusEvents::directory();

    $event     = LedgerStatusEvents::changed('sent', 'cancelled', 'invoice_restored');

    LedgerStatusEvents::listener($directory)->handle($event);

    expect($directory->written)->toHaveCount(1);
});

test('a draft Ledger voids is flagged, since it may be linked from before it went back to draft', function () {
    $directory = LedgerStatusEvents::directory();

    LedgerStatusEvents::listener($directory)->handle(LedgerStatusEvents::changed('void', 'draft', 'order_canceled'));

    expect($directory->written)->toHaveCount(1);
});

test('a status change back to draft is not flagged', function () {
    $directory = LedgerStatusEvents::directory();

    LedgerStatusEvents::listener($directory)->handle(LedgerStatusEvents::changed('draft', 'sent', 'send_failed'));

    expect($directory->written)->toBe([]);
});

test('a status change is not flagged while the extension is writing', function () {
    $directory = LedgerStatusEvents::directory();

    SyncSuppressor::pause();
    try {
        LedgerStatusEvents::listener($directory)->handle(LedgerStatusEvents::changed('cancelled', 'sent'));
    } finally {
        SyncSuppressor::resume();
    }

    expect($directory->written)->toBe([]);
});

test('an event without an invoice is ignored', function () {
    $directory = LedgerStatusEvents::directory();

    LedgerStatusEvents::listener($directory)->handle((object) ['previousStatus' => 'sent']);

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
    $directory = LedgerStatusEvents::directory();
    $container->instance(FlagInvoiceListener::class, LedgerStatusEvents::listener($directory));
    $events = new Dispatcher($container);

    try {
        QuickbooksServiceProvider::listenToLedger($events);
        $events->dispatch(
            'Fleetbase\\Ledger\\Events\\InvoiceStatusChanged',
            [LedgerStatusEvents::changed('cancelled', 'sent')]
        );
    } finally {
        $container->forgetInstance(FlagInvoiceListener::class);
    }

    expect($directory->written)->toHaveCount(1);
});
