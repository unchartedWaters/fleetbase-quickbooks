<?php

use Fleetbase\Quickbooks\Services\FleetbaseDirectory;
use Fleetbase\Quickbooks\Support\ExcludedCustomers;
use Fleetbase\Quickbooks\Tests\Support\ExclusionActions as Actions;
use Fleetbase\Quickbooks\Tests\Support\InvoiceLines;
use Fleetbase\Quickbooks\Tests\Support\PrimaryFixtures as Primary;

/*
 * A customer an organization keeps out of QuickBooks is neither sent nor read: its queued rows
 * are closed, so are those of its invoices, and QuickBooks changes and deletes do not reach it.
 */

test('a queued customer kept out of quickbooks is closed without a call, and the others still sync', function () {
    [$engine, $client] = qbEngine();
    $ledger            = Primary::ledger();
    $ledger->customers = [
        'cust-1' => Primary::customer(['uuid' => 'cust-1', 'name' => 'Kept out']),
        'cust-2' => Primary::customer(['uuid' => 'cust-2', 'name' => 'Synced', 'email' => 'two@example.test']),
    ];
    Actions::exclude($ledger);
    $ledger->pending[] = Primary::pending('customer', 'cust-1');
    $ledger->pending[] = Primary::pending('customer', 'cust-2');

    $engine->runScheduled($ledger, 'company-uuid', Primary::shippedSettings(), time());

    expect($client->creates)->toBe(1)
        ->and($client->customers)->toHaveCount(1)
        ->and(array_column($ledger->pending, 'status', 'local_uuid'))->toBe(['cust-1' => 'done', 'cust-2' => 'done'])
        ->and($ledger->link('company-uuid', 'realm-1', 'customer', 'cust-1'))->toBeNull()
        ->and($ledger->link('company-uuid', 'realm-1', 'customer', 'cust-2'))->not->toBeNull()
        ->and(array_column($ledger->attempts, 'local_uuid'))->toBe(['cust-2']);
});

test('a customer kept out of quickbooks alone in a batch is closed without a call', function () {
    [$engine, $client, $ledger]           = Primary::linkedCustomer('3', '3');
    $ledger->customers['cust-1']['phone'] = '555-9999';
    Actions::exclude($ledger);
    $ledger->pending[] = Primary::pending('customer', 'cust-1');

    $engine->runScheduled($ledger, 'company-uuid', Primary::shippedSettings(), time());

    expect($client->calls)->toBe([])
        ->and($ledger->pending[0]['status'])->toBe('done')
        ->and($ledger->attempts)->toBe([]);
});

test('the invoices of a customer kept out of quickbooks are not sent', function (bool $excluded) {
    [$engine, $client, $ledger] = Primary::linkedInvoice('1', [
        'items'         => [InvoiceLines::tracked('item-1', 'Delivery', 1000, '1')],
        'removed_lines' => [InvoiceLines::removed('item-2', 'Fuel', 500, '2')],
    ], [
        'TotalAmt' => '15.00',
        'Line'     => [InvoiceLines::sales('1', 'Delivery', '10.00'), InvoiceLines::sales('2', 'Fuel', '5.00')],
    ]);
    if ($excluded === true) {
        Actions::exclude($ledger);
    }

    $engine->runScheduled($ledger, 'company-uuid', Primary::shippedSettings(), time());

    expect(in_array('updateInvoice', $client->calls, true))->toBe($excluded === false)
        ->and($ledger->pending[0]['status'])->toBe('done');
})->with(['kept out' => [true], 'not kept out' => [false]]);

