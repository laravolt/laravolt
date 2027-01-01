<?php

declare(strict_types=1);

namespace Laravolt\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a user pass who has at least one of the permissions.
 *
 * Route::middleware(CanAny::class.':posts.view,posts.manage')
 */
class CanAny
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        abort_unless((bool) $request->user()?->canAny($permissions), 403);

        return $next($request);
    }
}
