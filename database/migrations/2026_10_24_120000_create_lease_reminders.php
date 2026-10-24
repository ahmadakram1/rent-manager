<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lease_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('reminder_on');
            $table->string('status')->default('open');
            $table->string('priority')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_contact_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'reminder_on']);
        });

        Schema::create('reminder_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_reminder_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel');
            $table->timestamps();

            $table->index(['lease_reminder_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_contacts');
        Schema::dropIfExists('lease_reminders');
    }
};
