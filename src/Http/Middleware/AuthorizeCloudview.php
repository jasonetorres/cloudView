<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Jasontorres\CloudView\Cloudview;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeCloudview
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Cloudview::isEnabled()) {
            abort(404);
        }

        if (! Cloudview::allowsRequest($request)) {
            abort(403);
        }

        return $next($request);
    }
}
