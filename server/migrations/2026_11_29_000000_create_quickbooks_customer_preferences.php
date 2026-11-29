<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('quickbooks_customer_preferences') === false) {
            Schema::create('quickbooks_customer_preferences', function (Blueprint $table) {
                $table->char('uuid', 36)->primary();
                $table->char('company_uuid', 36);
                $table->char('customer_uuid', 36);
                // One row per customer. Excluded customers are neither sent to nor read from QuickBooks.
                $table->boolean('excluded')->default(false);
                $table->timestamps();
                $table->unique(['company_uuid', 'customer_uuid'], 'quickbooks_customer_preferences_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quickbooks_customer_preferences');
    }
};
