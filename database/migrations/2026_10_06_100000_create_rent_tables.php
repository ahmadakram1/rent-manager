<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequences', function (Blueprint $table) {
            $table->string('name')->primary();
            $table->unsignedInteger('value')->default(0);
        });

        DB::table('sequences')->insert([
            'name' => 'receipt',
            'value' => 0,
        ]);

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind');
            $table->string('address');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('kind');
            $table->string('floor')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone');
            $table->string('email')->nullable();
            $table->string('national_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('monthly_rent', 12, 2);
            $table->unsignedTinyInteger('due_day');
            $table->string('status')->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'end_date']);
        });

        Schema::create('rent_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('due_date')->index();
            $table->decimal('amount', 12, 2);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status');
            $table->boolean('deferred')->default(false);
            $table->timestamps();

            $table->unique(['lease_id', 'year', 'month']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method');
            $table->date('paid_on')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('number');
            $table->date('due_on')->index();
            $table->string('status')->index();
            $table->date('settled_on')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->foreignId('payment_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('issued_on');
            $table->string('signature_path');
            $table->string('payer_name');
            $table->string('property_name');
            $table->string('unit_label');
            $table->string('method_label');
            $table->string('check_number')->nullable();
            $table->date('check_due_on')->nullable();
            $table->text('coverage');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rent_charge_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('category');
            $table->string('title');
            $table->string('payee')->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('spent_on')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('service_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('provider_name');
            $table->date('start_date');
            $table->date('end_date')->index();
            $table->decimal('annual_fee', 12, 2)->nullable();
            $table->date('payment_due_on')->nullable()->index();
            $table->boolean('payment_settled')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_contracts');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('checks');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('rent_charges');
        Schema::dropIfExists('leases');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('units');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('sequences');
    }
};
