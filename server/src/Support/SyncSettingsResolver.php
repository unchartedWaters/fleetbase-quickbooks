<?php

namespace Fleetbase\Quickbooks\Support;

class SyncSettingsResolver
{
    public const DEFAULT_PRIMARY = 'quickbooks';

    public const DEFAULT_TAX_SOURCE = 'quickbooks';

    /**
     * Config defaults, then the global template row, then the organization row,
     * per field. An organization with its own complete copy sets every field; a null or
     * empty field (only in rows from older builds) falls back to the template.
     *
     * @param array<string, mixed> $company
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $defaults
     *
     * @return array<string, mixed>
     */
    public function resolve(array $company, array $admin, array $defaults): array
    {
        unset($admin['override'], $admin['sources'], $company['override'], $company['sources'], $company[SettingsKeys::ORGANIZATION_MARKER]);
        foreach ($company as $field => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $admin[$field] = $value;
        }

        $interval = $this->pickInt('interval_minutes', $admin, (int) ($defaults['interval_minutes'] ?? 5), 1);
        $periodic = $this->pickInt('periodic_interval_hours', $admin, (int) ($defaults['periodic_interval_hours'] ?? 24), 1);
        $batch    = $this->pickInt('batch_size', $admin, (int) ($defaults['batch_size'] ?? 100), 1);
        $queue    = $this->pickInt('queue_threshold', $admin, (int) ($defaults['queue_threshold'] ?? 20), 1);
        $retry    = $this->pickInt('retry_limit', $admin, (int) ($defaults['retry_limit'] ?? 5), 1);
        $backoff  = $this->pickInt('default_backoff_seconds', $admin, (int) ($defaults['default_backoff_seconds'] ?? 30), 5);
        $choices  = [
            'customer_conflict'  => $this->pickPrimary('customer_conflict', $admin, $defaults),
            'customer_reference' => $this->pickPrimary('customer_reference', $admin, $defaults),
            'invoice_conflict'   => $this->pickPrimary('invoice_conflict', $admin, $defaults),
            'invoice_reference'  => $this->pickPrimary('invoice_reference', $admin, $defaults),
            'payment_conflict'   => $this->pickPrimary('payment_conflict', $admin, $defaults),
            'payment_reference'  => $this->pickPrimary('payment_reference', $admin, $defaults),
            'wallet_conflict'    => $this->pickPrimary('wallet_conflict', $admin, $defaults),
            'wallet_reference'   => $this->pickPrimary('wallet_reference', $admin, $defaults),
            'customer_direction' => $this->pickDirection('customer_direction', $admin),
            'invoice_direction'  => $this->pickDirection('invoice_direction', $admin),
            'payment_direction'  => $this->pickDirection('payment_direction', $admin),
            'wallet_direction'   => $this->pickDirection('wallet_direction', $admin),
            'customer_enabled'   => $this->pickBool('customer_enabled', $admin, (bool) ($defaults['customer_enabled'] ?? true)),
            'invoice_enabled'    => $this->pickBool('invoice_enabled', $admin, (bool) ($defaults['invoice_enabled'] ?? true)),
            'payment_enabled'    => $this->pickBool('payment_enabled', $admin, (bool) ($defaults['payment_enabled'] ?? true)),
            'wallet_enabled'     => $this->pickBool('wallet_enabled', $admin, (bool) ($defaults['wallet_enabled'] ?? false)),
            'tax_source'         => $this->pickChoice(
                'tax_source',
                $admin,
                (string) ($defaults['tax_source'] ?? self::DEFAULT_TAX_SOURCE),
                [self::DEFAULT_TAX_SOURCE, 'fleetbase']
            ),
        ];

        $resolved = [
            'interval_minutes'        => $interval['value'],
            'periodic_interval_hours' => $periodic['value'],
            'batch_size'              => $batch['value'],
            'queue_threshold'         => $queue['value'],
            'retry_limit'             => $retry['value'],
            'default_backoff_seconds' => $backoff['value'],
            'sources'                 => [
                'interval_minutes'        => $interval['source'],
                'periodic_interval_hours' => $periodic['source'],
                'batch_size'              => $batch['source'],
                'queue_threshold'         => $queue['source'],
                'retry_limit'             => $retry['source'],
                'default_backoff_seconds' => $backoff['source'],
            ],
        ];
        foreach ($choices as $field => $choice) {
            $resolved[$field]            = $choice['value'];
            $resolved['sources'][$field] = $choice['source'];
        }

        return $this->withoutReportWrites($resolved);
    }

