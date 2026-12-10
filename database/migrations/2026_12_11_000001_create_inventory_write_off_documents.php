<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_write_off_documents', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->string('document_number', 32);
            $table->date('write_off_date');
            $table->string('status', 16)->default('draft');
            $table->text('notes')->nullable();
            $table->dateTime('posted_at', 6)->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->unique(['shop_id', 'id'], 'inv_writeoff_docs_shop_id_unique');
            $table->unique(['shop_id', 'document_number'], 'inv_writeoff_docs_number_unique');
            $table->index(['shop_id', 'status', 'write_off_date', 'id'], 'inv_writeoff_docs_listing_idx');
            $table->foreign('shop_id', 'inv_writeoff_docs_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'posted_by'], 'inv_writeoff_docs_poster_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'created_by'], 'inv_writeoff_docs_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'updated_by'], 'inv_writeoff_docs_updater_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('inventory_write_off_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('inventory_write_off_document_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('batch_id');
            $table->string('write_off_type', 16);
            $table->decimal('quantity', 18, 3);
            $table->string('reason', 1000);
            $table->timestamps();

            $table->unique(['shop_id', 'id'], 'inv_writeoff_items_shop_id_unique');
            $table->index(['shop_id', 'inventory_write_off_document_id'], 'inv_writeoff_items_document_idx');
            $table->foreign('shop_id', 'inv_writeoff_items_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'inventory_write_off_document_id'], 'inv_writeoff_items_document_fk')->references(['shop_id', 'id'])->on('inventory_write_off_documents')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id'], 'inv_writeoff_items_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id', 'batch_id'], 'inv_writeoff_items_batch_product_fk')->references(['shop_id', 'product_id', 'id'])->on('product_batches')->restrictOnDelete()->restrictOnUpdate();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE inventory_write_off_documents ADD CONSTRAINT inv_writeoff_docs_status_check CHECK (status IN ('draft', 'posted'))");
            DB::statement("ALTER TABLE inventory_write_off_items ADD CONSTRAINT inv_writeoff_items_type_check CHECK (write_off_type IN ('damage', 'expiry'))");
            DB::statement('ALTER TABLE inventory_write_off_items ADD CONSTRAINT inv_writeoff_items_quantity_check CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        foreach (['inventory_write_off_items', 'inventory_write_off_documents'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Cannot remove inventory write-off history. Preserve posted inventory records.');
            }
        }

        Schema::dropIfExists('inventory_write_off_items');
        Schema::dropIfExists('inventory_write_off_documents');
    }
};
