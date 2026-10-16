<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('behavior');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        $now = now();
        DB::table('property_types')->insert([
            ['name' => 'عمارة', 'code' => 'building', 'behavior' => 'building', 'sort' => 1, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'بناية محلات', 'code' => 'shops', 'behavior' => 'shops', 'sort' => 2, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'محل مستقل', 'code' => 'standalone', 'behavior' => 'standalone', 'sort' => 3, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'بيت شعبي', 'code' => 'house', 'behavior' => 'house', 'sort' => 4, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('nationality')->nullable()->after('national_id');
        });

        Schema::create('tenant_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('path');
            $table->string('original_name');
            $table->timestamps();
        });

        Schema::table('leases', function (Blueprint $table) {
            $table->decimal('annual_rent', 12, 2)->nullable()->after('monthly_rent');
            $table->unsignedTinyInteger('payment_count')->default(12)->after('annual_rent');
            $table->string('clearance_path')->nullable()->after('contract_path');
        });

        DB::table('leases')->update([
            'annual_rent' => DB::raw('monthly_rent * 12'),
            'payment_count' => 12,
        ]);

        Schema::table('rent_charges', function (Blueprint $table) {
            $table->decimal('deferred_amount', 12, 2)->default(0)->after('deferred');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->string('file_path')->nullable()->after('notes');
            $table->string('file_name')->nullable()->after('file_path');
        });

        Schema::table('service_contracts', function (Blueprint $table) {
            $table->string('file_path')->nullable()->after('notes');
            $table->string('file_name')->nullable()->after('file_path');
        });
    }

    public function down(): void
    {
        Schema::table('service_contracts', function (Blueprint $table) {
            $table->dropColumn(['file_path', 'file_name']);
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['file_path', 'file_name']);
        });
        Schema::table('rent_charges', function (Blueprint $table) {
            $table->dropColumn('deferred_amount');
        });
        Schema::table('leases', function (Blueprint $table) {
            $table->dropColumn(['annual_rent', 'payment_count', 'clearance_path']);
        });
        Schema::dropIfExists('tenant_documents');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('nationality');
        });
        Schema::dropIfExists('property_types');
    }
};
