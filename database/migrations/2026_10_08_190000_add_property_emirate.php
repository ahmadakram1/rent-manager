<?php

use App\Enums\Emirate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('emirate', 32)->nullable()->after('kind');
        });

        DB::table('properties')->orderBy('id')->get(['id', 'city'])->each(function ($property) {
            $emirate = Emirate::fromCity($property->city);

            if ($emirate === null) {
                return;
            }

            DB::table('properties')->where('id', $property->id)->update([
                'emirate' => $emirate->value,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('emirate');
        });
    }
};
