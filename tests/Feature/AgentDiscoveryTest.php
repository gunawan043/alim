<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kontrak agent-readiness untuk halaman publik: robots, sitemap, llms.txt,
 * representasi Markdown, kartu MCP, header Link, dan JSON-LD organisasi.
 */
class AgentDiscoveryTest extends TestCase
{
    use RefreshDatabase;
    public function test_robots_declares_content_signal(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Content-Signal: search=yes, ai-train=no', false)
            ->assertSee('/sitemap.xml', false);
    }

    public function test_sitemap_has_lastmod_for_every_url(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk();

        $this->assertSame(4, substr_count($response->getContent(), '<url>'));
        $this->assertSame(4, substr_count($response->getContent(), '<lastmod>'));
    }

    public function test_llms_txt_is_served(): void
    {
        $this->get('/llms.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('/tentang', false)
            ->assertSee('/kontak', false);
    }

    public function test_homepage_returns_markdown_when_requested(): void
    {
        $this->get('/login', ['Accept' => 'text/markdown'])
            ->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
    }

    public function test_homepage_advertises_resources_via_link_header(): void
    {
        $link = $this->get('/login')->assertOk()->headers->get('Link');

        $this->assertStringContainsString('rel="describedby"', (string) $link);
        $this->assertStringContainsString('/llms.txt', (string) $link);
        $this->assertStringContainsString('text/markdown', (string) $link);
    }

    public function test_login_page_has_exactly_one_h1(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
    }

    public function test_login_page_has_organization_schema(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('"EducationalOrganization"', $html);
        $this->assertStringContainsString('"WebSite"', $html);
        $this->assertStringContainsString('"FAQPage"', $html);
        $this->assertStringContainsString('"WebApplication"', $html);
        $this->assertStringContainsString('"ItemList"', $html);
        $this->assertStringContainsString('"BreadcrumbList"', $html);
    }

    public function test_login_page_jsonld_is_valid_and_has_structured_address(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $this->assertNotEmpty($m[1]);

        $types = [];
        foreach ($m[1] as $json) {
            $data = json_decode($json, true);
            $this->assertIsArray($data, 'JSON-LD harus valid JSON');
            $this->assertArrayHasKey('@context', $data);
            foreach ($data['@graph'] as $node) {
                $types[] = $node['@type'];
                if ($node['@type'] === 'EducationalOrganization') {
                    $this->assertArrayHasKey('addressLocality', $node['address']);
                    $this->assertArrayHasKey('addressRegion', $node['address']);
                }
                foreach (($node['itemListElement'] ?? []) as $item) {
                    $types[] = $item['item']['@type'] ?? null;
                }
            }
        }

        $this->assertContains('EducationalOrganization', $types);
        $this->assertContains('Service', $types);
    }

    public function test_mcp_server_card_declares_endpoint_and_capabilities(): void
    {
        $card = json_decode($this->get('/.well-known/mcp/server-card.json')->assertOk()->getContent(), true);

        $this->assertStringNotContainsString('.well-known/mcp/server-card.json', $card['endpoint']);
        $this->assertArrayHasKey('tools', $card['capabilities']);
        $this->assertIsArray($card['sameAs']);
    }

    public function test_login_page_links_about_contact_and_terms(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee(url('/tentang'), false)
            ->assertSee(url('/kontak'), false)
            ->assertSee(url('/syarat'), false);
    }

    public function test_login_page_registers_webmcp_tool(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('navigator.modelContext', false)
            ->assertSee('registerTool', false)
            ->assertSee('inputSchema', false);
    }

    public function test_mcp_server_card_is_published(): void
    {
        $response = $this->get('/.well-known/mcp/server-card.json')->assertOk();

        $card = json_decode($response->getContent(), true);
        $this->assertSame('alim', $card['name']);
        $this->assertNotEmpty($card['version']);
        $this->assertNotEmpty($card['endpoint']);
        $this->assertIsArray($card['capabilities']);
    }

    public function test_public_pages_have_single_h1(): void
    {
        foreach (['/tentang', '/kontak', '/syarat'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), "H1 count on {$path}");
        }
    }
}
