<?php

use Fleetbase\Quickbooks\Auth\Schemas\Quickbooks;
use Fleetbase\Quickbooks\Jobs\ImportCustomers;
use Fleetbase\Quickbooks\Services\CustomerImporter;
use Fleetbase\Quickbooks\Services\CustomerPreferences;
use Fleetbase\Quickbooks\Services\FleetbaseDirectory;
use Fleetbase\Quickbooks\Tests\Support\ExclusionActions as Actions;
use Fleetbase\Quickbooks\Tests\Support\ExclusionDatabase as Setup;
use Fleetbase\Quickbooks\Tests\Support\FakeQuickBooks;
use Fleetbase\Quickbooks\Tests\Support\ImportDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/*
 * Customers an organization keeps out of QuickBooks, against a database: the flag the directory puts
 * on a loaded customer, the import, QuickBooks deletes, and the list and switch the console uses.
 */

test('the directory marks only the customers this organization keeps out of QuickBooks', function () {
    Actions::run(function () {
        ImportDatabase::connection();
        ImportDatabase::contact('cust-a', 'Ada');
        ImportDatabase::contact('cust-b', 'Bea');
        ImportDatabase::contact('cust-c', 'Cy', ['company_uuid' => 'company-2']);
        Setup::exclude('cust-a');
        Setup::exclude('cust-b', 'company-uuid', false);
        // The same uuid is another organization's preference: it never reaches this one.
        Setup::exclude('cust-b', 'company-2');

        $block = (new FleetbaseDirectory())->loadCustomerBlock('company-uuid', ['cust-a', 'cust-b']);

        expect($block['ledger']->customers['cust-a'][CustomerPreferences::EXCLUDED_KEY] ?? false)->toBeTrue()
            ->and(array_key_exists(CustomerPreferences::EXCLUDED_KEY, $block['ledger']->customers['cust-b']))
            ->toBeFalse();
    });
});

test('an import neither links nor copies a quickbooks customer that is a customer kept out of quickbooks', function () {
    Actions::run(function () {
        ImportDatabase::connection();
        ImportDatabase::contact('cust-a', 'Harbor West');
        ImportDatabase::contact('cust-b', 'Dock East', ['email' => 'east@example.test']);
        Setup::exclude('cust-a');
        $client                = new FakeQuickBooks();
        $client->customerPages = [1 => [
            remoteCustomer('58', 'Harbor West', null, null),
            remoteCustomer('59', 'Dock East', 'east@example.test', null),
            remoteCustomer('60', 'Pier North', null, null),
        ]];

        (new ImportCustomers('company-uuid'))->handle(new CustomerImporter($client), new FleetbaseDirectory());

        expect(DB::table('contacts')->count())->toBe(3)
            ->and(ImportDatabase::linkedTo('58'))->toBe([])
            ->and(ImportDatabase::linkedTo('59'))->toBe(['cust-b'])
            ->and(ImportDatabase::linkedTo('60'))->toHaveCount(1);
    });
});

test('a quickbooks delete drops its links but keeps a customer kept out of quickbooks, and its invoices', function () {
    Actions::run(function () {
        ImportDatabase::connection();
        ImportDatabase::contact('cust-a', 'Ada');
        ImportDatabase::contact('cust-b', 'Bea');
        ImportDatabase::link('link-cust-a', 'cust-a', '1');
        ImportDatabase::link('link-cust-b', 'cust-b', '2');
        Setup::invoice('inv-a', 'cust-a');
        Setup::invoice('inv-b', 'cust-b');
        Setup::exclude('cust-a');

        (new FleetbaseDirectory())->releaseRemoteDeletes('company-uuid', [
            ['realm_id' => 'realm-1', 'local_type' => 'customer', 'qbo_id' => '1', 'local_uuid' => 'cust-a'],
            ['realm_id' => 'realm-1', 'local_type' => 'customer', 'qbo_id' => '2', 'local_uuid' => 'cust-b'],
            ['realm_id' => 'realm-1', 'local_type' => 'invoice', 'qbo_id' => '10', 'local_uuid' => 'inv-a'],
            ['realm_id' => 'realm-1', 'local_type' => 'invoice', 'qbo_id' => '11', 'local_uuid' => 'inv-b'],
        ]);

        $deleted = DB::table('contacts')->whereNotNull('deleted_at')->pluck('uuid')->all();
        $status  = DB::table('ledger_invoices')->pluck('status', 'uuid')->all();

        expect($deleted)->toBe(['cust-b'])
            ->and($status)->toBe(['inv-a' => 'sent', 'inv-b' => 'void'])
            ->and(DB::table('quickbooks_links')->count())->toBe(0);
    });
});

