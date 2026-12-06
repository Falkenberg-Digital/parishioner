<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Splits `resources.approve` into `rooms.approve` and `equipment.approve` (ADR-0056 item 1): every
 * grant of the old key becomes a grant of each new key, with the same parishes, so nobody loses a
 * right.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(static function (): void {
            foreach (DB::table('account_permissions')->where('permission', 'resources.approve')->get(['id', 'account_id'])->all() as $grant) {
                $parishes = DB::table('account_permission_parishes')->where('account_permission_id', $grant->id)->pluck('parish_id')->all();
                foreach (['rooms.approve', 'equipment.approve'] as $permission) {
                    if (DB::table('account_permissions')->where('account_id', $grant->account_id)->where('permission', $permission)->exists()) {
                        continue;
                    }
                    $id = DB::table('account_permissions')->insertGetId(['account_id' => $grant->account_id, 'permission' => $permission]);
                    DB::table('account_permission_parishes')->insert(array_map(
                        static fn (mixed $parish): array => ['account_permission_id' => $id, 'parish_id' => $parish],
                        $parishes,
                    ));
                }
                DB::table('account_permissions')->where('id', $grant->id)->delete();
            }
        });
    }

    public function down(): void
    {
        DB::transaction(static function (): void {
            DB::table('account_permissions')->where('permission', 'equipment.approve')->delete();
            DB::table('account_permissions')->where('permission', 'rooms.approve')->update(['permission' => 'resources.approve']);
        });
    }
};