test('a quickbooks change to a customer kept out of quickbooks is not copied', function (bool $excluded) {
    [$engine, , $ledger] = Primary::linkedCustomer('3', '5', '555-0000', '555-2222');
    if ($excluded === true) {
        Actions::exclude($ledger);
    }
    $entities = [['entity' => 'Customer', 'id' => 'qbo-customer', 'operation' => 'Update']];

    $engine->acceptRemoteChanges($ledger, 'company-uuid', $entities, Primary::shippedSettings(), time());

    expect($ledger->customers['cust-1']['phone'])->toBe($excluded === true ? '555-0000' : '555-2222')
        ->and($ledger->attempts === [])->toBe($excluded);
})->with(['kept out' => [true], 'not kept out' => [false]]);

test('a quickbooks change to an invoice of a customer kept out of quickbooks is not copied', function (bool $excluded) {
    [$engine, , $ledger] = Primary::linkedInvoice('1', [], ['SyncToken' => '2', 'DueDate' => '2026-10-31']);
    $ledger->pending     = [];
    if ($excluded === true) {
        Actions::exclude($ledger);
    }
    $entities = [['entity' => 'Invoice', 'id' => 'qb-1', 'operation' => 'Update']];

    $engine->acceptRemoteChanges($ledger, 'company-uuid', $entities, Primary::shippedSettings(), time());

    expect($ledger->invoices['inv-1']['due_date'])->toBe($excluded === true ? '2026-09-15' : '2026-10-31');
})->with(['kept out' => [true], 'not kept out' => [false]]);

test('a quickbooks delete keeps a customer kept out of quickbooks, and does not void its invoice', function (
    bool $excluded,
) {
    $memory                      = Primary::ledger();
    $memory->customers['cust-1'] = Primary::customer();
    $memory->invoices['inv-1']   = Primary::invoice();
    $memory->links[]             = Primary::link('customer', 'cust-1', 'qbo-customer', '1');
    $memory->links[]             = Primary::link('invoice', 'inv-1', 'qb-1', '1');
    if ($excluded === true) {
        Actions::exclude($memory);
    }
    $directory         = new FleetbaseDirectory();
    $directory->memory = $memory;

    $directory->releaseRemoteDeletes('company-uuid', [
        ['realm_id' => 'realm-1', 'local_type' => 'customer', 'qbo_id' => 'qbo-customer', 'local_uuid' => 'cust-1'],
        ['realm_id' => 'realm-1', 'local_type' => 'invoice', 'qbo_id' => 'qb-1', 'local_uuid' => 'inv-1'],
    ]);

    expect(isset($memory->customers['cust-1']))->toBe($excluded)
        ->and($memory->invoices['inv-1']['status'])->toBe($excluded === true ? 'sent' : 'void');
})->with(['kept out' => [true], 'not kept out' => [false]]);

test('only a loaded customer, or an invoice of one, can be kept out', function () {
    $ledger                      = Primary::ledger();
    $ledger->customers['cust-1'] = Primary::customer();
    $ledger->customers['cust-2'] = Primary::customer(['uuid' => 'cust-2']);
    $ledger->invoices['inv-1']   = Primary::invoice(['customer_uuid' => 'cust-1']);
    $ledger->invoices['inv-2']   = Primary::invoice(['uuid' => 'inv-2', 'customer_uuid' => 'cust-2']);
    Actions::exclude($ledger);

    expect(ExcludedCustomers::row($ledger, ['local_type' => 'customer', 'local_uuid' => 'cust-1']))->toBeTrue()
        ->and(ExcludedCustomers::row($ledger, ['local_type' => 'invoice', 'local_uuid' => 'inv-1']))->toBeTrue()
        ->and(ExcludedCustomers::row($ledger, ['local_type' => 'customer', 'local_uuid' => 'cust-2']))->toBeFalse()
        ->and(ExcludedCustomers::row($ledger, ['local_type' => 'invoice', 'local_uuid' => 'inv-2']))->toBeFalse()
        ->and(ExcludedCustomers::row($ledger, ['local_type' => 'invoice', 'local_uuid' => 'unloaded']))->toBeFalse()
        ->and(ExcludedCustomers::row($ledger, ['local_type' => 'wallet', 'local_uuid' => 'cust-1']))->toBeFalse();
});
