<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_returns', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('sale_id');
            $table->string('return_number', 64);
            $table->date('return_date');
            $table->decimal('return_amount', 15, 2)->default(0);
            $table->decimal('cash_refund_amount', 15, 2)->default(0);
            $table->decimal('credit_adjustment_amount', 15, 2)->default(0);
            $table->string('status', 16)->default('POSTED');
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('financial_transaction_id')->nullable();
            $table->unsignedBigInteger('idempotency_key_id');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('posted_by');
            $table->dateTime('posted_at', 6);
            $table->dateTime('created_at', 6);

            $table->unique(['shop_id', 'return_number'], 'cr_shop_number_unique');
            $table->unique(['shop_id', 'id'], 'cr_shop_id_unique');
            $table->unique(['shop_id', 'customer_id', 'id'], 'cr_shop_customer_id_unique');
            $table->unique(['shop_id', 'idempotency_key_id'], 'cr_shop_idem_unique');
            $table->unique(['shop_id', 'financial_transaction_id'], 'cr_shop_transaction_unique');
            $table->index(['shop_id', 'customer_id', 'sale_id', 'return_date', 'id'], 'cr_sale_date_idx');

            $table->foreign('shop_id', 'cr_shop_fk')
                ->references('id')->on('shops')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id'], 'cr_customer_fk')
                ->references(['shop_id', 'id'])->on('customers')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'sale_id'], 'cr_sale_fk')
                ->references(['shop_id', 'customer_id', 'id'])->on('sales')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'financial_transaction_id'], 'cr_transaction_fk')
                ->references(['shop_id', 'id'])->on('financial_transactions')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'idempotency_key_id'], 'cr_idem_fk')
                ->references(['shop_id', 'id'])->on('idempotency_keys')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'created_by'], 'cr_creator_fk')
                ->references(['shop_id', 'id'])->on('users')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'posted_by'], 'cr_poster_fk')
                ->references(['shop_id', 'id'])->on('users')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('customer_return_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('customer_return_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->decimal('quantity', 18, 3);
            $table->string('product_name', 255);
            $table->string('unit_name', 100);
            $table->decimal('unit_price', 15, 2);
            $table->dateTime('created_at', 6);

            $table->unique(['shop_id', 'id'], 'cri_shop_id_unique');
            $table->unique(['shop_id', 'customer_return_id', 'sale_item_id'], 'cri_return_sale_item_unique');
            $table->unique(['shop_id', 'customer_id', 'sale_id', 'id'], 'cri_sale_item_id_unique');
            $table->foreign('shop_id', 'cri_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'customer_return_id'], 'cri_return_fk')
                ->references(['shop_id', 'customer_id', 'id'])->on('customer_returns')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'sale_id'], 'cri_sale_fk')
                ->references(['shop_id', 'customer_id', 'id'])->on('sales')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('customer_return_item_dispositions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('customer_return_item_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->string('disposition', 16);
            $table->decimal('quantity', 18, 3);
            $table->dateTime('created_at', 6);

            $table->index(['shop_id', 'customer_return_item_id'], 'crid_item_idx');
            $table->foreign('shop_id', 'crid_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_return_item_id'], 'crid_item_fk')->references(['shop_id', 'id'])->on('customer_return_items')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id'], 'crid_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id', 'batch_id'], 'crid_batch_fk')->references(['shop_id', 'product_id', 'id'])->on('product_batches')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('customer_return_settlements', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('customer_return_id');
            $table->string('settlement_type', 24);
            $table->decimal('amount', 15, 2);
            $table->dateTime('created_at', 6);

            $table->foreign('shop_id', 'crs_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'customer_return_id'], 'crs_return_fk')
                ->references(['shop_id', 'customer_id', 'id'])->on('customer_returns')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('customer_return_refund_allocations', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('customer_return_id');
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('payment_allocation_item_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->dateTime('created_at', 6);

            $table->index(['shop_id', 'payment_id'], 'crra_payment_idx');
            $table->index(['shop_id', 'payment_allocation_item_id'], 'crra_allocation_item_idx');
            $table->foreign('shop_id', 'crra_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'customer_return_id'], 'crra_return_fk')
                ->references(['shop_id', 'customer_id', 'id'])->on('customer_returns')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'sale_id'], 'crra_sale_fk')
                ->references(['shop_id', 'customer_id', 'id'])->on('sales')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'payment_id'], 'crra_payment_fk')
                ->references(['shop_id', 'customer_id', 'id'])->on('payments')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'customer_id', 'sale_id', 'payment_allocation_item_id'], 'crra_allocation_item_fk')
                ->references(['shop_id', 'customer_id', 'sale_id', 'id'])->on('payment_allocation_items')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE customer_returns
                 ADD CONSTRAINT cr_amount_check CHECK (
                    return_amount >= 0 AND cash_refund_amount >= 0
                    AND credit_adjustment_amount >= 0
                    AND return_amount = cash_refund_amount + credit_adjustment_amount
                 ),
                 ADD CONSTRAINT cr_status_check CHECK (status IN ('POSTED'))"
            );
            DB::statement('ALTER TABLE customer_return_items ADD CONSTRAINT cri_quantity_check CHECK (quantity > 0)');
            DB::statement(
                "ALTER TABLE customer_return_item_dispositions
                 ADD CONSTRAINT crid_disposition_check CHECK (disposition IN ('SALEABLE', 'DAMAGED', 'EXPIRED')),
                 ADD CONSTRAINT crid_quantity_check CHECK (quantity > 0)"
            );
            DB::statement(
                "ALTER TABLE customer_return_settlements
                 ADD CONSTRAINT crs_type_check CHECK (settlement_type IN ('CASH_REFUND', 'CREDIT_ADJUSTMENT')),
                 ADD CONSTRAINT crs_amount_check CHECK (amount > 0)"
            );
            DB::statement('ALTER TABLE customer_return_refund_allocations ADD CONSTRAINT crra_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        foreach (['customer_return_refund_allocations', 'customer_return_settlements', 'customer_return_item_dispositions', 'customer_return_items', 'customer_returns'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    "Refusing to drop non-empty {$table}; preserve posted Customer Return history."
                );
            }
        }

        Schema::dropIfExists('customer_return_refund_allocations');
        Schema::dropIfExists('customer_return_settlements');
        Schema::dropIfExists('customer_return_item_dispositions');
        Schema::dropIfExists('customer_return_items');
        Schema::dropIfExists('customer_returns');
    }
};
