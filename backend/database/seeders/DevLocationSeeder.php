<?php

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Database\Seeder;

/**
 * DEMO locations for local development only. Real launch locations are an open
 * question (Q3) and must be loaded deliberately, not through this seeder.
 */
class DevLocationSeeder extends Seeder
{
    public function run(): void
    {
        $egypt = $this->make(null, LocationType::Country, 'Egypt', 'مصر', 'egypt', 26.8206, 30.8025);

        $cairo = $this->make($egypt, LocationType::City, 'Cairo', 'القاهرة', 'cairo', 30.0444, 31.2357);
        $this->make($cairo, LocationType::District, 'Maadi', 'المعادي', 'maadi', 29.9602, 31.2569);
        $this->make($cairo, LocationType::District, 'Nasr City', 'مدينة نصر', 'nasr-city', 30.0561, 31.3301);

        $giza = $this->make($egypt, LocationType::City, 'Giza', 'الجيزة', 'giza', 30.0131, 31.2089);
        $this->make($giza, LocationType::District, 'Dokki', 'الدقي', 'dokki', 30.0384, 31.2118);

        $this->make($egypt, LocationType::City, 'Alexandria', 'الإسكندرية', 'alexandria', 31.2001, 29.9187);
        $this->make($egypt, LocationType::City, 'Faiyum', 'الفيوم', 'faiyum', 29.3084, 30.8428);
    }

    private function make(?Location $parent, LocationType $type, string $name, string $ar, string $slug, float $lat, float $lng): Location
    {
        return Location::firstOrCreate(
            ['parent_id' => $parent?->id, 'slug' => $slug],
            ['type' => $type, 'name' => $name, 'name_translations' => ['ar' => $ar], 'latitude' => $lat, 'longitude' => $lng],
        );
    }
}
