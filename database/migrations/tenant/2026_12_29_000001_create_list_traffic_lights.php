<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The traffic light an account keeps on a list (FR-LST-066 to FR-LST-075, ADR-0083): its
 * conditions on the hit count and whether it hides at zero hits. The table belongs to the module
 * Lists; the account is referenced without a foreign key, as elsewhere (ADR-0050), and the light
 * goes with its list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('list_traffic_lights', function (Blueprint $table): void {
            $table->unsignedBigInteger('account_id');
            $table->foreignId('list_id')->constrained('saved_lists')->cascadeOnDelete();
            // The conditions: a lower boundary, a colour and a label each.
            $table->json('conditions');
            $table->boolean('hide_at_zero')->default(false);
            $table->primary(['account_id', 'list_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_traffic_lights');
    }
};
