<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->decimal('product_total', 18, 2)->default(0)->after('amount');
        });

        Schema::create('sale_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedInteger('revision_number')->default(0);
            $table->char('lineage_key', 26);
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 255);
            $table->string('unit_name', 100);
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('line_total', 18, 2);
            $table->dateTime('created_at', 6);

            $table->unique(['shop_id', 'id'], 'sale_items_shop_id_unique');
            $table->unique(
                ['shop_id', 'sale_id', 'revision_number', 'lineage_key'],
                'sale_items_revision_lineage_unique',
            );
            $table->index(
                ['shop_id', 'sale_id', 'revision_number', 'id'],
                'sale_items_sale_revision_idx',
            );
            $table->index(['shop_id', 'product_id', 'sale_id'], 'sale_items_product_sale_idx');

            $table->foreign('shop_id', 'sale_items_shop_fk')
                ->references('id')->on('shops')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'sale_id'], 'sale_items_sale_fk')
                ->references(['shop_id', 'id'])->on('sales')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['shop_id', 'product_id'], 'sale_items_product_fk')
                ->references(['shop_id', 'id'])->on('products')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE sale_items
                 ADD CONSTRAINT sale_items_quantity_check CHECK (quantity > 0),
                 ADD CONSTRAINT sale_items_price_check CHECK (unit_price > 0 AND line_total > 0),
                 ADD CONSTRAINT sale_items_revision_check CHECK (revision_number >= 0)'
            );
            DB::statement(
                'ALTER TABLE sales
                 ADD CONSTRAINT sales_product_total_check CHECK (product_total >= 0)'
            );
        }

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropUnique('stock_movements_source_unique');
            $table->unique(
                ['shop_id', 'source_type', 'source_id', 'source_line_id', 'batch_id', 'movement_type'],
                'stock_movements_source_batch_unique',
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_items') && DB::table('sale_items')->exists()) {
            throw new RuntimeException(
                'Refusing to drop non-empty sale_items; preserve posted Sale item history and use a forward corrective migration.'
            );
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE sale_items DROP CHECK sale_items_quantity_check');
            DB::statement('ALTER TABLE sale_items DROP CHECK sale_items_price_check');
            DB::statement('ALTER TABLE sale_items DROP CHECK sale_items_revision_check');
            DB::statement('ALTER TABLE sales DROP CHECK sales_product_total_check');
        }

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropUnique('stock_movements_source_batch_unique');
            $table->unique(
                ['shop_id', 'source_type', 'source_line_id', 'movement_type'],
                'stock_movements_source_unique',
            );
        });

        Schema::dropIfExists('sale_items');

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn('product_total');
        });
    }
};
