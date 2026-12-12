<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 64);
            $table->string('subject_item_id', 64)->nullable();
            $table->string('key', 256)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->dateTime('recorded_at', 6);
            $table->decimal('number', 18, 4)->nullable();
            $table->string('text', 512)->nullable();
            $table->json('data');
            $table->string('actor_id', 128)->nullable();
            $table->dateTime('expires_at', 6)->nullable();

            $table->index(['kind', 'subject_item_id', 'occurred_at']);
            $table->index(['kind', 'key', 'occurred_at']);
            $table->index(['kind', 'number']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
