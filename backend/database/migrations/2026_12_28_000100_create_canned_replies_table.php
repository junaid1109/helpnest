<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canned_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            // Typed after a slash in the composer, e.g. "/refund".
            $table->string('shortcut', 40)->nullable();
            $table->text('body');
            $table->unsignedInteger('times_used')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'shortcut']);
            $table->index(['workspace_id', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canned_replies');
    }
};
