<?php

namespace App\Http\Middleware;

use App\Services\DangerZone;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallationIsAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('danger-zone.owner_id') || $request->routeIs('login', 'login.store', 'logout', 'admin.danger-zone.*')) {
            return $next($request);
        }

        if (! app(DangerZone::class)->state()->suspended_at) {
            return $next($request);
        }

        if (DangerZone::allows($request->user()) && $request->isMethod('GET') && ! $request->is('api/*')) {
            return redirect()->route('admin.danger-zone.show');
        }

        $message = 'MiTa se encuentra en suspensión';

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], 503);
        }

        return response()->view('errors.mita-suspended', ['message' => $message], 503);
    }
}
