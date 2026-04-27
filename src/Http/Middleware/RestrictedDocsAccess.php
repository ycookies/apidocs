<?php

namespace DcatPlus\Apidocs\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Gate;

class RestrictedDocsAccess
{
    public function handle($request, Closure $next)
    {
        $viewPassword = (string) config('apidocs.view_password', '');
        if ($viewPassword !== '') {
            $sessionKey = 'apidocs.unlocked';

            if ($request->routeIs('apidocs.password.form', 'apidocs.password.unlock')) {
                return $next($request);
            }

            if ($request->session()->get($sessionKey) === true) {
                return $next($request);
            }

            return redirect()->route('apidocs.password.form');
        }

        if (app()->environment('local')) {
            return $next($request);
        }

        if (Gate::allows('viewApiDocs')) {
            return $next($request);
        }

        abort(403);
    }
}
