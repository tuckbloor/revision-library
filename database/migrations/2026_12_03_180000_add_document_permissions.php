<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('document_role', 12)->nullable();
        });
        Schema::table('documents', function (Blueprint $table): void {
            $table->boolean('restricted')->default(false);
            $table->unsignedBigInteger('owner_id')->nullable();
        });
        Schema::create('document_permissions', function (Blueprint $table): void {
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('level', 8);
            $table->primary(['document_id', 'user_id']);
        });
        DB::table('users')->whereNotNull('dav_secret_hash')->update(['document_role' => 'editor']);
    }

    public function down(): void
    {
        Schema::dropIfExists('document_permissions');
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn(['restricted', 'owner_id']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('document_role'));
    }
};
