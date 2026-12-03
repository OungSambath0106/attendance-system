<?php

use App\Services\OfficeScheduleService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\{Permission, Role};

return new class extends Migration {
    private const OLD_TABLES = ['shifts', 'shift_days', 'employee_shifts'];

    public function up(): void
    {
        foreach (self::OLD_TABLES as $table) {
            DB::table($table)->chunkById(200, function ($rows) use ($table) {
                foreach ($rows as $row) {
                    DB::table('settings')->updateOrInsert(['key' => "legacy_schedule.$table.$row->id"], [
                        'type' => 'json', 'value' => json_encode($row, JSON_THROW_ON_ERROR),
                    ]);
                }
            });
        }
        $id = DB::table('shifts')->where('name', 'Standard Office Schedule')->orderBy('id')->value('id');
        $days = OfficeScheduleService::defaults();
        foreach (DB::table('shift_days')->where('shift_id', $id)->get() as $row) {
            if (isset($days[$row->day_of_week - 1])) {
                $day = array_intersect_key((array) $row, $days[$row->day_of_week - 1]);
                $day['is_working_day'] = (bool) $day['is_working_day'];
                foreach (['start_time', 'end_time', 'break_start', 'break_end'] as $key) {
                    $day[$key] = $day[$key] === null ? null : substr($day[$key], 0, 5);
                }
                $days[$row->day_of_week - 1] = $day;
            }
        }
        DB::table('settings')->insert(['key' => 'office_schedule', 'type' => 'json', 'value' => json_encode($days, JSON_THROW_ON_ERROR)]);
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropForeign(['shift_id']);
        });
        Schema::table('attendances', function (Blueprint $table) {
            $table->renameColumn('shift_id', 'legacy_shift_id');
        });
        foreach (array_reverse(self::OLD_TABLES) as $table) {
            Schema::drop($table);
        }

        $permission = Permission::findOrCreate('office-schedule.manage', 'web');
        foreach (Role::where('guard_name', 'web')->whereIn('name', ['super_admin', 'hr_admin'])->get() as $role) {
            $role->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Schema::create('shifts', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->unsignedTinyInteger('day_of_week')->default(0);
            $table->boolean('is_working_day')->default(false);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->time('break_start')->nullable();
            $table->time('break_end')->nullable();
            $table->unsignedInteger('break_minutes')->default(0);
            $table->unsignedInteger('grace_minutes')->default(0);
            $table->unsignedInteger('early_leave_grace_minutes')->default(0);
            $table->unique(['shift_id','day_of_week']);
            $table->timestamps();
        });

        Schema::create('employee_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->index(['employee_id','effective_from','effective_to']);
            $table->timestamps();
        });
        foreach (self::OLD_TABLES as $table) {
            DB::table('settings')->where('key', 'like', "legacy_schedule.$table.%")->chunkById(200, function ($rows) use ($table) {
                DB::table($table)->insert($rows->map(fn ($row) => json_decode($row->value, true, flags: JSON_THROW_ON_ERROR))->all());
            });
        }
        Schema::table('attendances', function (Blueprint $table) {
            $table->renameColumn('legacy_shift_id', 'shift_id');
        });
        Schema::table('attendances', function (Blueprint $table) {
            $table->foreign('shift_id')->references('id')->on('shifts')->restrictOnDelete();
        });
        DB::table('settings')->where('key', 'office_schedule')->orWhere('key', 'like', 'legacy_schedule.%')->delete();
        Permission::where('name', 'office-schedule.manage')->where('guard_name', 'web')->first()?->delete();
    }
};
