<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rent_charges', function (Blueprint $table) {
            $table->boolean('waived')->default(false)->after('deferred_amount');
        });
    }

    public function down(): void
    {
        Schema::table('rent_charges', function (Blueprint $table) {
            $table->dropColumn('waived');
        });
    }
};
