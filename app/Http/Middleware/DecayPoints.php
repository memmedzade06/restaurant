<?php

namespace App\Http\Middleware;

use App\Services\PointsDecay;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Qum saatı": balanslardakı xalı zamanla azaldır (PointsDecay) — serverdə cron olmasa da,
 * cavab brauzerə göndərildikdən sonra, bütün sayt üzrə ən çox dəqiqədə bir dəfə.
 */
class DecayPoints
{
    private const EVERY_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (PointsDecay::perDay() <= 0 || ! Cache::add('points:decay:ran', true, self::EVERY_SECONDS)) {
            return;
        }

        try {
            PointsDecay::run();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
