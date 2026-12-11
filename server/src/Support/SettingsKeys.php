<?php

namespace Fleetbase\Quickbooks\Support;

class SettingsKeys
{
    /**
     * Marks an organization sync row written by this build. Rows without it (older builds
     * stored organization rows too) are ignored so they cannot override the global defaults.
     */
    public const ORGANIZATION_MARKER = 'scope';

    public const ORGANIZATION_MARKER_VALUE = 'organization';

    /**
     * When syncs start.
     *
     * @var array<int, string>
     */
    public const SCHEDULE_FIELDS = ['interval_minutes', 'periodic_interval_hours'];

    /**
     * How much waiting work one run takes (batch_size) and how many waiting changes start a run
     * before the next scheduled one (queue_threshold).
     *
     * @var array<int, string>
     */
    public const QUEUE_FIELDS = ['batch_size', 'queue_threshold'];

    /**
     * What happens after a change could not be sent.
     *
     * @var array<int, string>
     */
    public const RETRY_FIELDS = ['retry_limit', 'default_backoff_seconds'];

    /**
     * Sync options an organization holds its own copy of. Credentials, the webhook verifier, the
     * environment and the public URLs are global and are never stored on an organization row.
     *
     * @var array<int, string>
     */
    public const SYNC_FIELDS = [
        ...self::SCHEDULE_FIELDS,
        ...self::QUEUE_FIELDS,
        ...self::RETRY_FIELDS,
        'customer_conflict',
        'customer_reference',
        'customer_direction',
        'customer_enabled',
        'invoice_conflict',
        'invoice_reference',
        'invoice_direction',
        'invoice_enabled',
        'payment_conflict',
        'payment_reference',
        'payment_direction',
        'payment_enabled',
        'wallet_conflict',
        'wallet_reference',
        'wallet_direction',
        'wallet_enabled',
        'tax_source',
    ];

    /**
     * Sync fields added after organizations had copies, with the value an older copy keeps: the
     * behaviour from before the field existed, never the template's.
     *
     * @var array<string, string>
     */
    public const LATER_SYNC_FIELDS = [
        'tax_source' => 'quickbooks',
    ];

    public static function companyAuth(string $companyUuid): string
    {
        return 'company.' . $companyUuid . '.quickbooks.auth';
    }

    /**
     * The QuickBooks company (realm) an organization last connected. It outlives a disconnect,
     * so an Operator can reconnect that company but not a different one.
     */
    public static function companyLastRealm(string $companyUuid): string
    {
        return 'company.' . $companyUuid . '.quickbooks.last_realm';
    }

    public static function adminAuth(): string
    {
        return 'system.quickbooks.auth';
    }

    public static function companySync(string $companyUuid): string
    {
        return 'company.' . $companyUuid . '.quickbooks.sync';
    }

    public static function adminSync(): string
    {
        return 'system.quickbooks.sync';
    }
}
