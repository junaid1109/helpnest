<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_user', function (Blueprint $table) {
            // Members who are away (off sick, on leave) can step out of auto-assignment.
            $table->boolean('available')->default(true)->after('role');
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->boolean('auto_assign')->default(false)->after('business_hours');
            // Who got the last automatic ticket, so the next one goes to the member after them.
            $table->foreignId('round_robin_last_user_id')->nullable()->after('auto_assign')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('round_robin_last_user_id');
            $table->dropColumn('auto_assign');
        });

        Schema::table('workspace_user', function (Blueprint $table) {
            $table->dropColumn('available');
        });
    }
};
