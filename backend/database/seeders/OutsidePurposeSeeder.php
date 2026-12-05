<?php

namespace Database\Seeders;

use App\Models\OutsidePurpose;
use Illuminate\Database\Seeder;

class OutsidePurposeSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['Valuation Site Visit', 'ចុះពិនិត្យទីតាំងវាយតម្លៃ'],
            ['Client Meeting', 'ជួបអតិថិជន'],
            ['Bank Meeting', 'ជួបធនាគារ'],
            ['Property Inspection', 'ចុះត្រួតពិនិត្យអចលនទ្រព្យ'],
            ['Document Collection', 'ប្រមូលឯកសារ'],
            ['Business Appointment', 'ការណាត់ជួបអាជីវកម្ម'],
            ['Other', 'ផ្សេងៗ'],
        ];
        foreach ($defaults as [$name, $khmer]) {
            OutsidePurpose::firstOrCreate(['name' => $name], ['name_kh' => $khmer, 'requires_remarks' => $name === 'Other']);
        }
    }
}
