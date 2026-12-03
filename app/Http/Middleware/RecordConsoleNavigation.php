<?php

namespace App\Http\Middleware;

use App\Support\ConsoleNavigation;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordConsoleNavigation
{
    /**
     * Successful owner GETs of entity pages update the recent-entities
     * rail. Writes do not count as viewing, and non-HTML responses (raw
     * files, downloads) are ignored.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();

        if (! $request->isMethod('GET') || ! $response->isSuccessful() || $user === null) {
            return $response;
        }

        $contentType = (string) $response->headers->get('Content-Type');
        if ($contentType !== '' && ! str_contains($contentType, 'text/html')) {
            return $response;
        }

        foreach (['agent', 'knowledge', 'shared', 'group'] as $parameter) {
            $model = $request->route($parameter);

            if ($model instanceof Model) {
                app(ConsoleNavigation::class)->touch($user, $model);
            }
        }

        return $response;
    }
}
