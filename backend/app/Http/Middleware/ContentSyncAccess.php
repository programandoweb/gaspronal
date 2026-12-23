<?php

namespace App\Http\Middleware;

use App\Services\ContentSync\Snapshot;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\RedirectResponse;

class ContentSyncAccess
{
    public function handle(Request $request, Closure $next)
    {
        abort_if(is_file(app(Snapshot::class)->root().'/disabled'), 410, 'La herramienta de sincronización fue cerrada en este servidor.');
        if (! $request->routeIs('content-sync.index', 'content-sync.login', 'content-sync.export.*')) {
            if (! Auth::guard('web')->check()) {
                return new RedirectResponse(route('content-sync.index', [], false));
            }
            Gate::forUser(Auth::guard('web')->user())->authorize('synchronize-content');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
