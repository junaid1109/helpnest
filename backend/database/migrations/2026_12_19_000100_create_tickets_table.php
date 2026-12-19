<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            // Last ticket number handed out; incremented under a row lock.
            $table->unsignedInteger('ticket_counter')->default(0)->after('settings');
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('subject');
            $table->string('status', 20)->default('open');
            $table->string('priority', 20)->default('normal');
            $table->unsignedTinyInteger('priority_weight')->default(2);
            $table->string('channel', 20)->default('web');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('solved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['workspace_id', 'number']);
            $table->index(['workspace_id', 'status', 'priority_weight']);
            $table->index(['workspace_id', 'assignee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('ticket_counter');
        });
    }
};
