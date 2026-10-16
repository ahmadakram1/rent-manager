<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('municipality')->nullable()->after('area');
            $table->string('sector')->nullable()->after('municipality');
            $table->string('property_number')->nullable()->after('plot_number');
            $table->string('plot_address')->nullable()->after('property_number');
            $table->string('deed_number')->nullable()->after('plot_address');
            $table->date('deed_date')->nullable()->after('deed_number');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->string('premise_number')->nullable()->after('floor');
            $table->unsignedTinyInteger('rooms')->nullable()->after('premise_number');
            $table->decimal('area_sqm', 8, 2)->nullable()->after('rooms');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('unified_number')->nullable()->after('nationality');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('unified_number');
        });
        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['premise_number', 'rooms', 'area_sqm']);
        });
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['municipality', 'sector', 'property_number', 'plot_address', 'deed_number', 'deed_date']);
        });
    }
};
