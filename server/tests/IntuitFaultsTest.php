<?php

use Fleetbase\Quickbooks\Services\QuickBooksClient;
use Fleetbase\Quickbooks\Support\IntuitFaults;
use Fleetbase\Quickbooks\Support\QuickBooksException;
use Fleetbase\Quickbooks\Support\Translation;
use Illuminate\Support\Facades\Http;

test('the multicurrency refusal is explained with where to fix it and keeps the original detail', function () {
    $multiCurrency = 'Business Validation Error: Multi Currency should be enabled to perform this operation.';
    $stored        = IntuitFaults::encode(400, $multiCurrency, '6000');
    $shown         = (string) Translation::render($stored, 'en-us');

    expect($shown)->toContain('Multicurrency')
        ->and($shown)->toContain('home currency')
        ->and($shown)->not->toContain('Business Validation Error')
        ->and($shown)->not->toContain('400')
        ->and(json_decode($stored, true)['params']['detail'])->toBe($multiCurrency);
});

test('known Intuit faults read as a plain action', function (string $code, string $detail, string $expected) {
    $shown = (string) Translation::render(IntuitFaults::encode(400, $detail, $code), 'en-us');

    expect($shown)->toContain($expected)
        ->and($shown)->not->toContain($detail)
        ->and($shown)->not->toMatch('/status \d{3}|Fault|Error:/');
})->with([
    'duplicate name'     => ['6240', 'The name supplied already exists.', 'already has another record with this name'],
    'duplicate number'   => ['6140', 'Duplicate Document Number Error', 'already has an invoice with this number'],
    'open balance'       => ['6220', 'Business Validation Error: inactive with balance', 'open balance'],
    'too long'           => ['2050', 'String length is not supported', 'longer than QuickBooks accepts'],
    'invalid property'   => ['2010', 'Request has invalid or unsupported property', 'did not accept one of the values'],
    'invalid reference'  => ['2500', 'Invalid Reference Id', 'no longer exists or is inactive'],
    'inactive or gone'   => ['610', 'Object Not Found : something is inactive.', 'inactive or gone'],
    'changed meanwhile'  => ['5010', 'Stale Object Error', 'changed in QuickBooks while'],
    'books are closed'   => ['6000', 'Error: the date is prior to the books closing date', 'closed the books'],
]);

test('an Intuit fault Fleetbase has no explanation for says so plainly and shows what Intuit said', function () {
    $detail = 'Business Validation Error: Something nobody mapped.';
    $shown  = (string) Translation::render(IntuitFaults::encode(400, $detail, '6000'), 'en-us');

    expect($shown)->toBe('QuickBooks did not accept this change. QuickBooks said: ' . $detail);
});

test('a failure with no Intuit detail reads by meaning, not HTTP status', function (int $status, string $text) {
    $shown = (string) Translation::render(IntuitFaults::encode($status), 'en-us');

    expect($shown)->toContain($text)
        ->and($shown)->not->toContain((string) $status);
})->with([
    'server error'    => [500, 'problem on its side'],
    'bad gateway'     => [502, 'problem on its side'],
    'forbidden'       => [403, 'does not allow'],
    'not found'       => [404, 'inactive or gone'],
    'rate limit'      => [429, 'asked Fleetbase to wait'],
    'refused sign-in' => [401, 'Connect to QuickBooks again'],
    'anything else'   => [418, 'could not process this request'],
]);

test('a failed request carries the explanation and keeps Intuit detail and code on the stored text', function () {
    $multiCurrency = 'Business Validation Error: Multi Currency should be enabled to perform this operation.';
    $error         = ['Message' => 'Business Validation Error', 'Detail' => $multiCurrency, 'code' => '6000'];
    Http::fake(fn () => Http::response(['Fault' => ['Error' => [$error], 'type' => 'ValidationFault']], 400));

    try {
        (new QuickBooksClient())->createAccount(clientConnection(), ['Name' => 'Operating Wallet']);
        expect(false)->toBeTrue();
    } catch (QuickBooksException $exception) {
        $stored = json_decode($exception->getMessage(), true);

        expect($exception->status)->toBe(400)
            ->and($exception->faultCode)->toBe('6000')
            ->and((string) qbText($exception->getMessage()))->toContain('Multicurrency')
            ->and($stored['params']['detail'])->toBe($multiCurrency)
            ->and($stored['params']['code'])->toBe('6000');
    }
});

test('a server failure with no detail does not show its status code', function () {
    Http::fake(fn () => Http::response('', 503));

    try {
        (new QuickBooksClient())->createAccount(clientConnection(), ['Name' => 'Operating Wallet']);
        expect(false)->toBeTrue();
    } catch (QuickBooksException $exception) {
        expect($exception->status)->toBe(503)
            ->and((string) qbText($exception->getMessage()))->toContain('problem on its side')
            ->and((string) qbText($exception->getMessage()))->not->toContain('503');
    }
});

