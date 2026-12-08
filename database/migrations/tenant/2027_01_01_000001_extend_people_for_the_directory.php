<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The person record of the directory (FR-DIR-001 to FR-DIR-007, ADR-0092 item 1): abbreviation,
 * colour tag, function, published profession, four phone numbers, the visibility flags, the archive
 * flag and who created and last changed the record. The e-mail addresses move to their own table,
 * in the order entered; the single address of phase P1 becomes the first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->string('abbreviation', 10)->nullable()->unique()->after('last_name');
            // One of the value colours `--value-1` to `--value-8`, or none.
            $table->unsignedTinyInteger('colour_tag')->nullable()->after('abbreviation');
            $table->string('function_label', 100)->nullable()->after('colour_tag');
            $table->string('published_profession', 100)->nullable()->after('function_label');
            $table->string('business_phone', 40)->nullable();
            $table->string('private_phone', 40)->nullable();
            $table->string('business_mobile', 40)->nullable();
            $table->string('private_mobile', 40)->nullable();
            $table->boolean('list_internally')->default(true);
            $table->boolean('list_publicly')->default(false);
            $table->boolean('show_on_website')->default(false);
            $table->boolean('archived')->default(false)->index();
            // Accounts are referenced without a foreign key, as on bookings: either may go first.
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->index(['last_name', 'first_name']);
        });
        Schema::create('person_emails', function (Blueprint $table): void {
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('address', 254);
            $table->primary(['person_id', 'position']);
            $table->index('address');
        });
        foreach (DB::table('people')->whereNotNull('email')->where('email', '<>', '')->get(['id', 'email']) as $row) {
            DB::table('person_emails')->insert(['person_id' => $row->id, 'position' => 1, 'address' => $row->email]);
        }
        Schema::table('people', function (Blueprint $table): void {
            $table->dropColumn('email');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->string('email', 254)->nullable();
        });
        foreach (DB::table('person_emails')->where('position', 1)->get(['person_id', 'address']) as $row) {
            DB::table('people')->where('id', $row->person_id)->update(['email' => $row->address]);
        }
        Schema::dropIfExists('person_emails');
        Schema::table('people', function (Blueprint $table): void {
            $table->dropIndex(['last_name', 'first_name']);
            $table->dropUnique(['abbreviation']);
            $table->dropIndex(['archived']);
            $table->dropColumn([
                'abbreviation', 'colour_tag', 'function_label', 'published_profession',
                'business_phone', 'private_phone', 'business_mobile', 'private_mobile',
                'list_internally', 'list_publicly', 'show_on_website', 'archived', 'created_by', 'updated_by',
            ]);
        });
    }
};
