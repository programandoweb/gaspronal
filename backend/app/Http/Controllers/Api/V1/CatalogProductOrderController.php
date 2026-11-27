<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ProductOrderRequest;
use App\Models\CatalogCategory;
use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CatalogProductOrderController extends Controller
{
    private function products(CatalogCategory $category): Builder
    {
        return CatalogItem::query()->where('category_id', $category->id)->where('type', 'product');
    }

    public function show(CatalogCategory $catalogCategory): JsonResponse
    {
        return response()->json([
            'data' => $this->products($catalogCategory)->inCategoryOrder()->get(['id', 'name', 'reference', 'status', 'slug', 'type']),
        ]);
    }

    public function update(ProductOrderRequest $request, CatalogCategory $catalogCategory): JsonResponse
    {
        $ids = array_map('intval', $request->validated('ids'));

        DB::transaction(function () use ($catalogCategory, $ids): void {
            $current = $this->products($catalogCategory)->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $submitted = $ids;
            sort($submitted);

            abort_unless($current === $submitted, 409, 'La lista de productos cambió o contiene productos de otra categoría. Vuelve a cargarla antes de ordenar.');

            foreach ($ids as $index => $id) {
                // Change only the position, not the product's editorial timestamps.
                DB::table('catalog_items')->where('id', $id)->update(['display_order' => $index + 1]);
            }
        });

        Log::info('Catalog product order updated', [
            'user_id' => $request->user()?->id,
            'category_id' => $catalogCategory->id,
            'product_count' => count($ids),
        ]);

        return response()->json(['ok' => true]);
    }
}
