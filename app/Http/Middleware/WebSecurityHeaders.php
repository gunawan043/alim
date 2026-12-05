<?php

namespace App\Http\Middleware;

use App\Support\CspPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk halaman web.
 *
 * CSP dikirim sebagai header yang memblokir (enforced) secara default.
 * Bila sedang memantau pelanggaran, set CSP_REPORT_ONLY=true — jangan
 * jadikan mode itu permanen di produksi. Kebijakan route-specific (mis.
 * halaman WhatsApp Connect) tidak ditimpa; halaman tersebut bertanggung
 * jawab menambahkan direktifnya sendiri di atas kebijakan global.
 */
class WebSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof Response) {
            return $response;
        }

        $response->headers->remove('X-Powered-By');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(self), microphone=(), camera=(self), payment=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        // Halaman setelah login memuat data pribadi; jangan biarkan browser
        // atau CDN menyimpannya. Aset statis tidak melewati middleware ini.
        if ($request->user() !== null) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        $secure = CspPolicy::isSecureContext($request->isSecure());

        if ($secure) {
            $hsts = 'max-age='.(int) config('security.hsts.max_age', 31536000);

            if (config('security.hsts.include_subdomains', true)) {
                $hsts .= '; includeSubDomains';
            }

            if (config('security.hsts.preload', false)) {
                $hsts .= '; preload';
            }

            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        // Jangan timpa CSP route-specific yang sudah dipasang controller.
        if (! $response->headers->has('Content-Security-Policy')
            && ! $response->headers->has('Content-Security-Policy-Report-Only')) {
            $response->headers->set(
                CspPolicy::headerName(),
                CspPolicy::build(secure: $secure)
            );
        }

        return $response;
    }
}
