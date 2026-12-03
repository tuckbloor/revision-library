<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_editor_sessions', function (Blueprint $table): void {
            $table->unsignedInteger('saved_version')->default(0);
        });

        DB::table('document_editor_sessions')->update([
            'saved_version' => DB::table('documents')->select('version')
                ->whereColumn('documents.id', 'document_editor_sessions.document_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('document_editor_sessions', fn (Blueprint $table) => $table->dropColumn('saved_version'));
    }
};
