<?php

use Database\Seeders\CambodiaPublicHolidaySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table): void {
            $table->boolean('is_cambodia_public')->default(false);
        });

        (new CambodiaPublicHolidaySeeder)->run(adoptExisting: true);
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table): void {
            $table->dropColumn('is_cambodia_public');
        });
    }
};
