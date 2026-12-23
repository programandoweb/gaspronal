<?php

namespace App\Services\ContentSync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class Snapshot
{
    // Deliberately excludes users, credentials, integrations, CRM and operational tables.
    public const KEYS = [
        'catalog_categories' => ['slug'],
        'post_categories' => ['slug'],
        'cms_service_topics' => ['slug'],
        'catalog_items' => ['slug'],
        'posts' => ['slug'],
        'hero_slides' => ['seed_key'],
        'hero_preferences' => ['section_key'],
        'page_blocks' => ['page_key', 'block_key'],
        'seo_redirects' => ['source_path'],
    ];

    public function rows(bool $lock = false): array
    {
        $tables = [];
        foreach (self::KEYS as $table => $keys) {
            $query = DB::table($table)->orderBy($table === 'hero_preferences' ? 'section_key' : 'id');
            if ($lock) {
                $query->lockForUpdate();
            }
            $tables[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
        }

        return $tables;
    }

    public function capture(array $origins): array
    {
        $tables = DB::transaction(fn () => $this->rows());
        $media = [];
        $warnings = [];
        $hosts = array_filter(array_map(fn ($url) => parse_url($url, PHP_URL_HOST), $origins));
        foreach ($tables as $rows) {
            foreach ($rows as $row) {
                foreach ($row as $value) {
                    if (! is_string($value)) {
                        continue;
                    }
                    // JSON decoding makes escaped gallery URLs and nested page blocks discoverable.
                    $this->collect(json_decode($value, true) ?? $value, $hosts, $media, $warnings);
                }
            }
        }

        return ['format' => 'gaspronal-content-v1', 'created_at' => now()->toIso8601String(),
            'tables' => $tables, 'media' => array_values($media), 'warnings' => array_values(array_unique($warnings))];
    }

    private function collect(mixed $value, array $hosts, array &$media, array &$warnings): void
    {
        if (is_array($value)) {
            foreach ($value as $child) {
                $this->collect($child, $hosts, $media, $warnings);
            }

            return;
        }
        if (! is_string($value)) {
            return;
        }
        preg_match_all('~(?:(?:https?:)?//[a-zA-Z0-9.\-:]+)?/(?:api/(?:v1/)?(?:catalog-media|post-media|category-media|heroes/media|catalog/items|catalog/categories|content/posts)/|images/|storage/)[a-zA-Z0-9_./%\-]+~', $value, $matches);
        foreach ($matches[0] as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            if ($host && ! in_array($host, $hosts, true)) {
                continue;
            }
            $url = rtrim($url, '.');
            $path = rawurldecode(parse_url($url, PHP_URL_PATH));
            if (! preg_match('/\.(?:jpe?g|png|webp|gif|avif)$/i', $path)) {
                continue;
            }
            $location = $this->location($path);
            if (! $location) {
                continue;
            }
            [$disk, $relative] = $location;
            $file = $this->file($disk, $relative);
            if (! is_file($file)) {
                // Static frontend images can legitimately be absent from Laravel's public directory.
                abort_unless($disk === 'assets' && ! str_starts_with($relative, 'images/uploads/'), 422,
                    'Falta un archivo referenciado en el origen: '.$path);
                $warnings[] = 'Imagen estática no incluida (verificar en el frontend): '.$path;

                continue;
            }
            $media[$url] = ['url' => $url, 'disk' => $disk, 'path' => $relative,
                'size' => filesize($file), 'sha256' => hash_file('sha256', $file)];
        }
    }

    public function location(string $urlPath): ?array
    {
        $patterns = [
            '~^/api/catalog-media/(\d+)/([\w.\-]+)$~' => 'catalog/$1/$2',
            '~^/api/post-media/(\d+)/([\w.\-]+)$~' => 'posts/$1/$2',
            '~^/api/category-media/(\d+)/([\w.\-]+)$~' => 'catalog/categories/$1/$2',
            '~^/api/v1/heroes/media/(\d+)/([\w.\-]+)$~' => 'heroes/$1/$2',
            '~^/api/v1/catalog/items/(\d+)/media/([\w.\-]+)$~' => 'catalog/$1/$2',
            '~^/api/v1/content/posts/(\d+)/media/([\w.\-]+)$~' => 'posts/$1/$2',
            '~^/api/v1/catalog/categories/(\d+)/image/([\w.\-]+)$~' => 'catalog/categories/$1/$2',
        ];
        foreach ($patterns as $pattern => $replacement) {
            if (preg_match($pattern, $urlPath)) {
                return ['storage', preg_replace($pattern, $replacement, $urlPath)];
            }
        }
        if (str_starts_with($urlPath, '/images/')) {
            return ['assets', substr($urlPath, 1)];
        }
        if (str_starts_with($urlPath, '/storage/')) {
            return ['storage', substr($urlPath, 9)];
        }

        return null;
    }

    public function file(string $disk, string $path): string
    {
        abort_unless(in_array($disk, ['storage', 'assets'], true)
            && preg_match('~^(?:[a-zA-Z0-9_\-]+/)*[a-zA-Z0-9_.\-]+\.(?:jpe?g|png|webp|gif|avif)$~i', $path)
            && ! str_contains($path, '..'), 422, 'Ruta de imagen no permitida.');
        $root = $disk === 'storage' ? Storage::disk('public')->path('') : public_path();
        File::ensureDirectoryExists($root);
        $file = rtrim($root, '/').'/'.$path;
        // Never follow symlinks outside the public media root, including a parent directory.
        $parent = dirname($file);
        while (! file_exists($parent) && $parent !== dirname($parent)) {
            $parent = dirname($parent);
        }
        abort_unless(str_starts_with((realpath($parent) ?: '').'/', rtrim(realpath($root) ?: $root, '/').'/'), 422);
        abort_if(is_link($file), 422);

        return $file;
    }

    public function write(string $path, array $data): void
    {
        File::ensureDirectoryExists(dirname($path), 0700);
        File::put($path.'.tmp', json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename($path.'.tmp', $path);
        chmod($path, 0600);
    }

    public function root(): string
    {
        return storage_path('app/private/content-sync');
    }
}
