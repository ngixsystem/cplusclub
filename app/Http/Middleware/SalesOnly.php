<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Sales staff work only in «Продажи»: the calculator, their quotes and their profile. */
class SalesOnly
{
    private const ALLOWED = ['sales', 'profile', 'logout', 'q'];

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && $u->role === 'sales') {
            $first = explode('/', trim($request->path(), '/'))[0];
            if (! in_array($first, self::ALLOWED, true)) {
                if ($request->isMethod('GET') && ! $request->expectsJson()) return redirect('/sales');
                abort(403);
            }
        }
        return $next($request);
    }
}
