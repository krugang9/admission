<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
class SecurityHeaders {
    public function handle(Request $request,Closure $next):mixed {
        Vite::useCspNonce();$response=$next($request);
        $response->headers->set('X-Content-Type-Options','nosniff');$response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=()');
        if(!$request->is('api/*')){
            $nonce=Vite::cspNonce();
            $response->headers->set('Content-Security-Policy',"default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; connect-src 'self'; frame-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
            $response->headers->set('X-Frame-Options','DENY');
        }
        return $response;
    }
}
