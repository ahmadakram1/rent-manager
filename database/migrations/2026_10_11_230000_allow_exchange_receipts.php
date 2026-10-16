<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
            $table->dropUnique(['payment_id']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->index('payment_id');
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
            $table->unsignedBigInteger('check_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
            $table->dropIndex(['check_id']);
            $table->dropColumn('check_id');
            $table->dropIndex(['payment_id']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->unique('payment_id');
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
        });
    }
};
