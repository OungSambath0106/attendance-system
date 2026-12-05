<?php

use Database\Seeders\OutsidePurposeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('outside_purposes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('name_kh', 150)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_remarks')->default(false);
            $table->timestamps();
        });
        Schema::create('outside_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('outside_purpose_id')->index()->constrained()->restrictOnDelete();
            $table->date('attendance_date')->index();
            $table->dateTime('submitted_at');
            $table->string('submission_type', 30)->index();
            $table->string('photo_path');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 10, 2);
            $table->dateTime('location_captured_at')->nullable();
            $table->text('remarks')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('request_id', 100)->unique();
            $table->timestamps();
        });
        Schema::table('attendances', fn (Blueprint $table) => $table->string('clock_in_method', 16)->nullable()->index());
        Schema::table('attendance_logs', function (Blueprint $table): void {
            $table->foreignId('outside_attendance_id')->nullable()->constrained()->restrictOnDelete();
        });
        DB::table('attendances')->whereNotNull('clock_in_at')->whereExists(function ($query) {
            $query->from('attendance_logs')->whereColumn('attendance_id', 'attendances.id')
                ->where('event_type', 'clock_in')->where('network_verified', true);
        })->update(['clock_in_method' => 'office']);
        (new OutsidePurposeSeeder)->run();
        (new RolePermissionSeeder)->grantOutsideAttendance();
    }

    public function down(): void
    {
        Schema::table('attendance_logs', fn (Blueprint $table) => $table->dropConstrainedForeignId('outside_attendance_id'));
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropIndex(['clock_in_method']);
            $table->dropColumn('clock_in_method');
        });
        Schema::dropIfExists('outside_attendances');
        Schema::dropIfExists('outside_purposes');
    }
};
