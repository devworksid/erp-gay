<?php

namespace Database\Seeders;

use App\Models\Area;
use Illuminate\Database\Seeder;

class AreaSeeder extends Seeder
{
    public function run(): void
    {
        $areas = [
            ['name' => 'Kota Mojokerto', 'description' => null, 'is_active' => true],
            ['name' => 'Mojosari',       'description' => null, 'is_active' => true],
            ['name' => 'Sooko',          'description' => null, 'is_active' => true],
        ];

        foreach ($areas as $area) {
            Area::updateOrCreate(['name' => $area['name']], $area);
        }
    }
}

