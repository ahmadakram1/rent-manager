<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->decimal('returned_amount', 12, 2)->default(0);
            $table->string('method');
            $table->date('paid_on');
            $table->string('status');
            $table->date('returned_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'unit_id', 'status']);
        });

        Schema::create('deposit_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deposit_id')->constrained()->cascadeOnDelete();
            $table->string('number');
            $table->string('bank');
            $table->decimal('amount', 12, 2);
            $table->date('due_on');
            $table->string('status');
            $table->date('settled_on')->nullable();
            $table->timestamps();
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
            $table->dropUnique(['payment_id']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_id')->nullable()->change();
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
            $table->unique('payment_id');
            $table->foreignId('deposit_id')->nullable()->unique()->constrained('deposits')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deposit_id');
            $table->dropForeign(['payment_id']);
            $table->dropUnique(['payment_id']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_id')->nullable(false)->change();
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
            $table->unique('payment_id');
        });

        Schema::dropIfExists('deposit_checks');
        Schema::dropIfExists('deposits');
    }
};
