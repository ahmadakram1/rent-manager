<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('city')->nullable()->after('kind');
            $table->string('area')->nullable()->after('city');
            $table->string('plot_number')->nullable()->after('area');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('kind')->default('person')->after('name');
            $table->string('trade_name')->nullable()->after('email');
            $table->string('license_number')->nullable()->after('trade_name');
        });

        Schema::table('checks', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
        });

        Schema::table('checks', function (Blueprint $table) {
            $table->dropUnique(['payment_id']);
        });

        Schema::table('checks', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
            $table->string('bank')->nullable()->after('number');
            $table->decimal('amount', 12, 2)->nullable()->after('bank');
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->string('payer_signature_path')->nullable()->after('signature_path');
            $table->string('accountant_signature_path')->nullable()->after('payer_signature_path');
        });

        DB::table('checks')
            ->whereNull('amount')
            ->orderBy('id')
            ->each(function (object $check) {
                $payment = DB::table('payments')->where('id', $check->payment_id)->first();
                if ($payment) {
                    DB::table('checks')->where('id', $check->id)->update(['amount' => $payment->amount]);
                }
            });

        DB::table('properties')->where('name', 'بناية ومحلات يعقوب أحمد حسن')->update([
            'city' => 'خورفكان',
            'area' => 'سيح الخور، حي البردي 3',
            'plot_number' => '6',
        ]);

        DB::table('tenants')->where('name', 'لمسة مهره للأزياء')->update([
            'kind' => 'company',
            'trade_name' => 'لمسة مهره للأزياء',
            'license_number' => DB::raw('national_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropColumn(['payer_signature_path', 'accountant_signature_path']);
        });

        Schema::table('checks', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
            $table->dropColumn(['bank', 'amount']);
        });

        Schema::table('checks', function (Blueprint $table) {
            $table->unique('payment_id');
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['kind', 'trade_name', 'license_number']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['city', 'area', 'plot_number']);
        });
    }
};
