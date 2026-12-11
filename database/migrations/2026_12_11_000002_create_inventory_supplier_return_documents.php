<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_supplier_return_documents', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('supplier_id');
            $table->string('supplier_name_snapshot', 160);
            $table->string('document_number', 32);
            $table->date('return_date');
            $table->string('status', 16)->default('draft');
            $table->text('notes')->nullable();
            $table->dateTime('posted_at', 6)->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->unique(['shop_id', 'id'], 'inv_supplier_returns_shop_id_unique');
            $table->unique(['shop_id', 'document_number'], 'inv_supplier_returns_number_unique');
            $table->index(['shop_id', 'status', 'return_date', 'id'], 'inv_supplier_returns_listing_idx');
            $table->foreign('shop_id', 'inv_supplier_returns_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'supplier_id'], 'inv_supplier_returns_supplier_fk')->references(['shop_id', 'id'])->on('suppliers')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'posted_by'], 'inv_supplier_returns_poster_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'created_by'], 'inv_supplier_returns_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'updated_by'], 'inv_supplier_returns_updater_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('inventory_supplier_return_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('inventory_supplier_return_document_id');
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('purchase_item_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('batch_id');
            $table->decimal('quantity', 18, 3);
            $table->string('reason', 1000)->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'id'], 'inv_supplier_return_items_shop_id_unique');
            $table->index(['shop_id', 'inventory_supplier_return_document_id'], 'inv_supplier_return_items_document_idx');
            $table->index(['shop_id', 'purchase_id', 'purchase_item_id'], 'inv_supplier_return_items_purchase_idx');
            $table->foreign('shop_id', 'inv_supplier_return_items_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'inventory_supplier_return_document_id'], 'inv_supplier_return_items_document_fk')->references(['shop_id', 'id'])->on('inventory_supplier_return_documents')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'purchase_id'], 'inv_supplier_return_items_purchase_fk')->references(['shop_id', 'id'])->on('purchases')->restrictOnDelete()->restrictOnUpdate();\n            $table->foreign(['shop_id', 'purchase_item_id'], 'inv_supplier_return_items_purchase_item_fk')->references(['shop_id', 'id'])->on('purchase_items')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id'], 'inv_supplier_return_items_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id', 'batch_id'], 'inv_supplier_return_items_batch_product_fk')->references(['shop_id', 'product_id', 'id'])->on('product_batches')->restrictOnDelete()->restrictOnUpdate();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE inventory_supplier_return_documents ADD CONSTRAINT inv_supplier_returns_status_check CHECK (status IN ('draft', 'posted'))");
            DB::statement('ALTER TABLE inventory_supplier_return_items ADD CONSTRAINT inv_supplier_return_items_quantity_check CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        foreach (['inventory_supplier_return_items', 'inventory_supplier_return_documents'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Cannot remove supplier return history. Preserve posted inventory records.');
            }
        }

        Schema::dropIfExists('inventory_supplier_return_items');
        Schema::dropIfExists('inventory_supplier_return_documents');
    }
};
