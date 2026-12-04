<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        $tables = config('permission.table_names');
        DB::table($tables['permissions'])->whereIn('name', ['corrections.self', 'corrections.review'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Retired permissions and their assignments are intentionally left disabled.
    }
};
