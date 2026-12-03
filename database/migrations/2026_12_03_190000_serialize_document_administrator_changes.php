<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_account_guard', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('revision')->default(0);
        });

        DB::table('document_account_guard')->insert(['id' => 1]);
        if (! DB::table('users')->where('document_role', 'admin')->exists()) {
            $first = DB::table('users')->orderBy('id')->value('id');
            if ($first !== null) {
                DB::table('users')->where('id', $first)->update(['document_role' => 'admin']);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_account_guard');
    }
};
