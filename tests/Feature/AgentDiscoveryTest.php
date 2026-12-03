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
