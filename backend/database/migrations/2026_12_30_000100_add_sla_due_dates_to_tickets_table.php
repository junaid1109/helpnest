<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('first_response_due_at')->nullable()->after('first_responded_at');
            $table->timestamp('resolution_due_at')->nullable()->after('first_response_due_at');
            // The resolution clock stops while the team waits on the customer or the ticket is solved.
            $table->timestamp('sla_paused_at')->nullable()->after('resolution_due_at');
            $table->unsignedInteger('sla_paused_seconds')->default(0)->after('sla_paused_at');

            $table->index(['workspace_id', 'resolution_due_at']);
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'resolution_due_at']);
            $table->dropColumn(['first_response_due_at', 'resolution_due_at', 'sla_paused_at', 'sla_paused_seconds']);
        });
    }
};
