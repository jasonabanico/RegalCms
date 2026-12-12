<?php

use App\Search\SlotKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_documents', function (Blueprint $table) {
            $table->id();
            $table->string('site_key', 64);
            $table->string('item_id', 64);
            $table->string('language', 16)->default('en');
            $table->string('content_type', 64);
            $table->string('slug', 256)->default('');
            $table->string('url', 1024)->default('');
            $table->string('title', 512);
            $table->text('summary')->nullable();
            $table->string('image_url', 1024)->nullable();
            $table->longText('search_text');
            $table->double('latitude')->nullable();
            $table->double('longitude')->nullable();
            $table->double('boost')->default(1);
            $table->string('visibility', 16)->default('public');
            $table->string('access_key', 128)->nullable();
            $table->dateTime('published_at', 6);
            $table->dateTime('updated_at', 6);
            $table->json('extras');

            // Generic filter slots. Term slots are JSON string arrays; `php artisan search:indexes`
            // adds a multi-valued index to each slot a schema uses.
            foreach (SlotKind::Term->columns() as $c) {
                $table->json($c)->nullable();
            }
            foreach (SlotKind::Number->columns() as $c) {
                $table->decimal($c, 18, 4)->nullable();
            }
            foreach (SlotKind::Date->columns() as $c) {
                $table->dateTime($c, 6)->nullable();
            }
            foreach (SlotKind::Flag->columns() as $c) {
                $table->boolean($c)->nullable();
            }

            $table->unique(['site_key', 'item_id', 'language']);
            $table->index(['site_key', 'content_type', 'published_at']);
            $table->index(['site_key', 'visibility']);
            $table->index(['latitude', 'longitude']);
            $table->fullText(['title', 'search_text'], 'search_documents_fulltext');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_documents');
    }
};
