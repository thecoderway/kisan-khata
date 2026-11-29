<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex('customers_lgd_location_idx');
            $table->dropColumn([
                'state_code',
                'district_code',
                'subdistrict_code',
                'address_original',
                'address_original_language',
                'address_hi',
                'address_en',
                'notes',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('state_code', 20)->nullable();
            $table->string('district_code', 20)->nullable();
            $table->string('subdistrict_code', 20)->nullable();
            $table->text('address_original')->nullable();
            $table->string('address_original_language', 10)->nullable();
            $table->text('address_hi')->nullable();
            $table->text('address_en')->nullable();
            $table->text('notes')->nullable();
            $table->index(['state_code', 'district_code', 'subdistrict_code'], 'customers_lgd_location_idx');
        });
    }
};
