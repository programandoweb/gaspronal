<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContentSync\LoginRequest;
use App\Http\Requests\ContentSync\SourceRequest;
use App\Services\ContentSync\Importer;
use App\Services\ContentSync\RemoteSource;
use App\Services\ContentSync\Snapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\RedirectResponse;

class ContentSyncController extends Controller
{
    public function __construct(private Snapshot $snapshot, private Importer $importer) {}

    public function index()
    {
        if (Auth::guard('web')->check()) {
            Gate::forUser(Auth::guard('web')->user())->authorize('synchronize-content');
        }

        return view('content-sync.index', ['authenticated' => Auth::guard('web')->check()]);
    }

    public function login(LoginRequest $request)
    {
        $credentials = $request->validated();
        if (! Auth::guard('web')->attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'Credenciales inválidas.']);
        }
        if (! Gate::forUser(Auth::guard('web')->user())->allows('synchronize-content')) {
            Auth::guard('web')->logout();
            abort(403, 'Esta herramienta está restringida al rol root.');
        }
        $request->session()->regenerate();

        return new RedirectResponse(route('content-sync.index', [], false));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return new RedirectResponse(route('content-sync.index', [], false));
    }

    public function createExport(Request $request)
    {
        $this->revokeTicket($request);
        $token = bin2hex(random_bytes(32));
        $snapshot = $this->snapshot->capture([$request->getSchemeAndHttpHost(), config('app.url'),
            config('app.public_backend_url'), config('app.frontend_url')]);
        $snapshot['expires'] = time() + 7200;
        $key = hash('sha256', $token);
        $this->snapshot->write($this->snapshot->root().'/exports/'.$key.'.json', $snapshot);
        $request->session()->put('content_sync_export', $key);
        Log::notice('Content export prepared', ['user_id' => Auth::guard('web')->id()]);

        return view('content-sync.index', ['authenticated' => true, 'exportKey' => $token, 'exportData' => $snapshot]);
    }

    public function revoke(Request $request)
    {
        $this->revokeTicket($request);

        $request->session()->flash('status', 'Exportación revocada.');

        return new RedirectResponse(route('content-sync.index', [], false));
    }

    private function revokeTicket(Request $request): void
    {
        if ($key = $request->session()->pull('content_sync_export')) {
            @unlink($this->snapshot->root().'/exports/'.$key.'.json');
        }
    }

    private function exportData(Request $request): array
    {
        $token = $request->bearerToken() ?? '';
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $token), 403);
        $path = $this->snapshot->root().'/exports/'.hash('sha256', $token).'.json';
        abort_unless(is_file($path), 403);
        $data = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        abort_unless($data['expires'] >= time(), 410, 'Exportación vencida.');

        return $data;
    }

    public function manifest(Request $request)
    {
        return response()->json($this->exportData($request));
    }

    public function media(Request $request, int $index)
    {
        $data = $this->exportData($request);
        abort_unless(isset($data['media'][$index]), 404);
        $media = $data['media'][$index];
        $file = $this->snapshot->file($media['disk'], $media['path']);
        abort_unless(is_file($file) && hash_file('sha256', $file) === $media['sha256'], 409,
            'La imagen del origen cambió. Prepare una nueva exportación.');

        return response()->file($file);
    }

    public function prepare(SourceRequest $request, RemoteSource $remote)
    {
        $source = $remote->normalize($request->validated('source'));
        abort_if(strtolower(parse_url($source, PHP_URL_HOST)) === strtolower($request->getHost()), 422,
            'Abra esta herramienta en el backend NUEVO e indique como origen el backend ANTIGUO.');
        $id = $this->importer->prepare($source, $request->validated('password'), Auth::guard('web')->id());
        Log::notice('Content import preview prepared', ['user_id' => Auth::guard('web')->id(), 'run_id' => $id]);

        return new RedirectResponse(route('content-sync.run', $id, false));
    }

    public function run(string $id)
    {
        return view('content-sync.run', ['id' => $id, 'state' => $this->importer->state($id, Auth::guard('web')->id())]);
    }

    public function step(Request $request, string $id)
    {
        $request->validate(['confirm' => ['accepted']]);
        $state = $this->importer->step($id, Auth::guard('web')->id());

        return response()->json(['status' => $state['status'], 'copied' => $state['cursor'], 'total' => count($state['media'])]);
    }

    public function backup(string $id)
    {
        $this->importer->state($id, Auth::guard('web')->id());

        return response()->download($this->importer->directory($id).'/backup.json', 'gaspronal-content-backup-'.$id.'.json');
    }

    public function close(Request $request)
    {
        $this->revokeTicket($request);
        File::ensureDirectoryExists($this->snapshot->root(), 0700);
        File::put($this->snapshot->root().'/disabled', now()->toIso8601String());
        // Remove temporary bearer credentials; preserve private backups for review.
        foreach (File::glob($this->snapshot->root().'/imports/*/state.json') as $path) {
            $state = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
            unset($state['token']);
            $this->snapshot->write($path, $state);
        }
        File::deleteDirectory($this->snapshot->root().'/exports');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        Log::notice('Content synchronization tool disabled');

        return response('Herramienta cerrada permanentemente en este servidor. Los respaldos privados se conservaron.', 200);
    }
}
