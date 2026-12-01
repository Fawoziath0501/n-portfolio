<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;

/**
 * Politique de sécurité du contenu (Content-Security-Policy) : le navigateur n'exécute que les scripts du site
 * (fichiers compilés, scripts intégrés portant le nonce de la réponse) et ceux du service anti-robot choisi.
 * Un script injecté (XSS) est bloqué. Les styles intégrés restent permis (attributs posés par Vue et les captchas).
 */
class Csp
{
    /** Domaines de chaque service anti-robot : scripts, cadres, appels réseau et styles. */
    public const CAPTCHA = [
        'turnstile' => ['script' => ['https://challenges.cloudflare.com'], 'frame' => ['https://challenges.cloudflare.com']],
        'recaptcha' => [
            'script' => ['https://www.google.com/recaptcha/', 'https://www.gstatic.com/recaptcha/'],
            'frame' => ['https://www.google.com/recaptcha/', 'https://recaptcha.google.com/recaptcha/'],
        ],
        'hcaptcha' => [
            'script' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'], 'frame' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
            'connect' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'], 'style' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
        ],
    ];

    /**
     * @param  list<string>  $captchas  services anti-robot à autoriser (celui du site ; tous dans l'administration,
     *                                  où l'on peut en essayer un autre avant de l'enregistrer)
     */
    public static function header(string $nonce, array $captchas, bool $secure): string
    {
        $extra = fn (string $kind) => collect($captchas)->flatMap(fn ($c) => self::CAPTCHA[$c][$kind] ?? [])->unique()->implode(' ');
        $frames = $extra('frame');

        $directives = [
            "default-src 'self'",
            trim("script-src 'self' 'nonce-{$nonce}' ".$extra('script')),
            trim("style-src 'self' 'unsafe-inline' https://fonts.googleapis.com ".$extra('style')),
            "font-src 'self' https://fonts.gstatic.com data:",
            // Images de la médiathèque, ou hébergées ailleurs (adresse ajoutée depuis l'administration).
            "img-src 'self' data: blob: https:",
            trim("connect-src 'self' ".$extra('connect')),
            'frame-src '.($frames ?: "'none'"),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ];
        if ($secure) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    /** Nonce de la réponse en cours (le même que celui posé par @vite sur ses balises). */
    public static function nonce(): string
    {
        return Vite::cspNonce() ?? Vite::useCspNonce();
    }
}
