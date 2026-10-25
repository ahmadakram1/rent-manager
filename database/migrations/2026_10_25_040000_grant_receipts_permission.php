<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $users = DB::table('users')->where('is_admin', false)->get(['id', 'permissions']);

        foreach ($users as $user) {
            $permissions = json_decode((string) $user->permissions, true);
            if (! is_array($permissions)) {
                $permissions = [];
            }

            if (! in_array('collections', $permissions, true) || in_array('receipts', $permissions, true)) {
                continue;
            }

            $permissions[] = 'receipts';
            DB::table('users')->where('id', $user->id)->update([
                'permissions' => json_encode(array_values($permissions), JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    public function down(): void
    {
        $users = DB::table('users')->where('is_admin', false)->get(['id', 'permissions']);

        foreach ($users as $user) {
            $permissions = json_decode((string) $user->permissions, true);
            if (! is_array($permissions) || ! in_array('receipts', $permissions, true)) {
                continue;
            }

            DB::table('users')->where('id', $user->id)->update([
                'permissions' => json_encode(array_values(array_filter(
                    $permissions,
                    fn (mixed $permission) => $permission !== 'receipts',
                )), JSON_UNESCAPED_UNICODE),
            ]);
        }
    }
};
