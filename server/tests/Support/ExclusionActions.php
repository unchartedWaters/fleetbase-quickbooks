<?php

namespace Fleetbase\Quickbooks\Tests\Support;

use Fleetbase\Quickbooks\Http\Controllers\CustomerPreferenceController;
use Fleetbase\Quickbooks\Services\CustomerPreferences;
use Fleetbase\Quickbooks\Services\FleetbaseDirectory;
use Fleetbase\Quickbooks\Services\SyncFlagger;
use Fleetbase\Quickbooks\Services\SyncLedger;
use Fleetbase\Quickbooks\Support\Authorizer;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * What the customer preference tests do again and again: build the controller with a set of
 * permissions, post to it, and run a test against the open database as one organization.
 */
class ExclusionActions
{
    /** @var array<int, string> */
    public const ADMIN = ['quickbooks view settings', 'quickbooks update settings'];

    /** @var array<int, string> */
    public const READER = ['quickbooks view settings'];

    /**
     * @param array<int, string> $permissions
     */
    public static function controller(array $permissions): CustomerPreferenceController
    {
        return new CustomerPreferenceController(
            new Authorizer(static fn (string $permission): bool => in_array($permission, $permissions, true)),
            new CustomerPreferences(),
            new FleetbaseDirectory(),
            new SyncFlagger()
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function post(CustomerPreferenceController $controller, array $body): JsonResponse
    {
        return $controller->update(Request::create('/customers', 'POST', $body));
    }

    public static function list(CustomerPreferenceController $controller): JsonResponse
    {
        return $controller->index(Request::create('/customers', 'GET'));
    }

    /**
     * The HTTP status an action ends with: its exception's, or 200.
     */
    public static function status(callable $action): int
    {
        try {
            $action();
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }

        return 200;
    }

    /**
     * Runs the test with the database open, an array cache and a signed-in organization.
     */
    public static function run(callable $test): void
    {
        $restore  = ExclusionDatabase::open();
        $previous = Cache::getFacadeRoot();
        Cache::swap(new Repository(new ArrayStore()));
        session(['company' => 'company-uuid']);
        try {
            $test();
        } finally {
            session(['company' => null]);
            Cache::swap($previous);
            $restore();
        }
    }

    /**
     * Marks a loaded customer as kept out of QuickBooks.
     */
    public static function exclude(SyncLedger $ledger, string $uuid = 'cust-1'): void
    {
        $ledger->customers[$uuid][CustomerPreferences::EXCLUDED_KEY] = true;
    }
}
