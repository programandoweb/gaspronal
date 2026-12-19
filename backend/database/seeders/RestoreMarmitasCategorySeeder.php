<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use Illuminate\Database\Seeder;

class RestoreMarmitasCategorySeeder extends Seeder
{
    public function run(): void
    {
        // Se ejecuta una sola vez para restaurar la categoría sin alterar sus productos.
        CatalogCategory::query()
            ->where('slug', 'marmitas')
            ->update(['is_active' => true]);
    }
}
