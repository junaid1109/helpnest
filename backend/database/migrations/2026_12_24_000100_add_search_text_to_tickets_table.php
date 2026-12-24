<?php

use App\Support\TicketSearchText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            // Subject, customer and every message, lowercased. Rebuilt whenever one of them changes.
            $table->longText('search_text')->nullable();

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
                $table->fullText('search_text');
            }
        });

        // Fill the column for tickets that already exist.
        DB::table('tickets')->orderBy('id')->chunkById(200, function ($tickets) {
            foreach ($tickets as $ticket) {
                DB::table('tickets')->where('id', $ticket->id)->update([
                    'search_text' => TicketSearchText::build($ticket->id),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
                $table->dropFullText(['search_text']);
            }

            $table->dropColumn('search_text');
        });
    }
};
