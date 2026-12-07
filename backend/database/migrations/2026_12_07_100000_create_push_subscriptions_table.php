<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->string('platform', 20)->default('other'); // android | ios | desktop | other
            $table->string('browser', 40)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->boolean('standalone')->default(false);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->index('client_id');
        });

        Schema::create('push_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->unsignedBigInteger('push_subscription_id')->nullable();
            $table->string('category', 20);   // reminders | messages | chat | test
            $table->string('kind', 30)->nullable();
            $table->string('title', 190);
            $table->string('status', 12);     // sent | failed | expired | skipped
            $table->string('platform', 20)->nullable();
            $table->string('error', 255)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['client_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->json('push_prefs')->nullable()->after('chat_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('push_prefs');
        });
        Schema::dropIfExists('push_logs');
        Schema::dropIfExists('push_subscriptions');
    }
};
