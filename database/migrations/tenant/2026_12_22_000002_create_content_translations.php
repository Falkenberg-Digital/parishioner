<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Translations of user-entered text (ADR-0060 item 3): one row per entity, field and language, with
 * who made it and a hash of the original it was made from. The original stays in its module's table;
 * entities are referenced without a foreign key, because they live in several modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_translations', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 40);
            $table->unsignedBigInteger('entity_id');
            $table->string('field', 40);
            $table->string('locale', 10);
            $table->text('text');
            $table->string('source', 10);
            $table->char('original_hash', 64);
            $table->unsignedBigInteger('saved_by')->nullable();
            $table->dateTime('saved_at');
            $table->unique(['entity_type', 'field', 'entity_id', 'locale']);
            $table->index(['entity_type', 'field', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_translations');
    }
};
