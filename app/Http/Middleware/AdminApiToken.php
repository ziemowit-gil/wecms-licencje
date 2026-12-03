<?php

namespace App\Http\Middleware;

use App\Models\AdminToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ukryte API administracyjne: bez ważnego tokenu (Authorization: Bearer wca_…) odpowiedź to zwykłe 404,
 * tak jak dla nieistniejącego adresu — z zewnątrz nie widać, że API istnieje.
 */
class AdminApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = AdminToken::findActive($request->bearerToken());
        if (! $token) {
            abort(404);
        }

        $token->forceFill(['last_used_at' => now(), 'last_ip' => $request->ip()])->saveQuietly();
        $request->attributes->set('admin_token', $token);

        return $next($request);
    }
}
