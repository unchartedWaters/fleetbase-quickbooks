<?php

namespace Fleetbase\Quickbooks\Services;

use Fleetbase\Quickbooks\Models\CustomerPreference;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Per-customer sync preferences. Today that is one: a customer an organization keeps out of
 * QuickBooks. The sync reads it as a flag on each customer it loads (EXCLUDED_KEY), so the engine
 * itself never queries this table.
 */
class CustomerPreferences
{
    /** The key of a loaded customer row that marks the customer as kept out of QuickBooks. */
    public const EXCLUDED_KEY = 'quickbooks_excluded';

    private const CUSTOMER = 'Fleetbase\\FleetOps\\Models\\Customer';

    private const INVOICE = 'Fleetbase\\Ledger\\Models\\Invoice';

    /**
     * The customers among $uuids that this organization keeps out of QuickBooks, as keys.
     *
     * @param array<int, string> $uuids
     *
     * @return array<string, true>
     */
    public function excludedAmong(string $companyUuid, array $uuids): array
    {
        if ($companyUuid === '' || $uuids === []) {
            return [];
        }

        $found = CustomerPreference::query()
            ->where('company_uuid', $companyUuid)
            ->where('excluded', true)
            ->whereIn('customer_uuid', array_values(array_unique($uuids)))
            ->pluck('customer_uuid');

        return array_fill_keys(self::strings($found->all()), true);
    }

    /**
     * Every customer this organization keeps out of QuickBooks.
     *
     * @return array<int, string>
     */
    public function excludedUuids(string $companyUuid): array
    {
        if ($companyUuid === '') {
            return [];
        }

        return self::strings(CustomerPreference::query()
            ->where('company_uuid', $companyUuid)
            ->where('excluded', true)
            ->pluck('customer_uuid')
            ->all());
    }

    /**
     * The customer rows, keyed by uuid, with the mark on those this organization keeps out of QuickBooks.
     *
     * @param array<string, array<string, mixed>> $rows
     *
     * @return array<string, array<string, mixed>>
     */
    public function marked(array $rows, string $companyUuid): array
    {
        foreach (array_keys($this->excludedAmong($companyUuid, self::strings(array_keys($rows)))) as $uuid) {
            $rows[(string) $uuid][self::EXCLUDED_KEY] = true;
        }

        return $rows;
    }

    /**
     * Keeps a customer out of QuickBooks, or lets it sync again. The caller has checked that the
     * customer belongs to the organization.
     */
    public function set(string $companyUuid, string $customerUuid, bool $excluded): void
    {
        CustomerPreference::query()->updateOrCreate(
            ['company_uuid' => $companyUuid, 'customer_uuid' => $customerUuid],
            ['excluded' => $excluded]
        );
    }

    /**
     * Whether the organization has this customer (a deleted one is not found).
     */
    public function customerExists(string $companyUuid, string $customerUuid): bool
    {
        $class = self::CUSTOMER;

        if (class_exists($class) === false) {
            return false;
        }

        return $class::query()
            ->where('company_uuid', $companyUuid)
            ->where('type', 'customer')
            ->where('uuid', $customerUuid)
            ->exists();
    }

    /**
     * The organization's customers for the console: the ones kept out of QuickBooks, or, for a search text,
     * the customers whose name or email contains it.
     *
     * @return array<int, array{uuid: string, name: string, email: string, excluded: bool}>
     */
    public function listing(string $companyUuid, string $search, int $limit = 20): array
    {
        $class = self::CUSTOMER;
        if ($companyUuid === '' || class_exists($class) === false) {
            return [];
        }

        $query = $class::query()->where('company_uuid', $companyUuid)->where('type', 'customer');
        $text  = trim($search);
        if ($text === '') {
            $excluded = $this->excludedUuids($companyUuid);
            $query->whereIn('uuid', $excluded === [] ? [''] : $excluded);
        } else {
            $like = '%' . addcslashes($text, '\\%_') . '%';
            $query->where(static function ($match) use ($like): void {
                $match->where('name', 'like', $like)->orWhere('email', 'like', $like);
            });
        }

        $customers = $query->orderBy('name')->limit(max(1, $limit))->get(['uuid', 'name', 'email']);
        $uuids     = array_map(static fn ($customer): string => (string) $customer->uuid, $customers->all());
        $kept      = $this->excludedAmong($companyUuid, $uuids);
        $rows      = [];
        foreach ($customers as $customer) {
            $rows[] = [
                'uuid'     => (string) $customer->uuid,
                'name'     => (string) $customer->name,
                'email'    => (string) $customer->email,
                'excluded' => isset($kept[(string) $customer->uuid]),
            ];
        }

        return $rows;
    }

    /**
     * The uuids among $invoiceUuids of invoices billed to one of $customerUuids, as keys. A deleted
     * invoice counts too.
     *
     * @param array<int, string> $customerUuids
     * @param array<int, string> $invoiceUuids
     *
     * @return array<string, true>
     */
    public function invoicesOf(string $companyUuid, array $customerUuids, array $invoiceUuids): array
    {
        $class = self::INVOICE;
        if ($customerUuids === [] || $invoiceUuids === [] || class_exists($class) === false) {
            return [];
        }

        $found = $class::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('company_uuid', $companyUuid)
            ->whereIn('customer_uuid', $customerUuids)
            ->whereIn('uuid', array_values(array_unique($invoiceUuids)))
            ->pluck('uuid');

        return array_fill_keys(self::strings($found->all()), true);
    }

    /**
     * @param array<int|string, mixed> $values
     *
     * @return array<int, string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_map(static fn (mixed $value): string => (string) $value, $values));
    }
}
