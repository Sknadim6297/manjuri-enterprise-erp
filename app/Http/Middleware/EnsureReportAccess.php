<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureReportAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && $user->isSuperAdmin()) {
            return $next($request);
        }

        if ($user && (
            $user->hasPermission('daily_reports')
            || $user->hasPermission('gst_management')
            || $user->hasPermission('billing')
        )) {
            return $next($request);
        }

        abort(Response::HTTP_FORBIDDEN);
    }
}