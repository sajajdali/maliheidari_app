<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Web-push devices of panel staff (new chat message alerts). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->text('endpoint');
            $t->char('endpoint_hash', 64)->unique();
            $t->string('public_key', 255);
            $t->string('auth_token', 255);
            $t->string('content_encoding', 20)->default('aes128gcm');
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->unsignedSmallInteger('failures')->default(0);
            $t->timestamps();
            $t->index('staff_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_push_subscriptions');
    }
};
