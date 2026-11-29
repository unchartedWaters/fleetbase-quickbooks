<?php

namespace Fleetbase\Quickbooks\Http\Controllers;

use Fleetbase\Quickbooks\Services\CustomerPreferences;
use Fleetbase\Quickbooks\Services\FleetbaseDirectory;
use Fleetbase\Quickbooks\Services\SyncFlagger;
use Fleetbase\Quickbooks\Services\SyncLedger;
use Fleetbase\Quickbooks\Support\Authorizer;
use Fleetbase\Quickbooks\Support\Translation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Which customers an organization keeps out of QuickBooks. The organization is always the signed-in one.
 */
class CustomerPreferenceController extends QuickbooksController
{
    private const SEARCH_LIMIT = 20;

    private const SEARCH_MAX_LENGTH = 100;

    private const INVOICE = 'Fleetbase\\Ledger\\Models\\Invoice';

    public function __construct(
        Authorizer $authorizer,
        private CustomerPreferences $preferences,
        private FleetbaseDirectory $directory,
        private SyncFlagger $flagger,
    ) {
        parent::__construct($authorizer);
    }

    /**
     * Without a search text, the customers kept out of QuickBooks. With one, the customers it matches.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeQuickbooks('quickbooks view settings', $request);

        $companyUuid = $this->companyUuid($request);
        $query       = $request->query('query', '');
        $search      = is_string($query) === true ? mb_substr(trim($query), 0, self::SEARCH_MAX_LENGTH) : '';

        return response()->json([
            'customers' => $this->preferences->listing($companyUuid, $search, self::SEARCH_LIMIT),
            'can_edit'  => $this->authorizer->can('quickbooks update settings', $request),
        ]);
    }

    /**
     * Keeps one customer out of QuickBooks, or lets it sync again.
     */
    public function update(Request $request): JsonResponse
    {
        $this->authorizeQuickbooks('quickbooks update settings', $request);

        $companyUuid = $this->companyUuid($request);
        $customer    = $request->input('customer');
        $flag        = $request->input('excluded');
        $excluded    = filter_var($flag, FILTER_VALIDATE_BOOLEAN);
        // filter_var() reads a missing or unknown value as false, which would let a customer back in by mistake.
        $known = in_array($flag, [true, false, 1, 0, '1', '0', 'true', 'false'], true);
        if (is_string($customer) === false || $customer === '' || $known === false) {
            $message = Translation::get('quickbooks.messages.customer-preference-invalid');

            return response()->json(['message' => $message], 422);
        }
        // Another organization's customer is reported as missing, the same as one that does not exist.
        if ($this->preferences->customerExists($companyUuid, $customer) === false) {
            return response()->json(['message' => Translation::get('quickbooks.messages.customer-not-found')], 404);
        }

        $this->preferences->set($companyUuid, $customer, $excluded);
        if ($excluded === false) {
            $this->requeue($companyUuid, $customer);
        }

        return response()->json(['customer' => ['uuid' => $customer, 'excluded' => $excluded]]);
    }

    /**
     * A customer let back in is queued with its invoices, so what changed while it was out
     * reaches QuickBooks on the next run instead of the next daily pass.
     */
    private function requeue(string $companyUuid, string $customerUuid): void
    {
        $this->directory->flag(function (SyncLedger $ledger) use ($companyUuid, $customerUuid): void {
            $this->flagger->fromCustomerEvent($ledger, (object) [
                'company_uuid' => $companyUuid,
                'uuid'         => $customerUuid,
                'type'         => 'customer',
            ]);
        }, $companyUuid);

        $class = self::INVOICE;
        if (class_exists($class) === false) {
            return;
        }
        $class::query()
            ->withOnly([])
            ->where('company_uuid', $companyUuid)
            ->where('customer_uuid', $customerUuid)
            ->select(['uuid', 'company_uuid', 'status'])
            ->chunkById(200, function ($invoices) use ($companyUuid): void {
                $this->directory->flag(function (SyncLedger $ledger) use ($invoices): void {
                    foreach ($invoices as $invoice) {
                        $this->flagger->fromInvoiceEvent($ledger, $invoice, 'invoice');
                    }
                }, $companyUuid);
            }, 'uuid');
    }
}
