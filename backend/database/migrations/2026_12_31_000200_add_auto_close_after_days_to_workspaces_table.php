<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            // Days a solved ticket waits for the customer before it closes for good. Null: never.
            $table->unsignedSmallInteger('auto_close_after_days')->nullable()->default(7)->after('auto_assign');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('auto_close_after_days');
        });
    }
};
