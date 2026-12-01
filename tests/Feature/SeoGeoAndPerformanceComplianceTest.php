<?php

namespace Tests\Feature;

use App\Http\Controllers\LandingController;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoGeoAndPerformanceComplianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_17_landing_pages_meet_strict_seo_geo_and_opengraph_standards(): void
    {
        config([
            'app.url' => 'https://www.pedidofeito.tech',
            'services.seo.google_site_verification' => 'test_gsc_token_123',
            'services.seo.ga4_measurement_id' => 'G-TEST123456',
            'services.seo.gbp_maps_url' => 'https://maps.app.goo.gl/pedidofeito',
        ]);

        $routes = [
            '/',
            '/planos',
            '/calcule-seu-cmv',
            '/integracoes',
            '/sobre-nos',
            '/parceiros',
        ];

        foreach (array_keys(LandingController::FEATURE_SEO) as $slug) {
            $routes[] = "/funcionalidades/{$slug}";
        }

        $this->assertCount(17, $routes);

        foreach ($routes as $route) {
            $response = $this->get($route);
            $response->assertOk();
            $html = $response->getContent();

            $this->assertIsString($html);

            // Title strictly between 50 and 60 chars
            $this->assertMatchesRegularExpression('/<title[^>]*>([^<]+)<\/title>/u', $html);
            preg_match('/<title[^>]*>([^<]+)<\/title>/u', $html, $titleMatch);
            $title = html_entity_decode(trim($titleMatch[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $titleLen = mb_strlen($title, 'UTF-8');
            $this->assertGreaterThanOrEqual(50, $titleLen, "Title too short ({$titleLen}) on {$route}: {$title}");
            $this->assertLessThanOrEqual(60, $titleLen, "Title too long ({$titleLen}) on {$route}: {$title}");

            // Description strictly between 120 and 160 chars
            preg_match('/<meta\s+name="description"\s+content="([^"]+)"/u', $html, $descMatch);
            $desc = html_entity_decode(trim($descMatch[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $descLen = mb_strlen($desc, 'UTF-8');
            $this->assertGreaterThanOrEqual(120, $descLen, "Description too short ({$descLen}) on {$route}: {$desc}");
            $this->assertLessThanOrEqual(160, $descLen, "Description too long ({$descLen}) on {$route}: {$desc}");

            // Canonical, hreflang, Geo-SEO, OpenGraph, Search Console, GA4 & Pixirica attribution
            $expectedCanonical = 'https://www.pedidofeito.tech'.($route === '/' ? '/' : $route);
            $this->assertStringContainsString("<link rel=\"canonical\" href=\"{$expectedCanonical}\" />", $html);
            $this->assertStringContainsString("<link rel=\"alternate\" hreflang=\"pt-BR\" href=\"{$expectedCanonical}\" />", $html);
            $this->assertStringContainsString('<meta name="geo.region" content="BR-RS" />', $html);
            $this->assertStringContainsString('<meta name="google-site-verification" content="test_gsc_token_123" />', $html);
            $this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-TEST123456', $html);
            $this->assertStringContainsString('https://www.pedidofeito.tech/images/og-cover.jpg', $html);
            $this->assertStringContainsString('https://www.pedidofeito.tech/images/og-square.jpg', $html);
            $this->assertStringContainsString('Pixirica Tecnologias', $html);
            $this->assertStringContainsString('"@type":"LocalBusiness"', $html);
            $this->assertStringContainsString('"@type":"FAQPage"', $html);
            $this->assertStringContainsString('https://maps.app.goo.gl/pedidofeito', $html);
        }
    }

    public function test_dynamic_robots_and_sitemap_include_ai_bots_landing_routes_and_active_tenants(): void
    {
        config(['app.url' => 'https://www.pedidofeito.tech']);

        $plan = SaasPlan::create([
            'name' => 'Completo',
            'slug' => 'completo',
            'monthly_price' => 300,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        SaasTenant::create([
            'restaurant_name' => 'Sr & Sra Lucchese Pizzaria',
            'slug' => 'sresralucchese',
            'owner_name' => 'João',
            'owner_email' => 'joao@lucchese.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 300,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $robots = $this->get('/robots.txt')->assertOk();
        $robotsText = $robots->getContent();

        foreach (['GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'ClaudeBot', 'Claude-Web', 'anthropic-ai', 'PerplexityBot', 'CCBot', 'Google-Extended', 'Applebot-Extended'] as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}", $robotsText);
        }
        $this->assertStringContainsString('Allow: /llms.txt', $robotsText);
        $this->assertStringContainsString('Allow: /llms-full.txt', $robotsText);
        $this->assertStringContainsString('Disallow: /saas-admin', $robotsText);
        $this->assertStringContainsString('Sitemap: https://www.pedidofeito.tech/sitemap.xml', $robotsText);

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $sitemapXml = $sitemap->getContent();
        $this->assertStringContainsString('https://www.pedidofeito.tech/', $sitemapXml);
        $this->assertStringContainsString('https://www.pedidofeito.tech/planos', $sitemapXml);
        $this->assertStringContainsString('https://www.pedidofeito.tech/calcule-seu-cmv', $sitemapXml);
        $this->assertStringContainsString('https://www.pedidofeito.tech/funcionalidades/time-de-agentes', $sitemapXml);
        $this->assertStringContainsString('https://www.pedidofeito.tech/sresralucchese', $sitemapXml);
    }

    public function test_geo_llms_files_google_verification_and_og_images_exist_and_meet_limits(): void
    {
        $this->assertFileExists(public_path('googlef5bc59e265a5ba9e.html'));
        $this->assertStringContainsString(
            'google-site-verification: googlef5bc59e265a5ba9e.html',
            file_get_contents(public_path('googlef5bc59e265a5ba9e.html'))
        );

        $this->assertFileExists(public_path('llms.txt'));
        $this->assertFileExists(public_path('llms-full.txt'));
        $this->assertStringContainsString('https://www.pedidofeito.tech/', file_get_contents(public_path('llms.txt')));
        $this->assertStringContainsString('Pixirica Tecnologias', file_get_contents(public_path('llms-full.txt')));

        $this->assertFileExists(public_path('favicon.ico'));
        $this->assertFileExists(public_path('icon.png'));
        $this->assertFileExists(public_path('apple-touch-icon.png'));

        $ogCover = public_path('images/og-cover.jpg');
        $ogSquare = public_path('images/og-square.jpg');
        $this->assertFileExists($ogCover);
        $this->assertFileExists($ogSquare);
        $this->assertLessThan(250 * 1024, filesize($ogCover));
        $this->assertLessThan(150 * 1024, filesize($ogSquare));
    }
}
