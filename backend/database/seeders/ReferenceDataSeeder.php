<?php

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\Currency;
use App\Models\PropertyType;
use Illuminate\Database\Seeder;

/**
 * Baseline reference data for every environment. Uses firstOrCreate: re-seeding never
 * overwrites administrator edits. The student-housing category set was confirmed in Q5.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['EGP', 'Egyptian Pound', 'E£', 2],
            ['USD', 'US Dollar', '$', 2],
            ['EUR', 'Euro', '€', 2],
            ['SAR', 'Saudi Riyal', 'SAR', 2],
            ['AED', 'UAE Dirham', 'AED', 2],
        ] as [$code, $name, $symbol, $minor]) {
            Currency::firstOrCreate(['code' => $code], [
                'name' => $name, 'symbol' => $symbol, 'minor_unit' => $minor,
                // Only EGP is active by default; the supported set is an open question.
                'is_active' => $code === 'EGP',
            ]);
        }

        foreach ([
            ['apartment', 'Apartment', 'شقة'],
            ['studio', 'Studio', 'استوديو'],
            ['shared_room', 'Shared room', 'غرفة مشتركة'],
            ['private_room', 'Private room', 'غرفة خاصة'],
            ['shared_bed', 'Bed in shared room', 'سرير في غرفة مشتركة'],
        ] as $i => [$key, $name, $ar]) {
            PropertyType::firstOrCreate(['key' => $key], [
                'name' => $name, 'name_translations' => ['ar' => $ar], 'sort_order' => ($i + 1) * 10,
            ]);
        }

        // Retain legacy rows (and property references) while removing obsolete seed types from catalogs.
        PropertyType::query()->whereIn('key', ['villa', 'room', 'house', 'duplex'])->update(['is_active' => false]);

        foreach ([
            ['wifi', 'Wi-Fi', 'واي فاي', 'wifi', 'connectivity'],
            ['air_conditioning', 'Air conditioning', 'تكييف', 'snowflake', 'comfort'],
            ['heating', 'Heating', 'تدفئة', 'flame', 'comfort'],
            ['furnished_kitchen', 'Equipped kitchen', 'مطبخ مجهز', 'cooking-pot', 'interior'],
            ['balcony', 'Balcony', 'شرفة', 'door-open', 'interior'],
            ['elevator', 'Elevator', 'مصعد', 'arrow-up-down', 'building'],
            ['parking', 'Parking', 'موقف سيارات', 'car', 'building'],
            ['security', '24/7 security', 'حراسة على مدار الساعة', 'shield', 'building'],
            ['gym', 'Gym', 'صالة رياضية', 'dumbbell', 'building'],
            ['swimming_pool', 'Swimming pool', 'حمام سباحة', 'waves', 'building'],
            ['garden', 'Garden', 'حديقة', 'trees', 'outdoor'],
            ['washing_machine', 'Washing machine', 'غسالة', 'washing-machine', 'interior'],
            ['pets_allowed', 'Pets allowed', 'يسمح بالحيوانات الأليفة', 'paw-print', 'rules'],
            ['water_heater', 'Water heater', 'سخان مياه', 'droplets', 'comfort'],
        ] as $i => [$key, $name, $ar, $icon, $category]) {
            Amenity::firstOrCreate(['key' => $key], [
                'name' => $name, 'name_translations' => ['ar' => $ar], 'icon' => $icon,
                'category' => $category, 'sort_order' => ($i + 1) * 10,
            ]);
        }
    }
}