test('customers are found by name or email inside the organization, and the kept-out ones are listed', function () {
    Actions::run(function () {
        ImportDatabase::contact('cust-a', 'Acme Freight', ['email' => 'ap@acme.test']);
        ImportDatabase::contact('cust-b', 'Bea Logistics');
        ImportDatabase::contact('cust-c', 'Acme Elsewhere', ['company_uuid' => 'company-2']);
        ImportDatabase::contact('vendor', 'Acme Vendor', ['type' => 'vendor']);
        Setup::exclude('cust-b');
        $preferences = new CustomerPreferences();

        expect($preferences->listing('company-uuid', ''))->toBe([
            ['uuid' => 'cust-b', 'name' => 'Bea Logistics', 'email' => '', 'excluded' => true],
        ])
            ->and(array_column($preferences->listing('company-uuid', 'acme'), 'uuid'))->toBe(['cust-a'])
            ->and(array_column($preferences->listing('company-uuid', 'AP@ACME'), 'uuid'))->toBe(['cust-a'])
            ->and($preferences->listing('company-uuid', 'acme')[0]['excluded'])->toBeFalse()
            ->and(array_column($preferences->listing('company-uuid', 'log'), 'excluded'))->toBe([true])
            ->and($preferences->listing('company-uuid', 'nothing like this'))->toBe([])
            ->and($preferences->excludedUuids('company-uuid'))->toBe(['cust-b'])
            ->and($preferences->excludedUuids('company-2'))->toBe([]);
    });
});

test('an administrator keeps a customer out of QuickBooks and lets it back in', function () {
    Actions::run(function () {
        ImportDatabase::contact('cust-a', 'Ada');
        $controller = Actions::controller(Actions::ADMIN);

        $out = Actions::post($controller, ['customer' => 'cust-a', 'excluded' => true]);
        $row = DB::table('quickbooks_customer_preferences')->first();
        expect($out->getData(true))->toBe(['customer' => ['uuid' => 'cust-a', 'excluded' => true]])
            ->and((bool) $row->excluded)->toBeTrue()
            ->and($row->company_uuid)->toBe('company-uuid');

        $list = Actions::list($controller)->getData(true);
        expect($list['customers'])->toHaveCount(1)
            ->and($list['can_edit'])->toBeTrue();

        Actions::post($controller, ['customer' => 'cust-a', 'excluded' => 'false']);
        expect(DB::table('quickbooks_customer_preferences')->count())->toBe(1)
            ->and((bool) DB::table('quickbooks_customer_preferences')->value('excluded'))->toBeFalse()
            ->and(Actions::list($controller)->getData(true)['customers'])->toBe([]);
    });
});

test('a customer let back in is queued with its sent invoices, and keeping one out queues nothing', function () {
    Actions::run(function () {
        ImportDatabase::connection();
        ImportDatabase::contact('cust-a', 'Ada');
        ImportDatabase::contact('cust-b', 'Bea');
        Setup::invoice('inv-sent', 'cust-a');
        Setup::invoice('inv-draft', 'cust-a', 'draft');
        Setup::invoice('inv-other', 'cust-b');
        $controller = Actions::controller(Actions::ADMIN);

        Actions::post($controller, ['customer' => 'cust-a', 'excluded' => true]);
        expect(DB::table('quickbooks_pending_syncs')->count())->toBe(0);

        Actions::post($controller, ['customer' => 'cust-a', 'excluded' => false]);
        expect(Setup::queued('customer'))->toBe(['cust-a' => 'pending'])
            ->and(Setup::queued('invoice'))->toBe(['inv-sent' => 'pending']);
    });
});

test('a reader sees the list but cannot change it, and a stranger sees nothing', function () {
    Actions::run(function () {
        ImportDatabase::contact('cust-a', 'Ada');
        $reader = Actions::controller(Actions::READER);

        $attempt = fn () => Actions::post($reader, ['customer' => 'cust-a', 'excluded' => true]);
        expect(Actions::status($attempt))->toBe(403)
            ->and(DB::table('quickbooks_customer_preferences')->count())->toBe(0)
            ->and(Actions::list($reader)->getData(true)['can_edit'])->toBeFalse()
            ->and(Actions::status(fn () => Actions::list(Actions::controller([]))))->toBe(403);
    });
});

test('only the signed-in organization and its own customers can be changed', function () {
    Actions::run(function () {
        ImportDatabase::contact('cust-a', 'Ada');
        ImportDatabase::contact('cust-c', 'Cy', ['company_uuid' => 'company-2']);
        $controller = Actions::controller(Actions::ADMIN);

        $foreign = Actions::post($controller, ['customer' => 'cust-c', 'excluded' => true]);
        $missing = Actions::post($controller, ['customer' => 'nobody', 'excluded' => true]);
        $invalid = Actions::post($controller, ['customer' => 'cust-a']);
        $other   = fn () => $controller->update(Request::create('/customers', 'POST', [
            'customer'     => 'cust-a',
            'excluded'     => true,
            'company_uuid' => 'company-2',
        ]));

        expect($foreign->getStatusCode())->toBe(404)
            ->and($missing->getStatusCode())->toBe(404)
            ->and($invalid->getStatusCode())->toBe(422)
            ->and(Actions::status($other))->toBe(403)
            ->and(DB::table('quickbooks_customer_preferences')->count())->toBe(0);
    });
});

test('changing the preference of a customer is a settings permission an operator does not hold', function () {
    $granted = [];
    foreach ((new Quickbooks())->policies as $policy) {
        $granted[$policy['name']] = $policy['permissions'];
    }

    expect($granted['QuickbooksAdministrator'])->toContain('quickbooks * settings')
        ->and($granted['QuickbooksOperator'])->toContain('quickbooks view settings')
        ->and($granted['QuickbooksOperator'])->not->toContain('quickbooks update settings')
        ->and($granted['QuickbooksOperator'])->not->toContain('quickbooks * settings');
});
