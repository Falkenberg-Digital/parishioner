<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The delivery settings of each account, the change notices of each recipient and the release notes
 * each account has seen (FR-NTF, FR-USR-013 to FR-USR-015, ADR-0096 items 1, 5, 6, 9 and 14). A
 * notice holds per recipient the changed attributes it may read, as plain values; it is one per
 * account, booking and revision. Its booking is a number only: a notice outlives a deleted booking
 * and then shows that it is not available.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notice_preferences', function (Blueprint $table): void {
            $table->foreignId('account_id')->primary()->constrained('accounts')->cascadeOnDelete();
            $table->boolean('in_app')->default(true);
            $table->boolean('digest')->default(false);
            $table->string('alternative_email', 254)->nullable();
            $table->dateTime('last_digest_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at');
        });
        Schema::create('change_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedInteger('revision');
            $table->string('change', 20);
            // The changed attributes the recipient may read, by their names in the booking draft.
            $table->json('changes');
            $table->unsignedBigInteger('author_account_id')->nullable();
            $table->dateTime('changed_at');
            $table->boolean('in_inbox');
            // `suppressed`, `pending` or `sent`: the digest's part of the delivery.
            $table->string('digest_state', 12);
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at');
            $table->unique(['account_id', 'booking_id', 'revision'], 'change_notices_once');
            $table->index(['account_id', 'in_inbox', 'read_at']);
            $table->index(['account_id', 'digest_state']);
            $table->index('created_at');
        });
        Schema::create('release_note_views', function (Blueprint $table): void {
            $table->foreignId('account_id')->primary()->constrained('accounts')->cascadeOnDelete();
            $table->date('seen_through');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_note_views');
        Schema::dropIfExists('change_notices');
        Schema::dropIfExists('notice_preferences');
    }
};
