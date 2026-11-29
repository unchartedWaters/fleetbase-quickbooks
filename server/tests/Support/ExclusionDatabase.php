<?php

namespace Fleetbase\Quickbooks\Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * The import database plus the pending-queue columns a real write needs and Ledger invoices that
 * belong to a customer: what customers kept out of QuickBooks touch.
 */
class ExclusionDatabase
{
    /**
     * @return callable restores the previous configuration
     */
    public static function open(): callable
    {
        $restore = ImportDatabase::open();
        $schema  = DB::connection('sqlite')->getSchemaBuilder();
        $schema->drop('quickbooks_pending_syncs');
        $schema->create('quickbooks_pending_syncs', function (Blueprint $table): void {
            $table->char('uuid', 36)->primary();
            $table->char('company_uuid', 36);
            $table->string('local_type');
            $table->char('local_uuid', 36);
            $table->string('reason')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('claimed_until')->nullable();
            $table->string('claimed_by', 64)->nullable();
            $table->unsignedTinyInteger('priority')->default(0);
            $table->timestamps();
        });
        $schema->create('ledger_invoices', function (Blueprint $table): void {
            $table->char('uuid', 36)->primary();
            $table->char('company_uuid', 36)->nullable();
            $table->char('customer_uuid', 36)->nullable();
            $table->string('status')->nullable();
            $table->text('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        $schema->create('ledger_invoice_items', function (Blueprint $table): void {
            $table->char('uuid', 36)->primary();
            $table->char('invoice_uuid', 36)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        return $restore;
    }

    public static function invoice(string $uuid, string $customerUuid, string $status = 'sent'): void
    {
        DB::table('ledger_invoices')->insert([
            'uuid'          => $uuid,
            'company_uuid'  => 'company-uuid',
            'customer_uuid' => $customerUuid,
            'status'        => $status,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    public static function exclude(
        string $customerUuid,
        string $companyUuid = 'company-uuid',
        bool $excluded = true,
    ): void {
        DB::table('quickbooks_customer_preferences')->insert([
            'uuid'          => 'pref-' . $companyUuid . '-' . $customerUuid,
            'company_uuid'  => $companyUuid,
            'customer_uuid' => $customerUuid,
            'excluded'      => $excluded,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    /**
     * @return array<string, string> local uuid => status of the queue rows of one type
     */
    public static function queued(string $type): array
    {
        return DB::table('quickbooks_pending_syncs')->where('local_type', $type)->orderBy('local_uuid')
            ->pluck('status', 'local_uuid')->map(static fn (mixed $status): string => (string) $status)->all();
    }
}
