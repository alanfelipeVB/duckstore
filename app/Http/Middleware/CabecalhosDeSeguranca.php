<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança básicos (M14). Sem CSP rígida, para não quebrar o Alpine, o SDK do Mercado
 * Pago, o Turnstile nem o analytics: a CSP só impede que o site seja aberto dentro de outro (frame).
 */
class CabecalhosDeSeguranca
{
    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);
        $cabecalhos = $resposta->headers;

        $cabecalhos->set('X-Content-Type-Options', 'nosniff');
        $cabecalhos->set('X-Frame-Options', 'SAMEORIGIN');
        $cabecalhos->set('Content-Security-Policy', "frame-ancestors 'self'");
        $cabecalhos->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $cabecalhos->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), usb=(), interest-cohort=()');

        // HSTS só em produção e com HTTPS: o navegador passa a recusar HTTP por 1 ano.
        if (app()->environment('production') && $request->isSecure()) {
            $cabecalhos->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // O painel não deve aparecer em buscadores.
        if ($request->is('admin', 'admin/*')) {
            $cabecalhos->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $resposta;
    }
}
