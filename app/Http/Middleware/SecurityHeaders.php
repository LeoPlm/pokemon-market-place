<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité HTTP sur toutes les réponses de Laravel (pages et API), en dev comme en production.
 * Caddy pose les mêmes en prod (docker/prod/web/Caddyfile), y compris sur les fichiers qu'il sert seul
 * (photos, assets), et ajoute HSTS, qui n'a de sens qu'en HTTPS.
 */
class SecurityHeaders
{
    /**
     * Valeurs partagées avec le Caddyfile : les modifier aux deux endroits.
     *
     * Content-Security-Policy volontairement limitée aux directives sans risque pour Livewire et Alpine
     * (qui évaluent du JavaScript dans les attributs) : interdiction d'être affiché dans une iframe
     * (clickjacking), de changer l'URL de base des liens, et de charger des plugins (<object>, <embed>).
     * La protection contre le XSS repose sur l'échappement systématique de Blade ({{ }}).
     */
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'self'; object-src 'none'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
