<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ContentSync\Importer;
use App\Services\ContentSync\RemoteSource;
use App\Services\ContentSync\Snapshot;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContentSyncTest extends TestCase
{
    private string $temporary;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();
        // Isolated content schema; historical unrelated migrations require MariaDB.
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ], 'app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        DB::purge();
        foreach ([
            '0001_01_01_000000_create_users_table',
            '2026_10_03_000002_create_permission_tables',
            '2026_10_03_180000_create_catalog_content_and_seo_redirects',
            '2026_10_05_230000_create_hero_slides_table',
            '2026_10_05_233000_make_hero_slides_reusable',
            '2026_10_05_234500_add_gallery_to_posts',
            '2026_10_08_170000_create_page_blocks_table',
            '2026_10_08_220000_create_hero_preferences_table',
            '2026_10_09_150000_add_catalog_category_image',
            '2026_10_09_170000_create_cms_service_topics',
            '2026_11_27_120000_add_display_order_to_catalog_items',
        ] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        $this->temporary = sys_get_temp_dir().'/gaspronal-sync-test-'.Str::uuid();
        File::ensureDirectoryExists($this->temporary.'/public');
        $this->app->useStoragePath($this->temporary.'/storage');
        $this->app->usePublicPath($this->temporary.'/public');
        Storage::fake('public');
        $this->root = User::create(['name' => 'Root', 'email' => 'root@example.test', 'password' => 'test-password']);
        $this->root->assignRole(Role::findOrCreate('root', 'api'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporary);
        parent::tearDown();
    }

    public function test_access_requires_root_and_login_uses_existing_password(): void
    {
        $this->get('/content-sync')->assertOk()->assertSee('Acceso exclusivo para root');
        $this->get('/content-sync/runs/'.Str::uuid())->assertRedirect('/content-sync');
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password']);
        $admin->assignRole(Role::findOrCreate('admin', 'api'));
        $this->actingAs($admin, 'web')->post('/content-sync/export')->assertForbidden();
        auth('web')->logout();
        $this->post('/content-sync/login', ['email' => $this->root->email, 'password' => 'invalid'])->assertSessionHasErrors('email');
        $this->post('/content-sync/login', ['email' => $this->root->email, 'password' => 'test-password'])->assertRedirect('/content-sync');
        $this->assertAuthenticatedAs($this->root, 'web');
        $this->get('/content-sync')->assertOk()->assertSee('Generar clave');
        $this->assertDatabaseCount('catalog_items', 0);
    }

    public function test_export_token_expires_and_can_be_revoked_without_exposing_users(): void
    {
        $response = $this->actingAs($this->root, 'web')->post('/content-sync/export')->assertOk();
        $token = $response->viewData('exportKey');
        $this->getJson('/content-sync/export/manifest')->assertForbidden();
        $this->withToken($token)->getJson('/content-sync/export/manifest')->assertOk()
            ->assertJsonMissingPath('tables.users')->assertJsonMissingPath('tables.communication_providers');
        $this->post('/content-sync/revoke')->assertRedirect();
        $this->withToken($token)->getJson('/content-sync/export/manifest')->assertForbidden();
        $token = $this->post('/content-sync/export')->viewData('exportKey');
        $path = app(Snapshot::class)->root().'/exports/'.hash('sha256', $token).'.json';
        $data = json_decode(File::get($path), true);
        $data['expires'] = time() - 1;
        app(Snapshot::class)->write($path, $data);
        $this->withToken($token)->getJson('/content-sync/export/manifest')->assertGone();
    }

    private function fixture(bool $media = true): array
    {
        $tables = app(Snapshot::class)->rows();
        $tables['catalog_categories'][] = ['id' => 10, 'name' => 'Cocinas actualizadas', 'slug' => 'cocinas',
            'description' => null, 'is_active' => 1, 'image_url' => null, 'created_at' => '2026-10-01 00:00:00', 'updated_at' => '2026-12-20 00:00:00'];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aXwAAAABJRU5ErkJggg==');
        $image = '/api/catalog-media/20/photo.png';
        $tables['catalog_items'][] = ['id' => 20, 'category_id' => 10, 'type' => 'product', 'name' => 'Producto actualizado', 'slug' => 'cocina-industrial',
            'status' => 'published', 'gallery' => json_encode($media ? [$image, 'https://cdn.example.test/external.jpg'] : []),
            'created_at' => '2026-10-01 00:00:00', 'updated_at' => '2026-12-20 00:00:00', 'display_order' => 3];
        $tables['post_categories'][] = ['id' => 6, 'name' => 'Notas', 'slug' => 'notas', 'is_active' => 1];
        $tables['cms_service_topics'][] = ['id' => 7, 'name' => 'Mantenimiento', 'slug' => 'mantenimiento', 'is_active' => 1];
        $tables['posts'][] = ['id' => 8, 'category_id' => 6, 'service_topic_id' => 7, 'title' => 'Artículo', 'slug' => 'articulo', 'status' => 'published'];
        $tables['hero_slides'][] = ['id' => 4, 'section_key' => 'home.hero', 'seed_key' => null, 'option' => 1,
            'title' => 'Nuevo hero', 'sort_order' => 2, 'is_active' => 1, 'image_url' => 'https://cdn.example.test/banner.jpg'];
        $tables['hero_preferences'][] = ['section_key' => 'home.hero', 'active_option' => 1];
        $tables['page_blocks'][] = ['id' => 2, 'page_key' => 'home', 'block_key' => 'main', 'label' => 'Inicio', 'content' => json_encode(['image' => $media ? $image : null])];
        $tables['seo_redirects'][] = ['id' => 3, 'source_path' => '/2019/viejo', 'target_path' => '/productos/cocina-industrial', 'status_code' => 301];
        $manifest = ['format' => 'gaspronal-content-v1', 'tables' => $tables, 'warnings' => [], 'media' => $media ? [
            ['url' => $image, 'disk' => 'storage', 'path' => 'catalog/20/photo.png', 'size' => strlen($png), 'sha256' => hash('sha256', $png)],
        ] : []];
        $remote = Mockery::mock(RemoteSource::class)->makePartial();
        $remote->shouldReceive('download')->andReturnUsing(function ($source, $token, $endpoint, $target) use ($manifest, $png): void {
            File::put($target, $endpoint === 'manifest' ? json_encode($manifest) : $png);
        });
        $this->app->instance(RemoteSource::class, $remote);
        DB::table('catalog_categories')->insert(['id' => 100, 'name' => 'Destino', 'slug' => 'cocinas', 'updated_at' => '2026-12-23 00:00:00']);
        DB::table('catalog_items')->insert(['id' => 200, 'category_id' => 100, 'type' => 'product', 'name' => 'Destino', 'slug' => 'cocina-industrial']);
        DB::table('catalog_items')->insert(['id' => 201, 'category_id' => 100, 'type' => 'product', 'name' => 'Exclusivo', 'slug' => 'exclusivo']);

        return $manifest;
    }

    public function test_import_remaps_relations_images_and_order_and_is_repeatable(): void
    {
        $this->fixture();
        $importer = app(Importer::class);
        $id = $importer->prepare('https://old.example.test', str_repeat('a', 64), $this->root->id);
        $this->actingAs($this->root, 'web')->get('/content-sync/runs/'.$id)->assertOk()->assertSee('Destino más reciente');
        $this->get('/content-sync/runs/'.$id.'/backup')->assertDownload();
        $this->postJson('/content-sync/runs/'.$id.'/step', [])->assertUnprocessable();
        $state = $importer->step($id, $this->root->id);
        $this->assertSame('copying', $state['status']);
        $this->assertSame('Destino', DB::table('catalog_items')->where('id', 200)->value('name'));
        $state = $importer->step($id, $this->root->id);
        $this->assertSame('completed', $state['status']);
        $this->assertArrayNotHasKey('token', $state);
        $product = DB::table('catalog_items')->where('id', 200)->first();
        $this->assertSame(100, $product->category_id);
        $this->assertSame(3, $product->display_order);
        $this->assertSame('Producto actualizado', $product->name);
        $gallery = json_decode($product->gallery, true);
        $this->assertStringStartsWith('/api/catalog-media/200/sync-', $gallery[0]);
        $this->assertSame('https://cdn.example.test/external.jpg', $gallery[1]);
        Storage::disk('public')->assertExists('catalog/200/'.basename($gallery[0]));
        $post = DB::table('posts')->first();
        $this->assertSame(DB::table('post_categories')->value('id'), $post->category_id);
        $this->assertSame(DB::table('cms_service_topics')->value('id'), $post->service_topic_id);
        $this->assertSame($gallery[0], json_decode(DB::table('page_blocks')->value('content'), true)['image']);
        $this->assertSame('completed', $importer->step($id, $this->root->id)['status']);
        $id2 = $importer->prepare('https://old.example.test', str_repeat('a', 64), $this->root->id);
        $importer->step($id2, $this->root->id);
        $importer->step($id2, $this->root->id);
        $this->assertDatabaseCount('catalog_items', 2);
        $this->assertDatabaseCount('hero_slides', 1);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_destination_edits_after_preview_block_import(): void
    {
        $this->fixture(false);
        $id = app(Importer::class)->prepare('https://old.example.test', str_repeat('a', 64), $this->root->id);
        DB::table('catalog_items')->where('id', 200)->update(['name' => 'Edición posterior']);
        $this->actingAs($this->root, 'web')->postJson('/content-sync/runs/'.$id.'/step', ['confirm' => true])->assertStatus(409);
        $this->assertDatabaseCount('posts', 0);
        $this->assertSame('Edición posterior', DB::table('catalog_items')->where('id', 200)->value('name'));
    }

    public function test_failed_write_rolls_back_all_content_tables(): void
    {
        $this->fixture(false);
        $importer = app(Importer::class);
        $id = $importer->prepare('https://old.example.test', str_repeat('a', 64), $this->root->id);
        $state = $importer->state($id, $this->root->id);
        $state['tables']['posts'][0]['category_id'] = 9999;
        app(Snapshot::class)->write($importer->directory($id).'/state.json', $state);
        try {
            $importer->step($id, $this->root->id);
            $this->fail('Expected foreign key failure');
        } catch (QueryException) {
            $this->assertSame('Destino', DB::table('catalog_categories')->where('id', 100)->value('name'));
            $this->assertSame('Destino', DB::table('catalog_items')->where('id', 200)->value('name'));
            $this->assertDatabaseCount('post_categories', 0);
        }
    }

    public function test_snapshot_discovers_nested_media_and_skips_external_images(): void
    {
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aXwAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('catalog/20/photo.png', $image);
        DB::table('page_blocks')->insert(['page_key' => 'home', 'block_key' => 'media', 'label' => 'Media',
            'content' => json_encode(['nested' => ['gallery' => ['/api/catalog-media/20/photo.png', 'https://cdn.example.test/images/external.png']]])]);
        $snapshot = app(Snapshot::class)->capture(['https://backend.example.test']);
        $this->assertCount(1, $snapshot['media']);
        $this->assertSame(hash('sha256', $image), $snapshot['media'][0]['sha256']);
    }

    public function test_private_sources_and_path_traversal_are_rejected(): void
    {
        try {
            app(RemoteSource::class)->download('https://127.0.0.1', str_repeat('a', 64), 'manifest', $this->temporary.'/x', 10);
            $this->fail('Private IP must be rejected');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->expectException(HttpException::class);
        app(Snapshot::class)->file('assets', 'images/../secret.png');
    }

    public function test_download_sends_token_in_header_and_rejects_redirects(): void
    {
        $sentOptions = [];
        Http::fake(function ($request, $options) use (&$sentOptions) {
            $sentOptions = $options;

            return Http::response('', 302, ['Location' => 'https://127.0.0.1/']);
        });
        try {
            app(RemoteSource::class)->download('https://93.184.216.34', str_repeat('a', 64), 'manifest', $this->temporary.'/x', 1024);
            $this->fail('Redirect must be rejected');
        } catch (ValidationException) {
            Http::assertSent(fn ($request) => $request->url() === 'https://93.184.216.34/content-sync/export/manifest'
                && $request->hasHeader('Authorization', 'Bearer '.str_repeat('a', 64)));
            $this->assertFalse($sentOptions['allow_redirects']);
            $this->assertSame(['93.184.216.34:443:93.184.216.34'], $sentOptions['curl'][CURLOPT_RESOLVE]);
            $this->assertFileDoesNotExist($this->temporary.'/x');
        }
    }

    public function test_import_state_and_backup_are_owner_restricted(): void
    {
        $this->fixture(false);
        $id = app(Importer::class)->prepare('https://old.example.test', str_repeat('a', 64), $this->root->id);
        $other = User::create(['name' => 'Other root', 'email' => 'other@example.test', 'password' => 'password']);
        $other->assignRole('root');
        $this->actingAs($other, 'web')->get('/content-sync/runs/'.$id.'/backup')->assertForbidden();
        $this->postJson('/content-sync/runs/'.$id.'/step', ['confirm' => true])->assertForbidden();
        $this->assertSame('Destino', DB::table('catalog_items')->where('id', 200)->value('name'));
    }

    public function test_source_media_mutation_does_not_publish_partial_content(): void
    {
        $this->fixture();
        $importer = app(Importer::class);
        $id = $importer->prepare('https://old.example.test', str_repeat('a', 64), $this->root->id);
        $state = $importer->state($id, $this->root->id);
        $state['media'][0]['sha256'] = str_repeat('0', 64);
        app(Snapshot::class)->write($importer->directory($id).'/state.json', $state);
        $this->actingAs($this->root, 'web')->postJson('/content-sync/runs/'.$id.'/step', ['confirm' => true])->assertUnprocessable();
        $this->assertSame('Destino', DB::table('catalog_items')->where('id', 200)->value('name'));
        $this->assertDatabaseCount('posts', 0);
        $this->assertSame(0, $importer->state($id, $this->root->id)['cursor']);
    }

    public function test_close_disables_all_routes_including_export(): void
    {
        $this->actingAs($this->root, 'web')->post('/content-sync/close')->assertOk();
        $this->get('/content-sync')->assertGone();
        $this->withToken(str_repeat('a', 64))->getJson('/content-sync/export/manifest')->assertGone();
    }
}
