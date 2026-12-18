<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers for every response that goes through PHP (static files in public/ never get here):
 *  - a page for a logged-in person is never kept by the browser, so Back after "Log out" on a shared PC or phone
 *    can't show the last page (it asks the server, which sends the person to log in)
 *  - the PHP version isn't announced (X-Powered-By)
 */
class ResponseHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // The session is only started on web routes; /webhook and /test-db have none
        if ($request->hasSession() && $request->user()) {
            $response->headers->addCacheControlDirective('no-store');
        }
        header_remove('X-Powered-By');

        return $response;
    }
}
