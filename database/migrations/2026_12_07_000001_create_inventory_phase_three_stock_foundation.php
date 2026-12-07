<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if (! Schema::hasTable('inventory_settings')) {
            Schema::create('inventory_settings', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->unsignedSmallInteger('default_expiry_alert_days')->default(30);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique('shop_id', 'inv_settings_shop_unique');
                $table->foreign('shop_id', 'inv_settings_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'created_by'], 'inv_settings_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'updated_by'], 'inv_settings_updater_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->string('name', 160);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'suppliers_shop_id_unique');
                $table->index(['shop_id', 'is_active', 'name'], 'suppliers_shop_active_name_idx');
                $table->foreign('shop_id', 'suppliers_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'created_by'], 'suppliers_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'updated_by'], 'suppliers_updater_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('inventory_document_sequences')) {
            Schema::create('inventory_document_sequences', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->string('document_type', 24);
                $table->unsignedSmallInteger('document_year');
                $table->unsignedInteger('next_number')->default(1);
                $table->timestamps();

                $table->unique(['shop_id', 'document_type', 'document_year'], 'inv_doc_seq_scope_unique');
                $table->foreign('shop_id', 'inv_doc_seq_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('product_batches')) {
            Schema::create('product_batches', function (Blueprint $table) use ($driver): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->unsignedBigInteger('product_id');
                $table->string('batch_code', 255)->nullable();
                $identity = $table->string('identity_key', 255);
                $identity->collation($driver === 'mysql' ? 'utf8mb4_0900_bin' : 'BINARY');
                $table->dateTime('received_at', 6);
                $table->date('manufacturing_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->decimal('unit_cost', 18, 4)->unsigned();
                $table->decimal('remaining_qty', 18, 3)->default(0);
                $table->string('created_from_type', 24);
                $table->unsignedBigInteger('created_from_id');
                $table->unsignedBigInteger('created_from_line_id');
                $table->unsignedBigInteger('created_by');
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'batches_shop_id_unique');
                $table->unique(['shop_id', 'product_id', 'id'], 'batches_shop_product_id_unique');
                $table->unique(['shop_id', 'product_id', 'identity_key'], 'batches_identity_unique');
                $table->index(['shop_id', 'product_id', 'expiry_date', 'received_at', 'id'], 'batches_fefo_idx');
                $table->index(['shop_id', 'product_id', 'remaining_qty'], 'batches_stock_idx');
                $table->foreign('shop_id', 'batches_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'product_id'], 'batches_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'created_by'], 'batches_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('purchases')) {
            Schema::create('purchases', function (Blueprint $table) use ($driver): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->unsignedBigInteger('supplier_id')->nullable();
                $table->string('document_number', 32);
                $table->date('purchase_date');
                if ($driver === 'sqlite') {
                    $table->enum('status', ['draft', 'posted'])->default('draft');
                } else {
                    $table->string('status', 16)->default('draft');
                }
                $table->text('notes')->nullable();
                $table->dateTime('posted_at', 6)->nullable();
                $table->unsignedBigInteger('posted_by')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'purchases_shop_id_unique');
                $table->unique(['shop_id', 'document_number'], 'purchases_doc_number_unique');
                $table->index(['shop_id', 'status', 'purchase_date', 'id'], 'purchases_listing_idx');
                $table->foreign('shop_id', 'purchases_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'supplier_id'], 'purchases_supplier_fk')->references(['shop_id', 'id'])->on('suppliers')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'posted_by'], 'purchases_poster_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'created_by'], 'purchases_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'updated_by'], 'purchases_updater_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('purchase_items')) {
            Schema::create('purchase_items', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->unsignedBigInteger('purchase_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('batch_id')->nullable();
                $table->string('batch_code', 255)->nullable();
                $table->decimal('quantity', 18, 3);
                $table->decimal('unit_cost', 18, 4)->unsigned();
                $table->date('manufacturing_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'purchase_items_shop_id_unique');
                $table->index(['shop_id', 'purchase_id'], 'purchase_items_document_idx');
                $table->foreign('shop_id', 'purchase_items_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'purchase_id'], 'purchase_items_purchase_fk')->references(['shop_id', 'id'])->on('purchases')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'product_id'], 'purchase_items_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'product_id', 'batch_id'], 'purchase_items_batch_product_fk')->references(['shop_id', 'product_id', 'id'])->on('product_batches')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('opening_stock_documents')) {
            Schema::create('opening_stock_documents', function (Blueprint $table) use ($driver): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->string('document_number', 32);
                $table->date('stock_date');
                if ($driver === 'sqlite') {
                    $table->enum('status', ['draft', 'posted'])->default('draft');
                } else {
                    $table->string('status', 16)->default('draft');
                }
                $table->text('notes')->nullable();
                $table->dateTime('posted_at', 6)->nullable();
                $table->unsignedBigInteger('posted_by')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'opening_docs_shop_id_unique');
                $table->unique(['shop_id', 'document_number'], 'opening_docs_number_unique');
                $table->index(['shop_id', 'status', 'stock_date', 'id'], 'opening_docs_listing_idx');
                $table->foreign('shop_id', 'opening_docs_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'posted_by'], 'opening_docs_poster_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'created_by'], 'opening_docs_creator_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'updated_by'], 'opening_docs_updater_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('opening_stock_items')) {
            Schema::create('opening_stock_items', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->unsignedBigInteger('opening_stock_document_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('batch_id')->nullable();
                $table->string('batch_code', 255)->nullable();
                $table->decimal('quantity', 18, 3);
                $table->decimal('unit_cost', 18, 4)->unsigned();
                $table->date('manufacturing_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'opening_items_shop_id_unique');
                $table->index(['shop_id', 'opening_stock_document_id'], 'opening_items_document_idx');
                $table->foreign('shop_id', 'opening_items_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'opening_stock_document_id'], 'opening_items_document_fk')->references(['shop_id', 'id'])->on('opening_stock_documents')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'product_id'], 'opening_items_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'product_id', 'batch_id'], 'opening_items_batch_product_fk')->references(['shop_id', 'product_id', 'id'])->on('product_batches')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) use ($driver): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('batch_id');
                if ($driver === 'sqlite') {
                    $table->enum('movement_type', ['opening_stock_in', 'purchase_in', 'sale_out', 'customer_return_in', 'supplier_return_out', 'adjustment_in', 'adjustment_out', 'damage_out', 'expiry_out']);
                    $table->enum('direction', ['in', 'out']);
                } else {
                    $table->string('movement_type', 32);
                    $table->string('direction', 8);
                }
                $table->decimal('quantity', 18, 3);
                $table->dateTime('effective_at', 6);
                $table->string('source_type', 32);
                $table->unsignedBigInteger('source_id');
                $table->unsignedBigInteger('source_line_id');
                $table->char('idempotency_key', 64)->nullable();
                $table->unsignedBigInteger('actor_id');
                $table->json('metadata')->nullable();
                $table->dateTime('created_at', 6);

                $table->unique(['shop_id', 'id'], 'stock_movements_shop_id_unique');
                $table->unique(['shop_id', 'source_type', 'source_line_id', 'movement_type'], 'stock_movements_source_unique');
                $table->index(['shop_id', 'product_id', 'effective_at', 'id'], 'stock_movements_product_time_idx');
                $table->index(['shop_id', 'batch_id', 'effective_at', 'id'], 'stock_movements_batch_time_idx');
                $table->index(['shop_id', 'idempotency_key'], 'stock_movements_idem_idx');
                $table->foreign('shop_id', 'stock_movements_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'product_id'], 'stock_movements_product_fk')->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'product_id', 'batch_id'], 'stock_movements_batch_product_fk')->references(['shop_id', 'product_id', 'id'])->on('product_batches')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'actor_id'], 'stock_movements_actor_fk')->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('inventory_idempotency_keys')) {
            Schema::create('inventory_idempotency_keys', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('shop_id');
                $table->string('operation_type', 40);
                $table->char('key_hash', 64);
                $table->char('request_hash', 64);
                $table->string('status', 20);
                $table->string('resource_type', 64)->nullable();
                $table->unsignedBigInteger('resource_id')->nullable();
                $table->unsignedSmallInteger('response_code')->nullable();
                $table->dateTime('created_at', 6);
                $table->dateTime('updated_at', 6);

                $table->unique(['shop_id', 'operation_type', 'key_hash'], 'inv_idem_operation_key_unique');
                $table->unique(['shop_id', 'id'], 'inv_idem_shop_id_unique');
                $table->index(['shop_id', 'status', 'created_at'], 'inv_idem_status_created_idx');
                $table->foreign('shop_id', 'inv_idem_shop_fk')->references('id')->on('shops')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasColumn('products', 'expiry_alert_days')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->unsignedSmallInteger('expiry_alert_days')->nullable()->after('expiry_applicable');
            });
        }

        if ($driver === 'mysql') {
            $this->addCheck('inventory_settings', 'inv_settings_alert_days_check', 'default_expiry_alert_days BETWEEN 1 AND 3650');
            $this->addCheck('products', 'products_expiry_alert_days_check', 'expiry_alert_days IS NULL OR expiry_alert_days BETWEEN 1 AND 3650');
            $this->addCheck('product_batches', 'batches_unit_cost_check', 'unit_cost >= 0');
            $this->addCheck('product_batches', 'batches_remaining_check', 'remaining_qty >= 0');
            $this->addCheck('purchases', 'purchases_status_check', "status IN ('draft', 'posted')");
            $this->addCheck('purchase_items', 'purchase_items_quantity_check', 'quantity > 0');
            $this->addCheck('purchase_items', 'purchase_items_cost_check', 'unit_cost >= 0');
            $this->addCheck('opening_stock_documents', 'opening_docs_status_check', "status IN ('draft', 'posted')");
            $this->addCheck('opening_stock_items', 'opening_items_quantity_check', 'quantity > 0');
            $this->addCheck('opening_stock_items', 'opening_items_cost_check', 'unit_cost >= 0');
            $this->addCheck('stock_movements', 'stock_movements_quantity_check', 'quantity > 0');
            $this->addCheck('stock_movements', 'stock_movements_direction_check', "direction IN ('in', 'out')");
            $this->addCheck('stock_movements', 'stock_movements_type_check', "movement_type IN ('opening_stock_in', 'purchase_in', 'sale_out', 'customer_return_in', 'supplier_return_out', 'adjustment_in', 'adjustment_out', 'damage_out', 'expiry_out')");
            $this->addCheck('inventory_idempotency_keys', 'inv_idem_status_check', "status IN ('IN_PROGRESS', 'COMPLETED', 'FAILED')");
        }
    }

    private function addCheck(string $table, string $name, string $expression): void
    {
        $exists = DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('constraint_name', $name)
            ->where('constraint_type', 'CHECK')
            ->exists();

        if (! $exists) {
            DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        foreach ([
            'stock_movements',
            'purchase_items',
            'opening_stock_items',
            'purchases',
            'opening_stock_documents',
            'product_batches',
            'suppliers',
            'inventory_settings',
            'inventory_document_sequences',
            'inventory_idempotency_keys',
        ] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    'Cannot roll back Inventory Phase 3 schema while '.$table.' contains records. '
                    .'Preserve inventory history and use an explicitly approved forward recovery plan.'
                );
            }
        }

        if (Schema::hasTable('inventory_idempotency_keys')) {
            Schema::drop('inventory_idempotency_keys');
        }
        if (Schema::hasTable('stock_movements')) {
            Schema::drop('stock_movements');
        }
        if (Schema::hasTable('opening_stock_items')) {
            Schema::drop('opening_stock_items');
        }
        if (Schema::hasTable('opening_stock_documents')) {
            Schema::drop('opening_stock_documents');
        }
        if (Schema::hasTable('purchase_items')) {
            Schema::drop('purchase_items');
        }
        if (Schema::hasTable('purchases')) {
            Schema::drop('purchases');
        }
        if (Schema::hasTable('product_batches')) {
            Schema::drop('product_batches');
        }
        if (Schema::hasTable('inventory_document_sequences')) {
            Schema::drop('inventory_document_sequences');
        }
        if (Schema::hasTable('suppliers')) {
            Schema::drop('suppliers');
        }
        if (Schema::hasTable('inventory_settings')) {
            Schema::drop('inventory_settings');
        }
        if (Schema::hasColumn('products', 'expiry_alert_days')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('expiry_alert_days');
            });
        }
    }
};
