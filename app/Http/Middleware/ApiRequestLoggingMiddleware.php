<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

final class ApiRequestLoggingMiddleware
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        try {
            $response = $next($request);
        } finally {
            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);
            $path = $request->path();

            $this->logger->info('api.request', [
                'method' => $request->method(),
                'path' => $path === '/' ? '/' : '/'.$path,
                'ip' => $request->ip(),
                'duration_ms' => $durationMs,
            ]);
        }

        return $response;
    }
}
