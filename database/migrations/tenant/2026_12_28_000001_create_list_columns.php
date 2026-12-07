<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The columns an account chose for a list instead of the list's own (FR-LST-063, ADR-0080
 * item 13). The table belongs to the module Lists; the account is referenced without a foreign
 * key, as elsewhere (ADR-0050), and the choice goes with its list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('list_columns', function (Blueprint $table): void {
            $table->unsignedBigInteger('account_id');
            $table->foreignId('list_id')->constrained('saved_lists')->cascadeOnDelete();
            // The names of the attributes, in the order they are shown.
            $table->json('columns');
            $table->primary(['account_id', 'list_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_columns');
    }
};
