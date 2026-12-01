<?php

namespace App\Http\Middleware;

use App\Support\Captcha;
use App\Support\Csp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité sur toutes les réponses : pas d'affichage du site dans un cadre étranger (clickjacking),
 * pas de détection de type par le navigateur, référent limité, fonctions sensibles du navigateur désactivées,
 * politique de sécurité du contenu (CSP) contre l'injection de scripts.
 * HSTS seulement en HTTPS.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Nonce créé avant l'affichage des vues : @vite et les scripts intégrés le reprennent (voir App\Support\Csp).
        $nonce = Csp::nonce();
        $response = $next($request);
        $headers = $response->headers;

        // Pas de politique avec le serveur de développement de Vite (npm run dev), qui sert ses propres scripts.
        if (! Vite::isRunningHot()) {
            $admin = $request->is(trim((string) config('portfolio.admin.path'), '/'), trim((string) config('portfolio.admin.path'), '/').'/*');
            $captchas = $admin ? array_keys(Csp::CAPTCHA) : array_filter([Captcha::forPublic()['provider'] ?? null]);
            $headers->set('Content-Security-Policy', Csp::header($nonce, $captchas, $request->isSecure()));
        }

        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
