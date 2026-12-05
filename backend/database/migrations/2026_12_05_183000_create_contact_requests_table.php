<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32); // support | appointment
            $table->string('source', 40)->nullable(); // main | new_user | profile | …
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('mobile', 20)->nullable();
            $table->string('phone_tapped', 40)->nullable();
            $table->string('phone_label', 80)->nullable();
            $table->string('status', 20)->default('new'); // new | seen | done
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->foreignId('seen_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_requests');
    }
};
