<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_messages', function (Blueprint $table) {
            // The Message-ID of the email a message came from, to thread replies and skip repeats.
            $table->string('email_message_id', 255)->nullable()->after('body')->index();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropIndex(['email_message_id']);
            $table->dropColumn('email_message_id');
        });
    }
};
