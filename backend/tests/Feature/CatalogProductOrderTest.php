<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CatalogProductOrderTest extends TestCase
{
    use RefreshDatabase;

    private function category(string $slug): CatalogCategory
    {
        return CatalogCategory::create(['name' => $slug, 'slug' => $slug]);
    }

    private function product(CatalogCategory $category, string $slug, string $status = 'published', string $type = 'product'): CatalogItem
    {
        return CatalogItem::create([
            'category_id' => $category->id, 'name' => $slug, 'slug' => $slug,
            'type' => $type, 'status' => $status, 'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    private function editor(bool $manage = true): User
    {
        $user = User::create(['name' => 'Editor', 'email' => 'catalog-editor@example.com', 'password' => 'password']);
        $user->givePermissionTo(Permission::findOrCreate('catalog.view', 'api'));
        if ($manage) $user->givePermissionTo(Permission::findOrCreate('catalog.manage', 'api'));

        return $user;
    }

    public function test_manual_order_persists_across_public_pages_without_affecting_other_categories_or_general_catalog(): void
    {
        $category = $this->category('asadores');
        $other = $this->category('hornos');
        $first = $this->product($category, 'first');
        $second = $this->product($category, 'second');
        $draft = $this->product($category, 'draft', 'draft');
        $service = $this->product($category, 'service', 'published', 'service');
        $outside = $this->product($other, 'outside');
        $newestOutside = $this->product($other, 'newest-outside');
        $public = '/api/v1/catalog/public/items?category=asadores&per_page=1';
        $endpoint = "/api/v1/catalog/categories/{$category->id}/product-order";

        $this->getJson($public)->assertOk()->assertJsonPath('data.0.id', $second->id);
        $this->actingAs($this->editor(), 'api');
        $this->getJson($endpoint)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.id', $draft->id);
        $this->putJson($endpoint, ['ids' => [$first->id, $draft->id, $second->id]])->assertOk();
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.0.id', $first->id);
        $this->getJson($public)->assertOk()->assertJsonPath('data.0.id', $first->id);
        $this->getJson($public.'&page=2')->assertOk()->assertJsonPath('data.0.id', $second->id);
        $this->getJson('/api/v1/catalog/public/items?category=hornos')->assertOk()->assertJsonPath('data.0.id', $newestOutside->id);
        $this->getJson('/api/v1/catalog/public/items')->assertOk()->assertJsonPath('data.0.id', $newestOutside->id);
        $this->assertNull($service->fresh()->display_order);
        $this->assertNull($outside->fresh()->display_order);
        $this->assertEquals($first->updated_at, $first->fresh()->updated_at);

        $new = $this->product($category, 'new');
        $this->getJson('/api/v1/catalog/public/items?category=asadores')->assertOk()->assertJsonPath('data.2.id', $new->id);
        $first->update(['category_id' => $other->id]);
        $this->assertNull($first->fresh()->display_order);
    }

    public function test_order_rejects_partial_foreign_or_duplicate_ids_without_changing_positions(): void
    {
        $category = $this->category('asadores');
        $first = $this->product($category, 'first');
        $second = $this->product($category, 'second');
        $foreign = $this->product($this->category('hornos'), 'foreign');
        $endpoint = "/api/v1/catalog/categories/{$category->id}/product-order";

        $this->actingAs($this->editor(), 'api');
        $this->putJson($endpoint, ['ids' => [$first->id]])->assertConflict();
        $this->putJson($endpoint, ['ids' => [$first->id, $foreign->id]])->assertConflict();
        $this->putJson($endpoint, ['ids' => [$first->id, $first->id]])->assertUnprocessable();
        $this->assertNull($first->fresh()->display_order);
        $this->assertNull($second->fresh()->display_order);
    }

    public function test_order_requires_manage_permission(): void
    {
        $category = $this->category('asadores');
        $endpoint = "/api/v1/catalog/categories/{$category->id}/product-order";

        $this->getJson($endpoint)->assertUnauthorized();
        $this->putJson($endpoint, ['ids' => [1]])->assertUnauthorized();
        $this->actingAs($this->editor(false), 'api');
        $this->getJson($endpoint)->assertForbidden();
        $this->putJson($endpoint, ['ids' => [1]])->assertForbidden();
    }
}
