<?php

namespace GearboxSolutions\MailLog\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class Authorize
{
    /**
     * Ensure the current user is allowed to view the Mail Log.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Gate::check('viewMailLog', [$request->user()]), 403);

        return $next($request);
    }
}