test('a refused item inside a batch is explained the same way and keeps its code', function () {
    $multiCurrency = 'Business Validation Error: Multi Currency should be enabled to perform this operation.';
    Http::fake(fn () => Http::response(['BatchItemResponse' => [
        ['bId' => 'a', 'Fault' => ['Error' => [['Detail' => $multiCurrency, 'code' => '6000']]]],
        ['bId' => 'b', 'Fault' => ['Error' => [['Detail' => '  ', 'Message' => 'ignored']]]],
    ]], 200));

    $results = (new QuickBooksClient())->batch(clientConnection(), [
        ['bId' => 'a', 'operation' => 'create', 'entity' => 'Account', 'payload' => ['Name' => 'A']],
        ['bId' => 'b', 'operation' => 'create', 'entity' => 'Account', 'payload' => ['Name' => 'B']],
    ]);

    expect(Translation::isMessage($results['a']['error']))->toBeTrue()
        ->and((string) qbText($results['a']['error']))->toContain('Multicurrency')
        ->and($results['a']['code'])->toBe('6000')
        ->and((string) qbText($results['b']['error']))->toContain('did not accept this change and gave no reason');
});

test('every Intuit explanation is a translation key and none leaks raw HTTP or Intuit wording', function () {
    $keys = array_filter(
        qbTranslationKeys(),
        static fn (string $key): bool => str_starts_with($key, 'quickbooks.messages.fault.'),
        ARRAY_FILTER_USE_KEY
    );

    expect($keys)->not->toBeEmpty();
    foreach ($keys as $key => $text) {
        expect($text)->not->toMatch('/\bstatus\s+\d|\bHTTP\b|Business Validation|Fault\b/i', $key);
    }
});

test('a linked wallet whose currency would change to a foreign one is not sent', function () {
    [$engine, $client]          = qbEngine();
    $ledger                     = engineLedger();
    $ledger->wallets['wal-1']   = engineWallet('wal-1', ['currency' => 'EUR']);
    $client->accounts['acct-1'] = [
        'Id'          => 'acct-1',
        'SyncToken'   => '0',
        'Name'        => 'Operating',
        'Description' => 'Float',
        'Active'      => true,
        'CurrencyRef' => ['value' => 'USD'],
    ];
    $ledger->links[]            = engineLink('wallet', 'wal-1', 'acct-1');
    $ledger->pending[]          = enginePending('wallet', 'wal-1');

    $batch = $engine->runScheduled($ledger, 'company-uuid', qbSettings(['interval_minutes' => 1]), time());

    expect($batch->failed)->toBe(1)
        ->and(qbText($ledger->attempts[0]['error']))
        ->toContain('Wallet currency EUR does not match the QuickBooks home currency USD')
        ->and($client->calls)->not->toContain('updateAccount');
});

test('a linked wallet already in its account currency is still sent for a description change', function () {
    [$engine, $client]          = qbEngine();
    $ledger                     = engineLedger();
    $ledger->wallets['wal-1']   = engineWallet('wal-1', ['currency' => 'EUR', 'description' => 'New']);
    $client->accounts['acct-1'] = [
        'Id'          => 'acct-1',
        'SyncToken'   => '0',
        'Name'        => 'Operating',
        'Description' => 'Float',
        'Active'      => true,
        'CurrencyRef' => ['value' => 'EUR'],
    ];
    $ledger->links[]            = engineLink('wallet', 'wal-1', 'acct-1');
    $ledger->pending[]          = enginePending('wallet', 'wal-1');

    $batch = $engine->runScheduled($ledger, 'company-uuid', qbSettings(['interval_minutes' => 1]), time());

    expect($batch->failed)->toBe(0)
        ->and($client->calls)->toContain('updateAccount');
});

test('a new foreign currency wallet under QuickBooks Primary is made without a currency', function () {
    [$engine, $client]        = qbEngine();
    $ledger                   = engineLedger();
    $ledger->wallets['wal-1'] = engineWallet('wal-1', ['currency' => 'EUR']);
    $ledger->pending[]        = enginePending('wallet', 'wal-1');
    $settings                 = qbSettings(['interval_minutes' => 1, 'wallet_reference' => 'quickbooks']);

    $batch = $engine->runScheduled($ledger, 'company-uuid', $settings, time());

    expect($batch->failed)->toBe(0)
        ->and($client->accounts)->toHaveCount(1)
        ->and(array_key_exists('CurrencyRef', array_values($client->accounts)[0]))->toBeFalse();
});

test('a new foreign currency wallet under QuickBooks Primary keeps its currency with Multicurrency on', function () {
    [$engine, $client]        = qbEngine();
    $client->multiCurrency    = true;
    $ledger                   = engineLedger();
    $ledger->wallets['wal-1'] = engineWallet('wal-1', ['currency' => 'EUR']);
    $ledger->pending[]        = enginePending('wallet', 'wal-1');
    $settings                 = qbSettings(['interval_minutes' => 1, 'wallet_reference' => 'quickbooks']);

    $batch = $engine->runScheduled($ledger, 'company-uuid', $settings, time());

    expect($batch->failed)->toBe(0)
        ->and(array_values($client->accounts)[0]['CurrencyRef']['value'])->toBe('EUR');
});
