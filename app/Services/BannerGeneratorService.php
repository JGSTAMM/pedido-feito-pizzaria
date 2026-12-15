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

        $prompt = "Ultra-realistic commercial widescreen 16:9 studio food photography of '{$subjectName}', {$themePrompt}. Compose the food dish hero on the right two-thirds of the frame over a dark rustic slate or wood surface, leaving clean moody dark negative space on the left third for UI typography. Warm editorial restaurant lighting, mouthwatering textures, shallow depth of field, 85mm lens. STRICTLY NO TEXT, NO LETTERS, NO PRICES, NO LOGOS, NO WATERMARKS.";
        $rawBytes = null;

        try {
            if ($provider === 'gemini') {
                foreach (['gemini-3.1-flash-image', 'gemini-2.5-flash-image'] as $geminiModel) {
                    $res = Http::timeout(25)
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->post(
                            "https://generativelanguage.googleapis.com/v1beta/models/{$geminiModel}:generateContent",
                            [
                                'contents' => [
                                    ['parts' => [['text' => $prompt]]],
                                ],
                                'generationConfig' => [
                                    'responseModalities' => ['IMAGE'],
                                    'imageConfig' => [
                                        'aspectRatio' => '16:9',
                                    ],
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
                                    break 2;
                                }
                            }
                        }
                    }

                    // Avoid burning quota on subsequent models when the API key itself returned 429/403
                    if (in_array($res->status(), [401, 403, 429], true)) {
                        break;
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
                        'size' => '1792x1024',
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
     * Generates a clean, full-bleed widescreen HD food photography banner for a product
     * (no pixelated GD bitmap text, no cartoon circles). Typography & CTA are rendered cleanly
     * in HTML/CSS by MenuBannerCarousel.
     */
    public function generateForProduct(
        Product $product,
        string $themePrompt = 'Iluminação de estúdio gastronômica, contraste quente',
        ?string $customImagePath = null,
        ?string $studioPreset = null,
        ?string $customBadge = null,
        ?string $customTitle = null,
        ?string $customSubtitle = null,
    ): MenuBanner {
        $publicUrl = $this->renderCleanWidescreenPhoto(
            product: $product,
            themePrompt: $themePrompt,
            customImagePath: $customImagePath,
            studioPreset: $studioPreset,
        );

        $priceVal = (float) ($product->promotional_price ?: $product->price);
        $subtitleRaw = trim((string) ($customSubtitle ?: $product->description ?: 'Preparado na hora com ingredientes frescos e selecionados.'));
        $badge = trim((string) ($customBadge ?: $this->resolveSmartBadgeText($product)));
        $title = trim((string) ($customTitle ?: $product->name));

        return MenuBanner::create([
            'product_id' => $product->id,
            'title' => Str::limit($title, 110, ''),
            'subtitle' => Str::limit($subtitleRaw, 120),
            'badge_text' => Str::upper(Str::limit($badge, 28, '')),
            'price' => $priceVal,
            'image_url' => $publicUrl,
            'theme_prompt' => $themePrompt,
            'is_active' => true,
            'is_ad_ready' => true,
            'display_order' => MenuBanner::count(),
        ]);
    }

    /**
     * Regenerates an existing banner with a clean full-bleed HD widescreen photograph,
     * replacing legacy GD bitmap banners in place.
     */
    public function regenerateBanner(
        MenuBanner $banner,
        ?string $themePrompt = null,
        ?string $customImagePath = null,
        ?string $studioPreset = null,
    ): MenuBanner {
        $product = $banner->product ?: ($banner->product_id ? Product::find($banner->product_id) : null);
        $theme = trim((string) ($themePrompt ?: $banner->theme_prompt ?: 'Iluminação de estúdio gastronômica, contraste quente'));

        $publicUrl = $this->renderCleanWidescreenPhoto(
            product: $product,
            themePrompt: $theme,
            customImagePath: $customImagePath,
            studioPreset: $studioPreset,
            fallbackName: $banner->title,
        );

        $oldUrl = (string) $banner->image_url;
        if ($oldUrl !== '' && str_starts_with($oldUrl, '/images/banners/') && ! str_starts_with($oldUrl, '/images/banners/studio/')) {
            $oldPath = public_path(ltrim($oldUrl, '/'));
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        $badge = $product ? $this->resolveSmartBadgeText($product) : 'DESTAQUE DO DIA';
        $subtitleRaw = trim((string) ($product?->description ?: $banner->subtitle ?: 'Preparado na hora com ingredientes frescos e selecionados.'));

        $banner->update([
            'image_url' => $publicUrl,
            'theme_prompt' => $theme,
            'badge_text' => Str::upper(Str::limit($badge, 28, '')),
            'subtitle' => Str::limit($subtitleRaw, 120),
            'price' => $product ? (float) ($product->promotional_price ?: $product->price) : $banner->price,
        ]);

        return $banner->fresh();
    }

    /**
     * Produces a clean 1200x540 full-bleed widescreen food photograph with subtle left-edge vignette
     * for crisp HTML typography contrast. Never burns bitmap text or cartoon shapes into the photo.
     */
    private function renderCleanWidescreenPhoto(
        ?Product $product,
        string $themePrompt,
        ?string $customImagePath = null,
        ?string $studioPreset = null,
        ?string $fallbackName = null,
    ): string {
        $dir = public_path('images/banners');
        if (! file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $subjectName = $product?->name ?: ($fallbackName ?: 'Destaque do Cardápio');
        $sourcePath = null;

        // 1. Explicit uploaded photo from the store owner
        if ($customImagePath !== null && is_file($customImagePath)) {
            $sourcePath = $customImagePath;
        }

        // 2. Explicit curated studio photo preset chosen by the store owner
        if ($sourcePath === null && $studioPreset !== null && $studioPreset !== '') {
            $sourcePath = $this->resolveStudioPresetBySlug($studioPreset);
        }

        // 3. Real product photo already uploaded on the catalog item
        if ($sourcePath === null && $product !== null) {
            $sourcePath = $this->resolveExistingProductImagePath($product);
        }

        // 4. Real AI photography (Gemini / OpenAI) when configured with available quota
        if ($sourcePath === null) {
            $sourcePath = $this->requestAiFoodIllustration($subjectName, $themePrompt);
        }

        // 5. Curated 16:9 HD studio food photography matching the dish category (never cartoon circles!)
        if ($sourcePath === null) {
            $sourcePath = $this->resolveStudioStockPhotoPath($subjectName, $product?->category);
        }

        $slug = Str::slug(Str::limit($subjectName, 42, ''));
        $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
        $filename = 'banner_'.($slug ?: 'destaque').'_'.Str::lower(Str::random(6)).'.'.$ext;
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;
        $publicUrl = '/images/banners/'.$filename;

        $targetW = 1200;
        $targetH = 540;
        $canvas = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        $bgDark = imagecolorallocate($canvas, 14, 12, 20);
        imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $bgDark);

        if ($sourcePath !== null && is_file($sourcePath)) {
            $source = @imagecreatefromstring((string) file_get_contents($sourcePath));
            if ($source) {
                $srcW = imagesx($source);
                $srcH = imagesy($source);

                // Cover-crop cleanly to 1200x540 while preserving the dish focal point
                $targetRatio = $targetW / $targetH;
                $srcRatio = $srcW / max(1, $srcH);

                if ($srcRatio > $targetRatio) {
                    $cropH = $srcH;
                    $cropW = (int) round($srcH * $targetRatio);
                    $srcX = (int) round(($srcW - $cropW) / 2);
                    $srcY = 0;
                } else {
                    $cropW = $srcW;
                    $cropH = (int) round($srcW / $targetRatio);
                    $srcX = 0;
                    $srcY = (int) round(($srcH - $cropH) / 2);
                }

                imagecopyresampled($canvas, $source, 0, 0, $srcX, $srcY, $targetW, $targetH, $cropW, $cropH);
            }
        }

        // Subtle left-side moody studio vignette so white/amber HTML text always has crisp contrast
        $vignetteWidth = (int) round($targetW * 0.46);
        for ($x = 0; $x < $vignetteWidth; $x += 2) {
            $progress = $x / max(1, $vignetteWidth);
            // Smooth cubic falloff from ~45% dark on far left to 0% transparent toward the dish
            $alpha = (int) round(72 + ($progress * $progress * 55));
            $alpha = max(68, min(127, $alpha));
            $shade = imagecolorallocatealpha($canvas, 10, 9, 14, $alpha);
            imagefilledrectangle($canvas, $x, 0, min($targetW, $x + 1), $targetH, $shade);
        }

        if ($ext === 'webp') {
            imagewebp($canvas, $fullPath, 84);
        } else {
            imagejpeg($canvas, $fullPath, 88);
        }

        return $publicUrl;
    }

    private function resolveSmartBadgeText(Product $product): string
    {
        $nameLower = mb_strtolower($product->name);
        if ((float) ($product->promotional_price ?? 0) > 0 && (float) $product->promotional_price < (float) $product->price) {
            return 'OFERTA ESPECIAL';
        }
        if (str_contains($nameLower, 'do dia')) {
            return 'OFERTA DO DIA';
        }
        if (str_contains($nameLower, 'combo')) {
            return 'COMBO ESPECIAL';
        }
        $cat = trim((string) ($product->category ?? ''));
        if ($cat !== '' && mb_strlen($cat) <= 22) {
            return 'DESTAQUE • '.$cat;
        }

        return 'DESTAQUE DA CASA';
    }

    /**
     * Resolves a curated HD 16:9 studio food photograph based on product name and category.
     */
    public function resolveStudioStockPhotoPath(string $subjectName, ?string $category = null): ?string
    {
        $haystack = Str::ascii(mb_strtolower($subjectName.' '.($category ?? '')));

        $slug = match (true) {
            preg_match('/(doce|chocol|morango|nutella|brigadeiro|prestigio|banoffee|sobremesa|romeu|sensacao|ouro branco|confete|ninho)/', $haystack) === 1 => 'pizza-doce',
            preg_match('/(combo|refri|coca|guarana|bebida|suco|cerveja|chopp)/', $haystack) === 1 => 'combo-bebida',
            preg_match('/(pizza|calabresa|mussarela|mucarela|frango|catupiry|marguerita|portuguesa|quatro queijos|pepperoni|broto|forno|borda)/', $haystack) === 1 => 'pizza-salgada',
            preg_match('/(burger|hamburg|smash|x-bacon|x-salada|x-tudo|xis|cheddar|brioche)/', $haystack) === 1 => 'burger-artesanal',
            preg_match('/(porcao|batata|fritas|isca|pastel|lanche|petisco|salgado|onion|aneis)/', $haystack) === 1 => 'porcao-lanche',
            default => 'prato-gourmet',
        };

        return $this->resolveStudioPresetBySlug($slug);
    }

    private function resolveStudioPresetBySlug(string $slug): ?string
    {
        $clean = preg_replace('/[^a-z0-9_-]/', '', strtolower($slug));
        if ($clean === '') {
            return null;
        }

        foreach (['jpg', 'webp', 'png'] as $ext) {
            $path = public_path("images/banners/studio/{$clean}.{$ext}");
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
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
        if ($sourcePath === null) {
            $sourcePath = $this->resolveStudioStockPhotoPath($subjectName, $product?->category);
        }

        if ($sourcePath !== null && file_exists($sourcePath)) {
            $source = @imagecreatefromstring((string) file_get_contents($sourcePath));
            if ($source) {
                imagecopyresampled($image, $source, 90, 70, 0, 0, 900, 560, imagesx($source), imagesy($source));
            }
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
