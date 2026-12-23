<?php

namespace App\Services\ContentSync;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Importer
{
    public function __construct(private Snapshot $snapshot, private RemoteSource $remote) {}

    public function prepare(string $source, string $token, int $owner): string
    {
        $id = (string) Str::uuid();
        $dir = $this->directory($id);
        File::ensureDirectoryExists($dir, 0700);
        $this->remote->download($source, $token, 'manifest', $dir.'/manifest.json', 32 * 1024 * 1024);
        $manifest = json_decode(File::get($dir.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        abort_unless(($manifest['format'] ?? '') === 'gaspronal-content-v1'
            && is_array($manifest['tables'] ?? null) && is_array($manifest['media'] ?? null)
            && count($manifest['media']) <= 10000, 422, 'Formato de exportación incompatible.');
        $before = DB::transaction(fn () => $this->snapshot->rows());
        $maps = [];
        $stats = [];
        foreach (Snapshot::KEYS as $table => $keys) {
            $rows = $manifest['tables'][$table] ?? null;
            abort_unless(is_array($rows) && count($rows) <= 20000, 422, 'Falta una tabla del contenido: '.$table);
            $columns = Schema::getColumnListing($table);
            $nextId = max(array_column($before[$table], 'id') ?: [0]);
            $used = [];
            $byKey = [];
            $byFork = [];
            foreach ($before[$table] as $existing) {
                $byKey[$this->identity($existing, $keys)] = $existing;
                if (isset($existing['id']) && ! empty($existing['created_at'])) {
                    $byFork[$existing['id'].'|'.$existing['created_at']] = $existing;
                }
            }
            $stats[$table] = ['insert' => 0, 'update' => 0, 'newer_destination' => 0];
            foreach ($rows as $index => &$row) {
                abort_unless(is_array($row) && ! array_diff(array_keys($row), $columns), 422,
                    'Los esquemas no coinciden. Despliegue la misma revisión en ambos servidores.');
                foreach ($keys as $key) {
                    abort_unless(array_key_exists($key, $row), 422, 'Falta una clave de contenido.');
                }
                $originalId = $row['id'] ?? null;
                if ($table !== 'hero_preferences') {
                    abort_unless(is_int($originalId) && $originalId > 0, 422, 'ID de origen inválido.');
                    abort_if(isset($maps[$table][$originalId]), 422, 'ID de origen duplicado.');
                }
                if ($table === 'hero_slides' && empty($row['seed_key'])) {
                    $row['seed_key'] = 'sync-'.substr(hash('sha256', $source), 0, 24).'-'.$originalId;
                }
                $match = $byKey[$this->identity($row, $keys)] ?? null;
                // A shared creation timestamp recognizes renamed records from the database fork.
                $fork = $originalId && ! empty($row['created_at'])
                    ? ($byFork[$originalId.'|'.$row['created_at']] ?? null) : null;
                abort_if($match && $fork && $match !== $fork, 422,
                    'Identidad ambigua en '.$table.'. Revise slugs antes de importar.');
                $match ??= $fork;
                $targetId = $table === 'hero_preferences' ? $row['section_key'] : ($match['id'] ?? ++$nextId);
                abort_if(isset($used[$targetId]), 422, 'Dos registros apuntan al mismo destino en '.$table);
                $used[$targetId] = true;
                if ($originalId !== null) {
                    $maps[$table][$originalId] = $targetId;
                }
                $manifest['tables'][$table][$index] = $row;
                $stats[$table][$match ? 'update' : 'insert']++;
                if ($match && ($match['updated_at'] ?? '') > ($row['updated_at'] ?? '')) {
                    $stats[$table]['newer_destination']++;
                }
            }
            unset($row);
        }
        $rewrites = [];
        foreach ($manifest['media'] as &$media) {
            abort_unless(is_array($media) && is_string($media['url'] ?? null)
                && preg_match('/^[a-f0-9]{64}$/', $media['sha256'] ?? '')
                && is_int($media['size'] ?? null) && $media['size'] >= 0 && $media['size'] <= 16 * 1024 * 1024, 422, 'Imagen inválida o mayor de 16 MB.');
            $this->snapshot->file($media['disk'], $media['path']);
            abort_unless($this->snapshot->location(rawurldecode(parse_url($media['url'], PHP_URL_PATH) ?: '')) === [$media['disk'], $media['path']], 422);
            [$targetDisk, $target, $url] = $this->mediaTarget($media, $maps);
            $media['target_disk'] = $targetDisk;
            $media['target'] = $target;
            $media['target_url'] = $url;
            $rewrites[$media['url']] = $url;
        }
        unset($media);
        $tables = [];
        foreach (Snapshot::KEYS as $table => $keys) {
            foreach ($manifest['tables'][$table] as $row) {
                if (isset($row['id'])) {
                    $row['id'] = $maps[$table][$row['id']];
                }
                if (isset($row['category_id'])) {
                    $parent = $table === 'posts' ? 'post_categories' : 'catalog_categories';
                    $row['category_id'] = $this->mapped($maps, $parent, $row['category_id']);
                }
                if (isset($row['service_topic_id'])) {
                    $row['service_topic_id'] = $this->mapped($maps, 'cms_service_topics', $row['service_topic_id']);
                }
                foreach ($row as $field => $value) {
                    if (is_string($value)) {
                        $decoded = json_decode($value, true);
                        $row[$field] = is_array($decoded)
                            ? json_encode($this->rewrite($decoded, $rewrites), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                            : strtr($value, $rewrites);
                    }
                }
                $tables[$table][] = $row;
            }
            $tables[$table] ??= [];
        }
        $this->snapshot->write($dir.'/backup.json', ['format' => 'gaspronal-content-backup-v1', 'tables' => $before]);
        $this->snapshot->write($dir.'/state.json', ['owner' => $owner, 'expires' => time() + 7200,
            'source' => $source, 'token' => Crypt::encryptString($token), 'stats' => $stats,
            'warnings' => $manifest['warnings'] ?? [], 'media' => $manifest['media'], 'tables' => $tables,
            'before_hash' => hash('sha256', json_encode($before)), 'cursor' => 0, 'status' => 'preview']);

        return $id;
    }

    private function identity(array $row, array $keys): string
    {
        return json_encode(array_map(fn ($key) => $row[$key], $keys), JSON_THROW_ON_ERROR);
    }

    private function mapped(array $maps, string $table, int $id): int
    {
        abort_unless(isset($maps[$table][$id]), 422, 'Referencia inexistente en '.$table);

        return $maps[$table][$id];
    }

    private function mediaTarget(array $media, array $maps): array
    {
        $path = $media['path'];
        $filename = 'sync-'.$media['sha256'].'.'.strtolower(pathinfo($path, PATHINFO_EXTENSION));
        foreach ([
            ['~^catalog/categories/(\d+)/~', 'catalog_categories', 'catalog/categories/', '/api/category-media/'],
            ['~^catalog/(\d+)/~', 'catalog_items', 'catalog/', '/api/catalog-media/'],
            ['~^posts/(\d+)/~', 'posts', 'posts/', '/api/post-media/'],
            ['~^heroes/(\d+)/~', 'hero_slides', 'heroes/', '/api/v1/heroes/media/'],
        ] as [$pattern, $table, $folder, $route]) {
            if ($media['disk'] === 'storage' && preg_match($pattern, $path, $match)) {
                $id = $this->mapped($maps, $table, (int) $match[1]);

                return ['storage', $folder.$id.'/'.$filename, $route.$id.'/'.$filename];
            }
        }
        $target = 'images/uploads/content-sync/'.$filename;

        return ['assets', $target, '/'.$target];
    }

    private function rewrite(mixed $value, array $rewrites): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($child) => $this->rewrite($child, $rewrites), $value);
        }

        return is_string($value) ? strtr($value, $rewrites) : $value;
    }

