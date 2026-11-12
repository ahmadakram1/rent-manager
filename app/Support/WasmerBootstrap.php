<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WasmerBootstrap
{
    public static function ensure(): void
    {
        if (! filter_var((string) env('WASMER_AUTO_MIGRATE', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        foreach ([
            storage_path('app/private'),
            storage_path('app/public'),
            storage_path('framework/cache/data'),
            storage_path('framework/sessions'),
            storage_path('framework/views'),
            storage_path('logs'),
        ] as $directory) {
            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
        }

        $migrations = glob(database_path('migrations/*.php')) ?: [];
        sort($migrations);
        $stamp = md5(implode('|', array_map(basename(...), $migrations)));
        $flag = storage_path('framework/migrated');
        $applied = is_file($flag) ? trim((string) file_get_contents($flag)) : '';
        if ($applied !== $stamp) {
            try {
                Artisan::call('migrate', ['--force' => true]);
                file_put_contents($flag, $stamp);
            } catch (Throwable) {
                return;
            }
        }

        $password = (string) env('ADMIN_BOOTSTRAP_PASSWORD', '');
        if ($password === '' || ! Schema::hasTable('users') || User::query()->exists()) {
            return;
        }

        User::query()->create([
            'name' => 'المشرف',
            'username' => 'Admin',
            'password' => $password,
            'is_admin' => true,
        ]);
    }
}