    /**
     * @param array<string, mixed> $company
     *
     * @return array{value: bool, source: string}
     */
    private function pickBool(string $field, array $company, bool $default): array
    {
        $value = $this->toBool($company[$field] ?? null);
        if ($value !== null) {
            return ['value' => $value, 'source' => 'admin'];
        }

        return ['value' => $default, 'source' => 'default'];
    }

    private function toBool(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value) === true) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    /**
     * @param array<string, mixed> $company
     *
     * @return array{value: int, source: string}
     */
    private function pickInt(string $field, array $company, int $default, int $minimum): array
    {
        if (isset($company[$field]) === true && $company[$field] !== '') {
            return ['value' => max($minimum, (int) $company[$field]), 'source' => 'admin'];
        }

        return ['value' => max($minimum, $default), 'source' => 'default'];
    }

    /**
     * Primary for one record type: QuickBooks unless the template or config chose otherwise.
     *
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $defaults
     *
     * @return array{value: string, source: string}
     */
    private function pickPrimary(string $field, array $admin, array $defaults): array
    {
        $allowed = ['fleetbase', 'quickbooks'];
        if (str_ends_with($field, '_conflict') === true) {
            $allowed[] = 'report';
        }

        return $this->pickChoice($field, $admin, (string) ($defaults[$field] ?? self::DEFAULT_PRIMARY), $allowed);
    }

    /**
     * @param array<string, mixed> $company
     * @param array<int, string>   $allowed
     *
     * @return array{value: string, source: string}
     */
    private function pickChoice(string $field, array $company, string $default, array $allowed): array
    {
        $value = $company[$field] ?? null;
        if (is_string($value) === true && in_array($value, $allowed, true) === true) {
            return ['value' => $value, 'source' => 'admin'];
        }

        return ['value' => $default, 'source' => 'default'];
    }

    /**
     * Off and a missing direction sync both ways. A false entity enable flag
     * is what keeps that entity out of sync.
     *
     * @param array<string, mixed> $company
     *
     * @return array{value: string, source: string}
     */
    private function pickDirection(string $field, array $company): array
    {
        if (array_key_exists($field, $company) === false) {
            return ['value' => 'both', 'source' => 'default'];
        }

        $value = $company[$field];
        if ($value === 'off' || $value === null || $value === '') {
            return ['value' => 'both', 'source' => 'admin'];
        }
        if (is_string($value) === true && in_array($value, ['both', 'outbound', 'inbound'], true) === true) {
            return ['value' => $value, 'source' => 'admin'];
        }

        return ['value' => 'both', 'source' => 'default'];
    }

    /**
     * A stored report conflict is not fleetbase. Rewriting it made sync push
     * Fleetbase onto QuickBooks. Direction off is the engine's non-writing
     * signal. Enable flags are left as stored.
     *
     * @param array<string, mixed> $resolved
     *
     * @return array<string, mixed>
     */
    private function withoutReportWrites(array $resolved): array
    {
        foreach (['customer', 'invoice', 'payment', 'wallet'] as $entity) {
            if (($resolved[$entity . '_conflict'] ?? null) !== 'report') {
                continue;
            }
            $resolved[$entity . '_direction'] = 'off';
        }

        return $resolved;
    }
}
