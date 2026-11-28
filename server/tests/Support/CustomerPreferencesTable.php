<?php

namespace Fleetbase\Quickbooks\Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/**
 * The customer preferences table the sync reads while it loads customers, in a test database.
 */
class CustomerPreferencesTable
{
    public static function ensure(Builder $schema): void
    {
        if ($schema->hasTable('quickbooks_customer_preferences') === true) {
            return;
        }

        $schema->create('quickbooks_customer_preferences', function (Blueprint $table): void {
            $table->char('uuid', 36)->primary();
            $table->char('company_uuid', 36);
            $table->char('customer_uuid', 36);
            $table->boolean('excluded')->default(false);
            $table->timestamps();
            $table->unique(['company_uuid', 'customer_uuid']);
        });
    }
}