    public function step(string $id, int $owner): array
    {
        // A file lock works without Redis, a queue worker or new database tables.
        $handle = fopen($this->directory($id).'/lock', 'c');
        abort_unless($handle && flock($handle, LOCK_EX | LOCK_NB), 409, 'Ya hay un lote en ejecución.');
        try {
            $state = $this->state($id, $owner);
            if ($state['status'] === 'completed') {
                return $state;
            }
            $dir = $this->directory($id);
            // One HTTP download per request keeps each batch below typical proxy timeouts.
            if ($state['cursor'] < count($state['media'])) {
                $index = $state['cursor'];
                $media = $state['media'][$index];
                $staged = $dir.'/image-'.$index;
                $this->remote->download($state['source'], Crypt::decryptString($state['token']), 'media/'.$index,
                    $staged, 16 * 1024 * 1024);
                abort_unless(filesize($staged) === $media['size'] && hash_file('sha256', $staged) === $media['sha256']
                    && in_array((new \finfo(FILEINFO_MIME_TYPE))->file($staged), ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true),
                    422, 'La imagen recibida no coincide con la exportación. Genere una nueva exportación.');
                $target = $this->snapshot->file($media['target_disk'], $media['target']);
                File::ensureDirectoryExists(dirname($target));
                if (! is_file($target)) {
                    $temporary = $target.'.'.$id.'.tmp';
                    abort_unless(File::copy($staged, $temporary) && hash_file('sha256', $temporary) === $media['sha256'], 422, 'No se pudo copiar la imagen.');
                    abort_unless(rename($temporary, $target), 422, 'No se pudo publicar la imagen.');
                }
                abort_unless(hash_file('sha256', $target) === $media['sha256'], 422, 'No se pudo verificar la copia de la imagen.');
                unlink($staged);
                $state['cursor']++;
                $state['status'] = 'copying';
            } else {
                DB::transaction(function () use ($state): void {
                    abort_unless(hash('sha256', json_encode($this->snapshot->rows(true))) === $state['before_hash'],
                        409, 'El contenido del destino cambió después de la vista previa. Prepare una nueva importación.');
                    foreach (Snapshot::KEYS as $table => $keys) {
                        foreach ($state['tables'][$table] as $row) {
                            $identity = isset($row['id']) ? ['id' => $row['id']] : ['section_key' => $row['section_key']];
                            DB::table($table)->updateOrInsert($identity, $row);
                        }
                    }
                });
                $state['status'] = 'completed';
                unset($state['token']);
                Log::notice('Content synchronization completed', ['user_id' => $owner, 'run_id' => $id, 'stats' => $state['stats']]);
            }
            $this->snapshot->write($dir.'/state.json', $state);

            return $state;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function state(string $id, int $owner): array
    {
        $path = $this->directory($id).'/state.json';
        abort_unless(is_file($path), 404);
        $state = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        abort_unless($state['owner'] === $owner, 403);
        abort_unless($state['expires'] >= time() || $state['status'] === 'completed', 410, 'La importación venció. Prepare otra.');

        return $state;
    }

    public function directory(string $id): string
    {
        abort_unless(Str::isUuid($id), 404);

        return $this->snapshot->root().'/imports/'.$id;
    }
}
