<?php

namespace App\Http\Middleware;

use App\Services\Activity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * İstifadəçinin fəaliyyət lenti (App\Services\Activity): cavab brauzerə göndərildikdən sonra yazılır,
 * ziyarətçi gözləmir. Köhnə qeydlər gündə bir dəfə silinir.
 */
class LogActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        // çıxışda istifadəçi sorğudan sonra artıq olmur — əvvəlcədən yadda saxlayırıq
        $request->attributes->set('activity.before', $request->user());

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            Activity::record($request, $response, $request->attributes->get('activity.before'));
            if (Cache::add('activity:pruned', true, 86400)) {
                Activity::prune();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
