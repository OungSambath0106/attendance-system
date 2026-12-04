<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::table('attendances')->whereRaw("requires_review <> CASE WHEN clock_out_method = 'automatic' THEN 1 ELSE 0 END")->exists()) {
            throw new RuntimeException('Some attendance review flags differ from their clock-out methods. Review those records before migrating.');
        }
        Schema::table('notifications', fn (Blueprint $table) => $table->timestamp('dismissed_at')->nullable());
        Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn('requires_review'));
    }

    public function down(): void
    {
        Schema::table('attendances', fn (Blueprint $table) => $table->boolean('requires_review')->default(false));
        DB::table('attendances')->where('clock_out_method', 'automatic')->update(['requires_review' => true]);
        Schema::table('notifications', fn (Blueprint $table) => $table->dropColumn('dismissed_at'));
    }
};
