<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('dav_secret_hash', 64)->nullable();
        });
        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('name_key')->unique();
            $table->boolean('temporary')->default(false);
            $table->boolean('deleted')->default(false);
            $table->unsignedInteger('version')->default(0);
            $table->unsignedInteger('size')->default(0);
            $table->string('checksum', 64)->nullable();
            $table->string('saved_by')->nullable();
            $table->timestamps();
        });
        Schema::create('document_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->unsignedInteger('version');
            $table->string('event', 16);
            $table->unsignedInteger('size');
            $table->string('checksum', 64)->nullable();
            $table->longText('content')->nullable();
            $table->unsignedBigInteger('actor_id');
            $table->string('saved_by');
            $table->timestamp('created_at');
            $table->unique(['document_id', 'version']);
        });
        Schema::create('locks', function (Blueprint $table): void {
            $table->id();
            $table->string('owner')->nullable();
            $table->string('token')->unique();
            $table->integer('timeout');
            $table->integer('created');
            $table->integer('scope');
            $table->integer('depth');
            $table->string('uri')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locks');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('dav_secret_hash'));
    }
};
