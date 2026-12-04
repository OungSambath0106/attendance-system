<?php
namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CambodiaPublicHolidaySeeder extends Seeder
{
    public function run(bool $adoptExisting = false): void
    {
        // Royal Government of Cambodia Sub-Decrees 167 (2026) and 198 (2027).
        $annual = [
            '01-01' => 'International New Year',
            '01-07' => 'Victory over Genocide Day',
            '03-08' => 'International Women’s Day',
            '04-14' => 'Khmer New Year',
            '04-15' => 'Khmer New Year',
            '04-16' => 'Khmer New Year',
            '05-14' => 'King Norodom Sihamoni’s Birthday',
            '06-18' => 'Queen Mother’s Birthday',
            '09-24' => 'Constitution Day',
            '10-15' => 'Commemoration of King Father Norodom Sihanouk',
            '10-29' => 'King Norodom Sihamoni’s Coronation Day',
            '11-09' => 'National Independence Day',
            '12-29' => 'Peace Day in Cambodia',
        ];
        $byYear = [
            2026 => [
                '05-01' => 'International Labour Day and Visak Bochea',
                '05-05' => 'Royal Ploughing Ceremony',
                '10-10' => 'Pchum Ben',
                '10-11' => 'Pchum Ben',
                '10-12' => 'Pchum Ben',
                '11-23' => 'Water Festival',
                '11-24' => 'Water Festival',
                '11-25' => 'Water Festival',
            ],
            2027 => [
                '05-01' => 'International Labour Day',
                '05-20' => 'Visak Bochea',
                '05-24' => 'Royal Ploughing Ceremony',
                '09-29' => 'Pchum Ben',
                '09-30' => 'Pchum Ben',
                '10-01' => 'Pchum Ben',
                '11-12' => 'Water Festival',
                '11-13' => 'Water Festival',
                '11-14' => 'Water Festival',
            ],
        ];

        DB::transaction(function () use ($annual, $byYear, $adoptExisting) {
            foreach ($byYear as $year => $dates) {
                foreach ($annual + $dates as $day => $name) {
                    $match = ['holiday_date' => "$year-$day", 'branch_id' => null, 'type' => 'public'];
                    if ($adoptExisting) {
                        $legacy = Holiday::where($match)->where('name', $name)->where('is_cambodia_public', false)
                            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('activity_logs')
                                ->whereColumn('activity_logs.subject_id', 'holidays.id')
                                ->where('subject_type', 'Holiday')->where('action', 'created'))
                            ->oldest('id')->first();
                        $legacy?->forceFill(['is_cambodia_public' => true])->save();
                    }
                    $holiday = Holiday::firstOrNew([...$match, 'is_cambodia_public' => true]);
                    if (!$holiday->exists) {
                        $holiday->forceFill([...$match, 'is_cambodia_public' => true, 'name' => $name])->save();
                    }
                }
            }
        });
    }
}
