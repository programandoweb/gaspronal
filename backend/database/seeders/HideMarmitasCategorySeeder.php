<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use Illuminate\Database\Seeder;

class HideMarmitasCategorySeeder extends Seeder
{
    public function run(): void
    {
        // Se ejecuta una sola vez para permitir su reactivación posterior desde el dashboard.
        CatalogCategory::query()
            ->where('slug', 'marmitas')
            ->update(['is_active' => false]);
    }
}
