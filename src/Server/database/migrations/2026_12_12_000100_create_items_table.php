<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('owner_id', 128);
            $table->string('content_type', 100);
            $table->string('title', 500);
            $table->text('summary')->nullable();
            $table->longText('content')->nullable();
            $table->string('status', 16)->default('Draft');
            $table->string('visibility', 16)->default('Private');
            $table->string('slug', 256)->nullable();
            $table->string('language', 10)->default('en');
            $table->string('parent_id', 64)->nullable();
            $table->json('ancestor_ids');
            $table->integer('sort_order')->default(0);
            $table->json('metadata');
            $table->json('tags');
            $table->dateTime('published_at', 6)->nullable();
            $table->string('published_by', 128)->nullable();
            $table->dateTime('created_at', 6);
            $table->string('created_by', 128)->nullable();
            $table->dateTime('last_modified_at', 6);
            $table->string('last_modified_by', 128)->nullable();

            $table->index('owner_id');
            $table->index('slug');
            $table->index(['owner_id', 'content_type']);
            $table->index(['owner_id', 'created_at']);
            $table->index(['status', 'visibility']);
            $table->index('last_modified_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
