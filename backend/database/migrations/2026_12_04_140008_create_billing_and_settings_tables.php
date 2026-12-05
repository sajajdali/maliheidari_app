<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->unsignedBigInteger('amount_toman');
            $table->unsignedBigInteger('discount_toman')->default(0);
            $table->string('kind', 20)->default('renew'); // initial | renew | clinic_cash
            $table->string('status', 20)->default('pending')->index(); // pending|paid|failed|refunded
            $table->timestamps();

            $table->index(['client_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('gateway', 30)->default('zarinpal');
            $table->string('authority', 120)->unique();
            $table->string('ref_id', 100)->nullable();
            $table->string('card_pan', 30)->nullable();
            $table->string('status', 20)->default('init')->index(); // init | verified | failed
            $table->json('raw_callback')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('client_form_fields', function (Blueprint $table) {
            $table->string('field_key', 50)->primary();
            $table->string('label', 80);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_form_fields');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('orders');
    }
};
