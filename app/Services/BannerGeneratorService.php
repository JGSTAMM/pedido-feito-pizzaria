<?php

namespace App\Services;

use App\Models\MenuBanner;
use App\Models\Product;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BannerGeneratorService
{
    /**
     * Requests a real AI food photography image from Google Gemini (Flash Image / Imagen 3)
     * or OpenAI (DALL-E 3) when an AI API key is configured.
     *
     * @return string|null Absolute path to the saved AI image file on disk, or null if unconfigured/failed.
     */
    public function requestAiFoodIllustration(string $subjectName, string $themePrompt, ?StoreSetting $settings = null): ?string
    {
        $settings ??= StoreSetting::current();
        $provider = strtolower(trim((string) ($settings->ai_provider ?: config('services.ai.provider', 'native_nlp'))));
        $apiKey = trim((string) ($settings->ai_api_key ?? ''));

        if ($apiKey === '' && $provider === 'gemini') {
            $apiKey = trim((string) config('services.ai.gemini_key', ''));
        } elseif ($apiKey === '' && $provider === 'openai') {
            $apiKey = trim((string) config('services.ai.openai_key', ''));
        } elseif ($apiKey === '' && config('services.ai.gemini_key')) {
            $provider = 'gemini';
            $apiKey = trim((string) config('services.ai.gemini_key', ''));
        } elseif ($apiKey === '' && config('services.ai.openai_key')) {
            $provider = 'openai';
            $apiKey = trim((string) config('services.ai.openai_key', ''));
        }

        if ($apiKey === '' || ! in_array($provider, ['gemini', 'openai'], true)) {
            return null;
        }

        $prompt = "Fotografia gastronômica comercial ultra realista de '{$subjectName}', {$themePrompt}, close-up apetitoso, iluminação profissional de estúdio, sem texto sobreposto.";
        $rawBytes = null;

        try {
            if ($provider === 'gemini') {
                $res = Http::timeout(25)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post(
                        'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent',
                        [
                        'contents' => [
                            ['parts' => [['text' => $prompt]]],
                        ],
                        'generationConfig' => [
                            'responseModalities' => ['TEXT', 'IMAGE'],
                        ],
                    ]
                );

                if ($res->successful()) {
                    $parts = (array) $res->json('candidates.0.content.parts', []);
                    foreach ($parts as $part) {
                        $b64 = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
                        if (is_string($b64) && $b64 !== '') {
                            $decoded = base64_decode($b64, true);
                            if ($decoded !== false && strlen($decoded) > 32) {
                                $rawBytes = $decoded;
                                break;
                            }
                        }
                    }
                }

                if ($rawBytes === null) {
                    $imagenRes = Http::timeout(25)->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/imagen-3.0-generate-002:predict?key={$apiKey}",
                        [
                            'instances' => [['prompt' => $prompt]],
                            'parameters' => ['sampleCount' => 1, 'aspectRatio' => '1:1'],
                        ]
                    );

                    if ($imagenRes->successful()) {
                        $b64 = $imagenRes->json('predictions.0.bytesBase64Encoded');
                        if (is_string($b64) && $b64 !== '') {
                            $decoded = base64_decode($b64, true);
                            if ($decoded !== false && strlen($decoded) > 32) {
                                $rawBytes = $decoded;
                            }
                        }
                    }
                }
            } elseif ($provider === 'openai') {
                $res = Http::withToken($apiKey)
                    ->acceptJson()
                    ->timeout(30)
                    ->post('https://api.openai.com/v1/images/generations', [
                        'model' => 'dall-e-3',
                        'prompt' => $prompt,
                        'n' => 1,
                        'size' => '1024x1024',
                        'response_format' => 'b64_json',
                    ]);

                if ($res->successful()) {
                    $b64 = $res->json('data.0.b64_json');
                    if (is_string($b64) && $b64 !== '') {
                        $decoded = base64_decode($b64, true);
                        if ($decoded !== false && strlen($decoded) > 32) {
                            $rawBytes = $decoded;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AI Food Illustration generation failed: '.$e->getMessage());

            return null;
        }

        if ($rawBytes === null) {
            return null;
        }

        $gdImg = @imagecreatefromstring($rawBytes);
        if (! $gdImg) {
            return null;
        }

        $dir = public_path('images/banners');
        if (! file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = 'ai_photo_'.Str::slug($subjectName).'_'.Str::lower(Str::random(6)).'.jpg';
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;
        imagejpeg($gdImg, $fullPath, 90);
        imagedestroy($gdImg);

        return $fullPath;
    }

    /**
     * Generates a high-quality promotional banner for a product using real product photography
     * or real AI-generated food photography (Gemini / OpenAI).
     */
    public function generateForProduct(Product $product, string $themePrompt = 'Iluminação de estúdio gastronômica, contraste quente'): MenuBanner
    {
        $dir = public_path('images/banners');
        if (! file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = 'banner_'.Str::slug($product->name).'_'.Str::lower(Str::random(6)).'.jpg';
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;
        $publicUrl = '/images/banners/'.$filename;

        $width = 900;
        $height = 480;

        $image = imagecreatetruecolor($width, $height);

        // Colors
        $darkBg = imagecolorallocate($image, 18, 16, 26);
        $accentGold = imagecolorallocate($image, 245, 158, 11);
        $white = imagecolorallocate($image, 255, 255, 255);
        $zincLight = imagecolorallocate($image, 228, 228, 231);
        $cardBg = imagecolorallocate($image, 32, 28, 48);
        $ctaRed = imagecolorallocate($image, 225, 29, 72);

        // Fill background
        imagefilledrectangle($image, 0, 0, $width, $height, $darkBg);

        // Draw ambient gradient / decorative circles
        for ($r = 300; $r > 0; $r -= 15) {
            $alphaColor = imagecolorallocatealpha($image, 124, 58, 237, (int) (127 - ($r / 300) * 40));
            imagefilledellipse($image, $width - 150, (int) ($height / 2), $r * 2, $r * 2, $alphaColor);
        }

        for ($r = 200; $r > 0; $r -= 20) {
            $goldAlpha = imagecolorallocatealpha($image, 245, 158, 11, (int) (127 - ($r / 200) * 35));
            imagefilledellipse($image, 100, 80, $r * 2, $r * 2, $goldAlpha);
        }

        // Left Container card
        imagefilledrectangle($image, 40, 40, (int) ($width / 2) + 60, $height - 40, $cardBg);

        // 1. Try existing product photo or generate via AI (Gemini / OpenAI)
        $sourcePath = $this->resolveExistingProductImagePath($product);
        if ($sourcePath === null) {
            $sourcePath = $this->requestAiFoodIllustration($product->name, $themePrompt);
        }

        $hasPhoto = false;
        if ($sourcePath !== null && file_exists($sourcePath)) {
            $source = @imagecreatefromstring((string) file_get_contents($sourcePath));
            if ($source) {
                $srcW = imagesx($source);
                $srcH = imagesy($source);
                $targetW = 380;
                $targetH = 380;
                imagecopyresampled($image, $source, $width - 410, 50, 0, 0, $targetW, $targetH, $srcW, $srcH);
                imagedestroy($source);
                $hasPhoto = true;
            }
        }

        if (! $hasPhoto) {
            $this->drawArtisanalFoodEmblem($image, $width - 220, (int) ($height / 2));
        }

        // Text Badges & Labels
        $badgeText = strtoupper(Str::ascii(Str::limit($product->name, 22)));
        imagefilledrectangle($image, 65, 75, 65 + (strlen($badgeText) * 10) + 24, 115, $accentGold);
        imagestring($image, 5, 75, 88, $badgeText, $darkBg);

        // Price formatting
        $priceVal = (float) ($product->promotional_price ?: $product->price);
        $priceText = 'R$ '.number_format($priceVal, 2, ',', '.');
        imagestring($image, 5, 65, 150, $priceText, $accentGold);

        // Subtitle / Description
        $subtitleRaw = $product->description ?: 'Feito na hora com ingredientes frescos e selecionados.';
        $subtitle = Str::ascii(Str::limit($subtitleRaw, 45));
        imagestring($image, 4, 65, 200, $subtitle, $zincLight);

        // CTA Button
        imagefilledrectangle($image, 65, $height - 120, 240, $height - 70, $ctaRed);
        imagestring($image, 5, 85, $height - 102, 'PECA AGORA >', $white);

        // Pixirica signature badge
        imagestring($image, 2, 65, $height - 55, 'Pedido Feito por Pixirica Tecnologias', $zincLight);

        // Save JPEG
        imagejpeg($image, $fullPath, 90);
        imagedestroy($image);

        return MenuBanner::create([
            'product_id' => $product->id,
            'title' => $product->name,
            'subtitle' => Str::limit($subtitleRaw, 45),
            'badge_text' => strtoupper(Str::limit($product->name, 22)),
            'price' => $priceVal,
            'image_url' => $publicUrl,
            'theme_prompt' => $themePrompt,
            'is_active' => true,
            'is_ad_ready' => true,
            'display_order' => MenuBanner::count(),
        ]);
    }

    /**
     * Generates a 1080x1080 square social media post graphic (for Instagram, Facebook, Google Business & TikTok),
     * persists it to public/images/banners/, updates $post->image_url, and returns the absolute URL.
     */
    public function generateForSocialPost(SocialPost $post, ?Product $product = null): string
    {
        if (app(TenantContext::class)->isHq()) {
            $publicUrl = $this->generateSaasBanner(
                $post->title ?: 'Sistema Completo para Restaurantes',
                '0% Comissao por Pedido · PDV · KDS · 11 IAs · 15 Dias Gratis',
                'TESTAR 15 DIAS GRATIS >',
                $post->platform ?: 'social',
            );
            $post->update(['image_url' => $publicUrl]);

            return $publicUrl;
        }

        $product ??= ($post->product_id ? Product::find($post->product_id) : Product::where('is_active_delivery', true)->first());
        $dir = public_path('images/banners');
        if (! file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = 'social_'.Str::slug($post->platform.'_'.$post->title).'_'.Str::lower(Str::random(6)).'.jpg';
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;

        $size = 1080;
        $image = imagecreatetruecolor($size, $size);

        $darkBg = imagecolorallocate($image, 15, 13, 24);
        $cardBg = imagecolorallocate($image, 28, 24, 44);
        $accentGold = imagecolorallocate($image, 245, 158, 11);
        $ctaRed = imagecolorallocate($image, 225, 29, 72);
        $white = imagecolorallocate($image, 255, 255, 255);
        $zincLight = imagecolorallocate($image, 212, 212, 216);

        imagefilledrectangle($image, 0, 0, $size, $size, $darkBg);

        for ($r = 450; $r > 0; $r -= 25) {
            $purpleGlow = imagecolorallocatealpha($image, 124, 58, 237, (int) (127 - ($r / 450) * 45));
            imagefilledellipse($image, 540, 420, $r * 2, $r * 2, $purpleGlow);
        }

        $subjectName = $product?->name ?: $post->title;
        $sourcePath = $product ? $this->resolveExistingProductImagePath($product) : null;
        if ($sourcePath === null) {
            $sourcePath = $this->requestAiFoodIllustration($subjectName, 'Fotografia comercial para Instagram e redes sociais');
        }

        $hasPhoto = false;
        if ($sourcePath !== null && file_exists($sourcePath)) {
            $source = @imagecreatefromstring((string) file_get_contents($sourcePath));
            if ($source) {
                imagecopyresampled($image, $source, 190, 90, 0, 0, 700, 560, imagesx($source), imagesy($source));
                imagedestroy($source);
                $hasPhoto = true;
            }
        }

        if (! $hasPhoto) {
            $this->drawArtisanalFoodEmblem($image, 540, 360, 220);
        }

        // Bottom info card
        imagefilledrectangle($image, 70, 690, 1010, 1010, $cardBg);
        $titleAscii = strtoupper(Str::ascii(Str::limit($post->title, 38)));
        imagestring($image, 5, 110, 735, $titleAscii, $accentGold);

        $captionAscii = Str::ascii(Str::limit(preg_replace('/\s+/', ' ', (string) $post->caption), 68));
        imagestring($image, 4, 110, 790, $captionAscii, $white);

        if ($product) {
            $priceVal = (float) ($product->promotional_price ?: $product->price);
            $priceText = 'OFERTA: R$ '.number_format($priceVal, 2, ',', '.');
            imagestring($image, 5, 110, 845, $priceText, $accentGold);
        }

        imagefilledrectangle($image, 110, 900, 430, 965, $ctaRed);
        imagestring($image, 5, 145, 924, 'PECA NO CARDAPIO >', $white);
        imagestring($image, 2, 650, 975, 'Desenvolvido por Pixirica Tecnologias', $zincLight);

        imagejpeg($image, $fullPath, 90);
        imagedestroy($image);

        $baseUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');
        $publicUrl = $baseUrl.'/images/banners/'.$filename;
        $post->update(['image_url' => $publicUrl]);

        return $publicUrl;
    }

    /**
     * Generates a 1080x1080 SaaS promotional banner for Pedido Feito 2.0 HQ (Meta Ads, Instagram, Facebook, TikTok).
     */
    public function generateSaasBanner(
        string $headline,
        string $subheadline = 'Cardapio Digital 0% Taxa · PDV · Salao · KDS · 11 IAs',
        string $ctaText = 'TESTE 15 DIAS GRATIS >',
        string $prefix = 'saas_hq',
    ): string {
        $dir = public_path('images/banners');
        if (! file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = 'saas_'.Str::slug($prefix.'_'.Str::limit($headline, 36)).'_'.Str::lower(Str::random(6)).'.jpg';
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;

        $size = 1080;
        $image = imagecreatetruecolor($size, $size);

        $bgDark = imagecolorallocate($image, 12, 10, 22);
        $cardBg = imagecolorallocate($image, 26, 22, 45);
        $purplePrimary = imagecolorallocate($image, 124, 58, 237);
        $emeraldAccent = imagecolorallocate($image, 16, 185, 129);
        $amberBadge = imagecolorallocate($image, 245, 158, 11);
        $white = imagecolorallocate($image, 255, 255, 255);
        $muted = imagecolorallocate($image, 203, 213, 225);

        imagefilledrectangle($image, 0, 0, $size, $size, $bgDark);

        for ($r = 460; $r > 0; $r -= 28) {
            $glow = imagecolorallocatealpha($image, 124, 58, 237, (int) (127 - ($r / 460) * 48));
            imagefilledellipse($image, 540, 360, $r * 2, $r * 2, $glow);
        }

        // Brand badge
        imagefilledrectangle($image, 80, 90, 440, 145, $purplePrimary);
        imagestring($image, 5, 110, 108, 'PEDIDO FEITO 2.0 • SAAS HQ', $white);

        // Central metric highlight box
        imagefilledrectangle($image, 80, 200, 1000, 620, $cardBg);
        imagefilledrectangle($image, 120, 245, 500, 295, $emeraldAccent);
        imagestring($image, 5, 145, 260, '0% DE COMISSAO POR PEDIDO', $bgDark);

        $headLine1 = strtoupper(Str::ascii(Str::limit($headline, 38)));
        imagestring($image, 5, 120, 345, $headLine1, $white);

        $subAscii = Str::ascii(Str::limit($subheadline, 58));
        imagestring($image, 4, 120, 415, $subAscii, $amberBadge);

        imagestring($image, 4, 120, 485, 'Plano Unico: R$ 120 a R$ 300/mes (teto fixo)', $muted);
        imagestring($image, 4, 120, 525, 'Cardapio Digital + PDV + KDS + 11 Agentes de IA', $muted);

        // CTA pill & footer
        imagefilledrectangle($image, 80, 690, 1000, 990, $cardBg);
        imagefilledrectangle($image, 120, 745, 560, 825, $emeraldAccent);
        imagestring($image, 5, 155, 775, strtoupper(Str::ascii(Str::limit($ctaText, 28))), $bgDark);

        imagestring($image, 5, 120, 875, 'WWW.PEDIDOFEITO.TECH/PLANOS', $white);
        imagestring($image, 3, 120, 935, 'Desenvolvido por Pixirica Tecnologias • Torres - RS', $muted);

        imagejpeg($image, $fullPath, 90);
        imagedestroy($image);

        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');

        return $baseUrl.'/images/banners/'.$filename;
    }

    private function resolveExistingProductImagePath(Product $product): ?string
    {
        if (empty($product->image)) {
            return null;
        }

        $candidates = [
            public_path('storage/'.ltrim((string) $product->image, '/')),
            public_path(ltrim((string) $product->image, '/')),
        ];

        foreach ($candidates as $path) {
            if (file_exists($path) && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function drawArtisanalFoodEmblem(\GdImage $image, int $cx, int $cy, int $radius = 155): void
    {
        $crustOuter = imagecolorallocate($image, 217, 119, 6);
        $crustInner = imagecolorallocate($image, 245, 158, 11);
        $sauceRed = imagecolorallocate($image, 185, 28, 28);
        $cheeseGold = imagecolorallocate($image, 253, 224, 71);
        $pepperoni = imagecolorallocate($image, 153, 27, 27);
        $basilGreen = imagecolorallocate($image, 22, 163, 74);

        imagefilledellipse($image, $cx, $cy, $radius * 2, $radius * 2, $crustOuter);
        imagefilledellipse($image, $cx, $cy, (int) ($radius * 1.84), (int) ($radius * 1.84), $crustInner);
        imagefilledellipse($image, $cx, $cy, (int) ($radius * 1.62), (int) ($radius * 1.62), $sauceRed);
        imagefilledellipse($image, $cx, $cy, (int) ($radius * 1.48), (int) ($radius * 1.48), $cheeseGold);

        $offsets = [
            [-45, -40], [45, -35], [-55, 30], [50, 40], [0, -65], [0, 60], [-15, 5], [30, 5],
        ];
        foreach ($offsets as [$dx, $dy]) {
            imagefilledellipse($image, $cx + $dx, $cy + $dy, 36, 36, $pepperoni);
        }

        imagefilledellipse($image, $cx - 20, $cy - 15, 18, 12, $basilGreen);
        imagefilledellipse($image, $cx + 22, $cy + 18, 18, 12, $basilGreen);
    }
}
