<?php

namespace Fleetbase\Quickbooks\Models;

/**
 * How one Fleetbase customer syncs with QuickBooks. A customer without a row syncs as the
 * organization's sync settings say.
 *
 * @property string $company_uuid
 * @property string $customer_uuid
 * @property bool   $excluded
 */
class CustomerPreference extends QuickbooksModel
{
    protected $table = 'quickbooks_customer_preferences';

    /** @var array<string, string> */
    protected $casts = [
        'excluded' => 'boolean',
    ];
}
