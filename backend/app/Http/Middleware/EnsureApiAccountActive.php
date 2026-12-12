<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\AuthApiController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() || AuthApiController::accountBlocked($request->user())) {
            return response()->json(['message' => 'Konto jest niedostępne.'], 403);
        }
        $fingerprint = auth('api')->payload()->get('pwd');
        if (!is_string($fingerprint) || !hash_equals($request->user()->passwordTokenFingerprint(), $fingerprint)) {
            return response()->json(['message' => 'Token wygasł po zmianie hasła. Zaloguj się ponownie.'], 401);
        }
        return $next($request);
    }
}
