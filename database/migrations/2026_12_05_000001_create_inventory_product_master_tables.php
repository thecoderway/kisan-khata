<?php

use App\Modules\Inventory\Application\ProvisionShopUnits;
use App\Modules\Inventory\Domain\StandardUnitCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('units')) {
            Schema::create('units', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('shop_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
                $table->string('name', 100);
                $table->string('unit_code', 32);
                $table->string('unit_group', 32);
                $table->boolean('is_standard')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable();
                $table->foreignId('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'units_shop_id_id_unique');
                $table->unique(['shop_id', 'unit_code'], 'units_shop_code_unique');
                $table->unique(['shop_id', 'name'], 'units_shop_name_unique');
                $table->index(['shop_id', 'is_active', 'unit_group'], 'units_shop_active_group_idx');
                $table->foreign(['shop_id', 'created_by'], 'units_shop_creator_foreign')
                    ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'updated_by'], 'units_shop_updater_foreign')
                    ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('product_categories')) {
            Schema::create('product_categories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('shop_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
                $table->string('name', 100);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable();
                $table->foreignId('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'product_categories_shop_id_id_unique');
                $table->unique(['shop_id', 'name'], 'product_categories_shop_name_unique');
                $table->index(['shop_id', 'is_active', 'name'], 'product_categories_shop_active_name_idx');
                $table->foreign(['shop_id', 'created_by'], 'product_categories_shop_creator_foreign')
                    ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'updated_by'], 'product_categories_shop_updater_foreign')
                    ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('shop_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
                $table->unsignedBigInteger('category_id')->nullable();
                $table->unsignedBigInteger('unit_id');
                $table->string('product_code', 100)->nullable();
                $table->string('name', 255);
                $table->decimal('selling_price', 15, 2);
                $table->unsignedInteger('minimum_stock_qty')->nullable();
                $table->boolean('expiry_applicable')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable();
                $table->foreignId('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'products_shop_id_id_unique');
                $table->unique(['shop_id', 'product_code'], 'products_shop_code_unique');
                $table->index(['shop_id', 'is_active', 'name'], 'products_shop_active_name_idx');
                $table->index(['shop_id', 'category_id'], 'products_shop_category_idx');
                $table->foreign(['shop_id', 'category_id'], 'products_shop_category_foreign')
                    ->references(['shop_id', 'id'])->on('product_categories')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'unit_id'], 'products_shop_unit_foreign')
                    ->references(['shop_id', 'id'])->on('units')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'created_by'], 'products_shop_creator_foreign')
                    ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'updated_by'], 'products_shop_updater_foreign')
                    ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasTable('product_barcodes')) {
            Schema::create('product_barcodes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('shop_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
                $table->unsignedBigInteger('product_id');
                $table->string('barcode_value', 255);
                $normalizedValue = $table->string('normalized_value', 255);
                $activeBarcodeValue = $table->string('active_barcode_value', 255)->nullable();
                $activeBarcodeValue->collation(DB::connection()->getDriverName() === 'mysql' ? 'utf8mb4_0900_bin' : 'BINARY');
                $normalizedValue->collation(DB::connection()->getDriverName() === 'mysql' ? 'utf8mb4_0900_bin' : 'BINARY');
                $table->string('symbology', 32)->nullable();
                $table->foreignId('created_by')->nullable();
                $table->timestamps();

                $table->unique(['shop_id', 'id'], 'product_barcodes_shop_id_id_unique');
                $table->timestamp('removed_at')->nullable();
                $table->unique(['shop_id', 'active_barcode_value'], 'product_barcodes_shop_active_value_unique');
                $table->index(['shop_id', 'product_id'], 'product_barcodes_shop_product_idx');
                $table->foreign(['shop_id', 'product_id'], 'product_barcodes_shop_product_foreign')
                    ->references(['shop_id', 'id'])->on('products')->restrictOnDelete()->restrictOnUpdate();
                $table->foreign(['shop_id', 'created_by'], 'product_barcodes_shop_creator_foreign')
                    ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        // Provision standard shop-owned Unit rows for all shops that already exist.
        // insertOrIgnore makes this safe to retry after partial MySQL DDL completion.
        $provisioner = app(ProvisionShopUnits::class);
        DB::table('shops')->select('id')->orderBy('id')->chunkById(
            100,
            static fn ($shops) => $shops->each(
                static fn ($shop) => $provisioner->forShop((int) $shop->id),
            ),
        );
    }

    public function down(): void
    {
        // Inventory records may contain shop-created data. Never silently destroy them.
        foreach (['product_barcodes', 'products', 'product_categories'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    'Cannot roll back Inventory Phase 2 tables while they contain data. '
                    .'Use an explicitly approved data-retention and rollback procedure.'
                );
            }
        }

        if (Schema::hasTable('units')) {
            $standardUnits = collect(StandardUnitCatalogue::all())->keyBy('unit_code');

            $hasShopCustomization = DB::table('units')
                ->get(['name', 'unit_code', 'is_standard', 'is_active'])
                ->contains(static function (object $unit) use ($standardUnits): bool {
                    $standard = $standardUnits->get($unit->unit_code);

                    return ! (bool) $unit->is_standard
                        || ! (bool) $unit->is_active
                        || $standard === null
                        || $unit->name !== $standard['name'];
                });

            if ($hasShopCustomization) {
                throw new RuntimeException(
                    'Cannot roll back Inventory Phase 2 while customized shop Units exist. '
                    .'Export or explicitly approve their removal first.'
                );
            }
        }

        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('units');
    }
};
