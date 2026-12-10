<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalAndOAuthComplianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_pages_render_200_with_exact_seo_lengths_and_pixirica_credits(): void
    {
        $routes = [
            '/politica-de-privacidade',
            '/termos-de-uso',
            '/exclusao-de-dados',
        ];

        foreach ($routes as $uri) {
            $response = $this->get($uri);
            $response->assertOk();

            $html = (string) $response->getContent();
            $this->assertStringContainsString('Pixirica Tecnologias', $html);
            $this->assertStringContainsString('rel="canonical"', $html);

            preg_match('/<title>(.*?)<\/title>/si', $html, $titleMatch);
            $title = html_entity_decode(trim((string) ($titleMatch[1] ?? '')), ENT_QUOTES, 'UTF-8');
            $titleLen = mb_strlen($title, 'UTF-8');
            $this->assertGreaterThanOrEqual(50, $titleLen, "Title too short on {$uri}: {$title} ({$titleLen})");
            $this->assertLessThanOrEqual(60, $titleLen, "Title too long on {$uri}: {$title} ({$titleLen})");

            preg_match('/<meta\s+name="description"\s+content="([^"]*)"/i', $html, $descMatch);
            $desc = html_entity_decode(trim((string) ($descMatch[1] ?? '')), ENT_QUOTES, 'UTF-8');
            $descLen = mb_strlen($desc, 'UTF-8');
            $this->assertGreaterThanOrEqual(120, $descLen, "Description too short on {$uri}: {$desc} ({$descLen})");
            $this->assertLessThanOrEqual(160, $descLen, "Description too long on {$uri}: {$desc} ({$descLen})");
        }

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $xml = (string) $sitemap->getContent();
        $this->assertStringContainsString('/politica-de-privacidade', $xml);
        $this->assertStringContainsString('/termos-de-uso', $xml);
        $this->assertStringContainsString('/exclusao-de-dados', $xml);
    }

    public function test_meta_data_deletion_callback_validates_hmac_and_returns_confirmation_code(): void
    {
        $secret = 'test_meta_app_secret_12345';
        config()->set('services.meta.app_secret', $secret);

        // Missing or invalid signed_request must be rejected
        $this->postJson('/api/webhooks/meta/data-deletion', ['signed_request' => 'bad.sig'])
            ->assertStatus(403);

        // Valid Meta HMAC-SHA256 signed_request
        $payload = json_encode(['user_id' => '17841400000000001', 'algorithm' => 'HMAC-SHA256']);
        $encodedPayload = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        $rawSig = hash_hmac('sha256', $encodedPayload, $secret, true);
        $encodedSig = rtrim(strtr(base64_encode($rawSig), '+/', '-_'), '=');
        $signedRequest = "{$encodedSig}.{$encodedPayload}";

        $res = $this->postJson('/api/webhooks/meta/data-deletion', [
            'signed_request' => $signedRequest,
        ]);

        $res->assertOk()
            ->assertJsonStructure(['url', 'confirmation_code']);

        $code = (string) $res->json('confirmation_code');
        $this->assertStringStartsWith('PF-DEL-', $code);
        $this->assertStringContainsString("/exclusao-de-dados?code={$code}", (string) $res->json('url'));
    }
}
