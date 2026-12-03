<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RFC 8288 Link header pada halaman publik agar agen menemukan
 * llms.txt, representasi Markdown, dan kartu MCP tanpa mem-parse HTML.
 */
class AgentDiscoveryHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET')) {
            return $response;
        }

        $response->headers->set('Link', implode(', ', [
            '<'.url('/llms.txt').'>; rel="describedby"; type="text/plain"',
            '<'.url('/index.md').'>; rel="alternate"; type="text/markdown"',
            '<'.url('/.well-known/mcp/server-card.json').'>; rel="mcp-server-card"; type="application/json"',
        ]));

        return $response;
    }
}
