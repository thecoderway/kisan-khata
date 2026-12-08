<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_settings', function (Blueprint $table): void {
            $table->boolean('default_itc_eligible')->default(false)->after('default_expiry_alert_days');
        });

        Schema::table('purchases', function (Blueprint $table): void {
            $table->boolean('itc_eligible')->nullable()->after('notes');
            $table->boolean('itc_eligible_snapshot')->nullable()->after('itc_eligible');
            $table->decimal('taxable_total', 18, 2)->default(0)->after('itc_eligible_snapshot');
            $table->decimal('cgst_total', 18, 2)->default(0)->after('taxable_total');
            $table->decimal('sgst_total', 18, 2)->default(0)->after('cgst_total');
            $table->decimal('igst_total', 18, 2)->default(0)->after('sgst_total');
            $table->decimal('invoice_total', 18, 2)->default(0)->after('igst_total');
        });

        Schema::table('purchase_items', function (Blueprint $table): void {
            $table->decimal('taxable_amount', 18, 2)->default(0)->after('unit_cost');
            $table->decimal('cgst_rate', 5, 2)->default(0)->after('taxable_amount');
            $table->decimal('cgst_amount', 18, 2)->default(0)->after('cgst_rate');
            $table->decimal('sgst_rate', 5, 2)->default(0)->after('cgst_amount');
            $table->decimal('sgst_amount', 18, 2)->default(0)->after('sgst_rate');
            $table->decimal('igst_rate', 5, 2)->default(0)->after('sgst_amount');
            $table->decimal('igst_amount', 18, 2)->default(0)->after('igst_rate');
        });

        Schema::table('product_batches', function (Blueprint $table): void {
            $table->dropUnique('batches_identity_unique');
            $table->unique(
                ['shop_id', 'product_id', 'identity_key', 'unit_cost'],
                'batches_cost_layer_unique',
            );
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE purchases ADD CONSTRAINT purchases_invoice_totals_check CHECK (taxable_total >= 0 AND cgst_total >= 0 AND sgst_total >= 0 AND igst_total >= 0 AND invoice_total >= 0)");
            DB::statement("ALTER TABLE purchase_items ADD CONSTRAINT purchase_items_tax_values_check CHECK (taxable_amount >= 0 AND cgst_rate BETWEEN 0 AND 100 AND cgst_amount >= 0 AND sgst_rate BETWEEN 0 AND 100 AND sgst_amount >= 0 AND igst_rate BETWEEN 0 AND 100 AND igst_amount >= 0)");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE purchases DROP CHECK purchases_invoice_totals_check');
            DB::statement('ALTER TABLE purchase_items DROP CHECK purchase_items_tax_values_check');
        }

        Schema::table('product_batches', function (Blueprint $table): void {
            $table->dropUnique('batches_cost_layer_unique');
            $table->unique(['shop_id', 'product_id', 'identity_key'], 'batches_identity_unique');
        });

        Schema::table('purchase_items', function (Blueprint $table): void {
            $table->dropColumn([
                'taxable_amount', 'cgst_rate', 'cgst_amount',
                'sgst_rate', 'sgst_amount', 'igst_rate', 'igst_amount',
            ]);
        });

        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropColumn([
                'itc_eligible', 'itc_eligible_snapshot', 'taxable_total',
                'cgst_total', 'sgst_total', 'igst_total', 'invoice_total',
            ]);
        });

        Schema::table('inventory_settings', function (Blueprint $table): void {
            $table->dropColumn('default_itc_eligible');
        });
    }
};
