<?php

namespace App\Http\Controllers;

use App\Models\SaasTenant;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SeoController extends Controller
{
    public function robots(): Response
    {
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');

        $lines = [
            'User-agent: *',
            'Allow: /',
            'Allow: /planos',
            'Allow: /calcule-seu-cmv',
            'Allow: /integracoes',
            'Allow: /sobre-nos',
            'Allow: /parceiros',
            'Allow: /funcionalidades/',
            'Allow: /llms.txt',
            'Allow: /llms-full.txt',
            'Disallow: /login',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /saas-admin',
            'Disallow: /dashboard',
            'Disallow: /pos',
            'Disallow: /kds',
            'Disallow: /floor',
            'Disallow: /waiter',
            'Disallow: /settings',
            'Disallow: /orders',
            'Disallow: /cash-register',
            'Disallow: /reports',
            'Disallow: /users',
            'Disallow: /expenses',
            'Disallow: /marketing',
            'Disallow: /ai-agents',
            'Disallow: /attendance',
            'Disallow: /products',
            'Disallow: /flavors',
            'Disallow: /sizes',
            'Disallow: /couriers',
            'Disallow: /neighborhoods',
            'Disallow: /subscription-blocked',
            'Disallow: /api/',
            '',
            'User-agent: GPTBot',
            'Allow: /',
            '',
            'User-agent: ChatGPT-User',
            'Allow: /',
            '',
            'User-agent: OAI-SearchBot',
            'Allow: /',
            '',
            'User-agent: ClaudeBot',
            'Allow: /',
            '',
            'User-agent: Claude-Web',
            'Allow: /',
            '',
            'User-agent: anthropic-ai',
            'Allow: /',
            '',
            'User-agent: PerplexityBot',
            'Allow: /',
            '',
            'User-agent: CCBot',
            'Allow: /',
            '',
            'User-agent: Google-Extended',
            'Allow: /',
            '',
            'User-agent: Applebot-Extended',
            'Allow: /',
            '',
            "Sitemap: {$baseUrl}/sitemap.xml",
            '',
        ];

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function sitemap(): Response
    {
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');

        $xml = Cache::remember('seo:sitemap_xml:'.md5($baseUrl), now()->addMinutes(60), function () use ($baseUrl): string {
            $today = now()->toDateString();

            $urls = [
                ['loc' => "{$baseUrl}/", 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '1.0'],
                ['loc' => "{$baseUrl}/planos", 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.95'],
                ['loc' => "{$baseUrl}/calcule-seu-cmv", 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.90'],
                ['loc' => "{$baseUrl}/integracoes", 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.90'],
                ['loc' => "{$baseUrl}/sobre-nos", 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.85'],
                ['loc' => "{$baseUrl}/parceiros", 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.85'],
                ['loc' => "{$baseUrl}/politica-de-privacidade", 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.60'],
                ['loc' => "{$baseUrl}/termos-de-uso", 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.60'],
                ['loc' => "{$baseUrl}/exclusao-de-dados", 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.50'],
            ];

            foreach (array_keys(LandingController::FEATURE_SEO) as $slug) {
                $urls[] = [
                    'loc' => "{$baseUrl}/funcionalidades/{$slug}",
                    'lastmod' => $today,
                    'changefreq' => 'weekly',
                    'priority' => '0.85',
                ];
            }

            if (Schema::hasTable('saas_tenants')) {
                $tenants = SaasTenant::clientTenants()
                    ->whereIn('subscription_status', ['active', 'trial'])
                    ->orderBy('created_at')
                    ->get(['slug', 'updated_at']);

                foreach ($tenants as $tenant) {
                    $cleanSlug = ltrim((string) $tenant->slug, '/');
                    if ($cleanSlug === '') {
                        continue;
                    }

                    $lastmod = $tenant->updated_at ? $tenant->updated_at->toDateString() : $today;
                    $urls[] = [
                        'loc' => "{$baseUrl}/{$cleanSlug}",
                        'lastmod' => $lastmod,
                        'changefreq' => 'daily',
                        'priority' => '0.80',
                    ];
                    $urls[] = [
                        'loc' => "{$baseUrl}/{$cleanSlug}/store-profile",
                        'lastmod' => $lastmod,
                        'changefreq' => 'weekly',
                        'priority' => '0.70',
                    ];
                }
            }

            $out = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
            foreach ($urls as $u) {
                $loc = htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $out[] = '  <url>';
                $out[] = "    <loc>{$loc}</loc>";
                $out[] = "    <lastmod>{$u['lastmod']}</lastmod>";
                $out[] = "    <changefreq>{$u['changefreq']}</changefreq>";
                $out[] = "    <priority>{$u['priority']}</priority>";
                $out[] = '  </url>';
            }
            $out[] = '</urlset>';

            return implode("\n", $out);
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
