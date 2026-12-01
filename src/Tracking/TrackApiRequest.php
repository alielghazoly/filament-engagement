<?php

namespace Uniparticle\FilamentEngagement\Tracking;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Records REST API calls by route pattern, never by concrete URL (which may hold ids). */
class TrackApiRequest
{
    public function __construct(private Recorder $recorder) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);
        $response = $next($request);

        try {
            $route = $request->route();

            if ($route !== null && ! Str::is(config('engagement.rest.ignore'), $route->uri())) {
                $status = $response->getStatusCode();

                $this->recorder->push(Visit::attributes($request, Visit::user()) + [
                    'channel'        => 'rest',
                    'type'           => $request->method(),
                    'name'           => Str::limit('/' . ltrim($route->uri(), '/'), 191, ''),
                    'operation_name' => null,
                    'success'        => $status < 400,
                    'status_code'    => $status,
                    'error_category' => $status < 400 ? null : "http_{$status}",
                    'duration_ms'    => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                ]);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }
}
