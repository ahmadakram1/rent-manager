<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->string('kind')->default('collection');
            $table->index('deposit_id');
            $table->dropUnique(['deposit_id']);
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropIndex(['deposit_id']);
            $table->unique('deposit_id');
            $table->dropColumn('kind');
        });
    }
};
