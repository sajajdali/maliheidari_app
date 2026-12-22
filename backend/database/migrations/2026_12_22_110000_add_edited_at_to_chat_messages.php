<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $t) {
            $t->timestamp('edited_at')->nullable()->after('read_at');
            $t->string('deleted_by', 15)->nullable()->after('deleted_at'); // client | staff
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $t) {
            $t->dropColumn(['edited_at', 'deleted_by']);
        });
    }
};
