<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_brand_tb', fn (Blueprint $table) => $table->unique('brand_name', 'vehicle_brand_name_unique'));
    }

    public function down(): void
    {
        Schema::table('vehicle_brand_tb', fn (Blueprint $table) => $table->dropUnique('vehicle_brand_name_unique'));
    }
};
