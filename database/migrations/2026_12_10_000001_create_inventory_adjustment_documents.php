<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_adjustment_documents', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->string('document_number', 32);
            $table->date('adjustment_date');
            $table->string('status', 16)->default('draft');
            $table->string('reason', 1000);
            $table->text('notes')->nullable();
            $table->dateTime('posted_at', 6)->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->unique(['shop_id', 'id'], 'inv_adjust_docs_shop_id_unique');
            $table->unique(['shop_id', 'document_number'], 'inv_adjust_docs_number_unique');
            $table->index(['shop_id', 'status', 'adjustment_date', 'id'], 'inv_adjust_docs_listing_idx');
            $table->foreign('shop_id', 'inv_adjust_docs_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'posted_by'], 'inv_adjust_docs_poster_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'created_by'], 'inv_adjust_docs_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'updated_by'], 'inv_adjust_docs_updater_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('inventory_adjustment_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('inventory_adjustment_document_id');
            $table->unsignedBigInteger('product_id');
            $table->string('adjustment_type', 16);
            $table->string('batch_mode', 20);
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->string('batch_code', 255)->nullable();
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_cost', 18, 4)->unsigned()->nullable();
            $table->date('manufacturing_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'id'], 'inv_adjust_items_shop_id_unique');
            $table->index(['shop_id', 'inventory_adjustment_document_id'], 'inv_adjust_items_document_idx');
            $table->foreign('shop_id', 'inv_adjust_items_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'inventory_adjustment_document_id'], 'inv_adjust_items_document_fk')->references(['shop_id', 'id'])->on('inventory_adjustment_documents')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id'], 'inv_adjust_items_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id', 'batch_id'], 'inv_adjust_items_batch_product_fk')->references(['shop_id', 'product_id', 'id'])->on('product_batches')->restrictOnDelete()->restrictOnUpdate();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE inventory_adjustment_documents ADD CONSTRAINT inv_adjust_docs_status_check CHECK (status IN ('draft', 'posted'))");
            DB::statement("ALTER TABLE inventory_adjustment_items ADD CONSTRAINT inv_adjust_items_type_check CHECK (adjustment_type IN ('adjustment_in', 'adjustment_out'))");
            DB::statement("ALTER TABLE inventory_adjustment_items ADD CONSTRAINT inv_adjust_items_mode_check CHECK (batch_mode IN ('existing_batch', 'new_batch'))");
            DB::statement('ALTER TABLE inventory_adjustment_items ADD CONSTRAINT inv_adjust_items_quantity_check CHECK (quantity > 0)');
            DB::statement('ALTER TABLE inventory_adjustment_items ADD CONSTRAINT inv_adjust_items_cost_check CHECK (unit_cost IS NULL OR unit_cost >= 0)');
        }
    }

    public function down(): void
    {
        foreach (['inventory_adjustment_items', 'inventory_adjustment_documents'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Cannot remove manual stock adjustment history. Preserve posted inventory records.');
            }
        }

        Schema::dropIfExists('inventory_adjustment_items');
        Schema::dropIfExists('inventory_adjustment_documents');
    }
};
