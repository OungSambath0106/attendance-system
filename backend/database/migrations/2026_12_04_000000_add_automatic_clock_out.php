<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->boolean('is_auto_clock_out')->default(false);
            $table->boolean('is_missing_clock_out')->default(false);
            $table->dateTime('auto_clock_out_at')->nullable();
            $table->string('clock_out_method', 20)->nullable();
            $table->boolean('requires_review')->default(false);
            $table->string('auto_clock_out_reason', 255)->nullable();
            $table->index(['clock_out_at', 'attendance_date'], 'attendance_open_date');
        });
        Schema::table('attendance_logs', fn (Blueprint $table) => $table->string('ip_address', 45)->nullable()->change());

        $completed = DB::table('attendances')->whereNotNull('clock_out_at');
        (clone $completed)->whereExists(fn ($q) => $q->selectRaw('1')->from('attendance_corrections')
            ->whereColumn('attendance_id', 'attendances.id')->where('status', 'approved')
            ->whereNotNull('requested_clock_out_at')->whereColumn('requested_clock_out_at', 'attendances.clock_out_at'))
            ->update(['clock_out_method' => 'corrected']);
        $completed->whereNull('clock_out_method')->whereExists(fn ($q) => $q->selectRaw('1')->from('attendance_logs')
            ->whereColumn('attendance_id', 'attendances.id')->where('event_type', 'clock_out')->where('source', 'web')
            ->whereColumn('event_at', 'attendances.clock_out_at'))->update(['clock_out_method' => 'manual']);
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back automatic clock-out would discard attendance audit metadata.');
    }
};
