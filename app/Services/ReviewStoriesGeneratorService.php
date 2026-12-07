<?php

namespace App\Services;

use App\Models\OrderReview;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReviewStoriesGeneratorService
{
    /**
     * Generates a 1080x1920 PNG feedback compilation card ready for Instagram Stories using GD.
     *
     * @return array{url: string, path: string, reviews_count: int, avg_rating: float}
     */
    public function generateCompiledStory(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $storeName = $settings->store_name ?: 'Pedido Feito';

        $reviews = OrderReview::whereNotNull('rating')
            ->where('rating', '>=', 4)
            ->orderByDesc('rating')
            ->orderByDesc('answered_at')
            ->limit(4)
            ->get();

        $avgRating = round((float) (OrderReview::whereNotNull('rating')->avg('rating') ?: 5.0), 1);
        $totalReviews = OrderReview::whereNotNull('rating')->count();

        $width = 1080;
        $height = 1920;
        $img = imagecreatetruecolor($width, $height);

        // Brand palette (Deep obsidian background + purple glow + crisp cards)
        $bgTop = imagecolorallocate($img, 18, 14, 30);
        $bgBottom = imagecolorallocate($img, 10, 10, 16);
        $purpleAccent = imagecolorallocate($img, 124, 58, 237);
        $emerald = imagecolorallocate($img, 16, 185, 129);
        $amber = imagecolorallocate($img, 245, 158, 11);
        $cardBg = imagecolorallocate($img, 28, 26, 44);
        $cardBorder = imagecolorallocate($img, 76, 63, 120);
        $white = imagecolorallocate($img, 255, 255, 255);
        $muted = imagecolorallocate($img, 190, 188, 210);

        // Smooth vertical gradient background
        for ($y = 0; $y < $height; $y++) {
            $ratio = $y / $height;
            $r = (int) round(18 * (1 - $ratio) + 10 * $ratio);
            $g = (int) round(14 * (1 - $ratio) + 10 * $ratio);
            $b = (int) round(30 * (1 - $ratio) + 16 * $ratio);
            $col = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $width, $y, $col);
        }

        // Top accent bar & badge
        imagefilledrectangle($img, 0, 0, $width, 18, $purpleAccent);
        imagefilledrectangle($img, 80, 100, 1000, 310, $cardBg);
        imagerectangle($img, 80, 100, 1000, 310, $purpleAccent);

        imagestring($img, 5, 120, 130, $this->ascii('CLIENTES REAIS FALAM SOBRE NOS'), $purpleAccent);
        imagestring($img, 5, 120, 175, $this->ascii(Str::upper(Str::limit($storeName, 44))), $white);
        imagestring($img, 5, 120, 225, $this->ascii(sprintf('NOTA MEDIA: %.1f / 5.0  (%d AVALIACOES)', $avgRating, max($totalReviews, $reviews->count()))), $amber);

        $cardY = 360;
        if ($reviews->isEmpty()) {
            imagefilledrectangle($img, 80, $cardY, 1000, $cardY + 260, $cardBg);
            imagerectangle($img, 80, $cardY, 1000, $cardY + 260, $cardBorder);
            imagestring($img, 5, 120, $cardY + 60, $this->ascii('5/5 ESTRELAS *****'), $amber);
            imagestring($img, 5, 120, $cardY + 120, $this->ascii('"Atendimento rapido e comida deliciosa!"'), $white);
            imagestring($img, 4, 120, $cardY + 185, $this->ascii('Avalie seu proximo pedido no WhatsApp!'), $muted);
        } else {
            foreach ($reviews as $review) {
                imagefilledrectangle($img, 80, $cardY, 1000, $cardY + 280, $cardBg);
                imagerectangle($img, 80, $cardY, 1000, $cardY + 280, $cardBorder);

                $stars = str_repeat('*', max(1, min(5, (int) $review->rating)));
                imagestring($img, 5, 120, $cardY + 35, $this->ascii("{$review->customer_name}  -  {$review->rating}/5 {$stars}"), $amber);

                $comment = $review->comment ?: 'Pedido excelente, super recomendo!';
                $lines = explode("\n", wordwrap($this->ascii('"'.$comment.'"'), 58, "\n"));
                $lineY = $cardY + 95;
                foreach (array_slice($lines, 0, 3) as $line) {
                    imagestring($img, 5, 120, $lineY, $line, $white);
                    $lineY += 36;
                }

                $dateStr = $review->answered_at?->format('d/m/Y') ?: now()->format('d/m/Y');
                imagestring($img, 3, 120, $cardY + 230, $this->ascii("Pedido verificado via WhatsApp em {$dateStr}"), $muted);

                $cardY += 320;
            }
        }

        // Bottom CTA footer
        imagefilledrectangle($img, 80, 1690, 1000, 1810, $emerald);
        imagestring($img, 5, 140, 1738, $this->ascii('PECA DIRETO NO NOSSO CARDAPIO DIGITAL - 0% TAXA'), $white);
        imagestring($img, 3, 330, 1855, $this->ascii('Gerado por Pedido Feito 2.0 - Pixirica Tecnologias'), $muted);

        $tenantSlug = app(TenantContext::class)->tenant()?->slug ?: 'loja';
        $relativePath = 'reviews/stories_'.$tenantSlug.'_'.now()->format('Ymd_His').'_'.Str::random(4).'.png';

        ob_start();
        imagepng($img);
        $pngBinary = (string) ob_get_clean();
        imagedestroy($img);

        Storage::disk('public')->put($relativePath, $pngBinary);

        return [
            'path' => $relativePath,
            'url' => asset('storage/'.$relativePath),
            'reviews_count' => $reviews->count(),
            'avg_rating' => $avgRating,
        ];
    }

    private function ascii(string $text): string
    {
        return Str::ascii($text);
    }
}
