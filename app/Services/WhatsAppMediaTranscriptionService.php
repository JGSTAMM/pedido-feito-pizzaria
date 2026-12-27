<?php

namespace App\Services;

use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppMediaTranscriptionService
{
    private const MAX_MEDIA_BYTES = 10485760; // 10 MB

    /**
     * Allowed host suffixes for authenticated WhatsApp / Coexy media downloads (SSRF defense).
     *
     * @var list<string>
     */
    private const ALLOWED_MEDIA_HOST_SUFFIXES = [
        '.facebook.com',
        '.fbcdn.net',
        '.whatsapp.net',
        '.whatsapp.com',
        '.coexy.com.br',
        'lookaside.fbsbx.com',
        'graph.facebook.com',
        'api.coexy.com.br',
    ];

    public function __construct(
        private readonly WhatsAppDispatchService $whatsAppDispatch,
    ) {}

    /**
     * Resolves active AI provider and API key from tenant StoreSetting or server config.
     *
     * @return array{provider: string, api_key: string}
     */
    public function resolveAiConfig(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::first();
        $provider = strtolower(trim((string) ($settings?->ai_provider ?: config('services.ai.provider', 'native_nlp'))));
        $apiKey = trim((string) ($settings?->ai_api_key ?? ''));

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

        if (! in_array($provider, ['gemini', 'openai'], true) || $apiKey === '') {
            return ['provider' => 'none', 'api_key' => ''];
        }

        return ['provider' => $provider, 'api_key' => $apiKey];
    }

    /**
     * Downloads WhatsApp audio/image media via Coexy / Meta Cloud API and transcribes/analyzes it
     * using Gemini or OpenAI, returning an explicit friendly fallback if credentials or download fail.
     *
     * @param  array<string, mixed>  $mediaPayload
     * @return array{
     *   ok: bool,
     *   status: string,
     *   provider: string,
     *   text: ?string,
     *   fallback_reply: ?string,
     *   media_id: ?string,
     *   mime_type: ?string
     * }
     */
    public function processMediaMessage(string $mediaType, array $mediaPayload, ?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::first();
        $mediaType = strtolower(trim($mediaType));
        $mediaId = trim((string) ($mediaPayload['id'] ?? '')) ?: null;
        $caption = trim((string) ($mediaPayload['caption'] ?? ''));
        $mimeType = $this->normalizeMimeType(
            (string) ($mediaPayload['mime_type'] ?? ($mediaType === 'audio' ? 'audio/ogg' : 'image/jpeg')),
            $mediaType
        );

        $ai = $this->resolveAiConfig($settings);

        // Image with caption and no AI Vision key -> still process the customer's caption text cleanly
        if ($mediaType === 'image' && $ai['api_key'] === '' && $caption !== '') {
            return [
                'ok' => true,
                'status' => 'caption_only',
                'provider' => 'caption',
                'text' => $caption,
                'fallback_reply' => null,
                'media_id' => $mediaId,
                'mime_type' => $mimeType,
            ];
        }

        if ($ai['api_key'] === '') {
            return [
                'ok' => false,
                'status' => 'fallback_no_ai_key',
                'provider' => 'none',
                'text' => null,
                'fallback_reply' => $this->buildFriendlyFallbackReply($mediaType, $settings, 'no_ai_key'),
                'media_id' => $mediaId,
                'mime_type' => $mimeType,
            ];
        }

        $downloaded = $this->downloadMediaBytes($mediaPayload, $mimeType, $settings);
        if ($downloaded === null) {
            if ($mediaType === 'image' && $caption !== '') {
                return [
                    'ok' => true,
                    'status' => 'caption_only',
                    'provider' => 'caption',
                    'text' => $caption,
                    'fallback_reply' => null,
                    'media_id' => $mediaId,
                    'mime_type' => $mimeType,
                ];
            }

            return [
                'ok' => false,
                'status' => 'fallback_download_failed',
                'provider' => $ai['provider'],
                'text' => null,
                'fallback_reply' => $this->buildFriendlyFallbackReply($mediaType, $settings, 'download_failed'),
                'media_id' => $mediaId,
                'mime_type' => $mimeType,
            ];
        }

        $bytes = $downloaded['bytes'];
        $effectiveMime = $downloaded['mime_type'];

        $extracted = $mediaType === 'audio'
            ? $this->transcribeAudio($ai['provider'], $ai['api_key'], $bytes, $effectiveMime)
            : $this->analyzeImage($ai['provider'], $ai['api_key'], $bytes, $effectiveMime, $caption);

        if ($extracted === null || trim($extracted) === '') {
            if ($mediaType === 'image' && $caption !== '') {
                return [
                    'ok' => true,
                    'status' => 'caption_only',
                    'provider' => 'caption',
                    'text' => $caption,
                    'fallback_reply' => null,
                    'media_id' => $mediaId,
                    'mime_type' => $effectiveMime,
                ];
            }

            return [
                'ok' => false,
                'status' => 'fallback_provider_error',
                'provider' => $ai['provider'],
                'text' => null,
                'fallback_reply' => $this->buildFriendlyFallbackReply($mediaType, $settings, 'provider_error'),
                'media_id' => $mediaId,
                'mime_type' => $effectiveMime,
            ];
        }

        $finalText = trim($extracted);
        if ($mediaType === 'image' && $caption !== '' && ! str_contains(mb_strtolower($finalText), mb_strtolower($caption))) {
            $finalText = $caption.' — '.$finalText;
        }

        return [
            'ok' => true,
            'status' => $mediaType === 'audio' ? 'transcribed' : 'image_analyzed',
            'provider' => $ai['provider'],
            'text' => $finalText,
            'fallback_reply' => null,
            'media_id' => $mediaId,
            'mime_type' => $effectiveMime,
        ];
    }

    /**
     * @param  array<string, mixed>  $mediaPayload
     * @return array{bytes: string, mime_type: string}|null
     */
    private function downloadMediaBytes(array $mediaPayload, string $defaultMime, ?StoreSetting $settings): ?array
    {
        if (! empty($mediaPayload['base64']) && is_string($mediaPayload['base64'])) {
            $maxEncodedBytes = (int) ceil(self::MAX_MEDIA_BYTES * 4 / 3) + 4;
            if (strlen($mediaPayload['base64']) > $maxEncodedBytes) {
                return null;
            }
            $decoded = base64_decode($mediaPayload['base64'], true);
            if ($decoded !== false && strlen($decoded) > 0 && strlen($decoded) <= self::MAX_MEDIA_BYTES) {
                return ['bytes' => $decoded, 'mime_type' => $defaultMime];
            }

            return null;
        }

        $coexy = $this->whatsAppDispatch->resolveCoexyCredentials($settings);
        $mediaId = trim((string) ($mediaPayload['id'] ?? ''));
        $directUrl = trim((string) ($mediaPayload['url'] ?? ''));

        if ($mediaId === '' && $directUrl === '') {
            return null;
        }

        if (! $coexy) {
            return null;
        }

        try {
            $downloadUrl = $directUrl;
            $mime = $defaultMime;

            if ($downloadUrl === '' && $mediaId !== '') {
                $metaRes = Http::timeout(12)
                    ->withToken($coexy['channel_token'])
                    ->get("{$coexy['base_url']}/{$mediaId}");

                if (! $metaRes->successful()) {
                    Log::warning('WhatsApp media metadata lookup failed', [
                        'media_id' => $mediaId,
                        'status' => $metaRes->status(),
                    ]);

                    return null;
                }

                $contentType = strtolower((string) $metaRes->header('Content-Type', ''));
                // Support proxies that stream the binary directly on GET /{mediaId}
                if (str_starts_with($contentType, 'audio/') || str_starts_with($contentType, 'image/')) {
                    $body = $metaRes->body();
                    if ($body === '' || strlen($body) > self::MAX_MEDIA_BYTES) {
                        return null;
                    }

                    return [
                        'bytes' => $body,
                        'mime_type' => $this->normalizeMimeType($contentType, str_starts_with($contentType, 'audio/') ? 'audio' : 'image'),
                    ];
                }

                $downloadUrl = trim((string) ($metaRes->json('url') ?? ''));
                if ($metaRes->json('mime_type')) {
                    $mime = $this->normalizeMimeType((string) $metaRes->json('mime_type'), str_starts_with($defaultMime, 'audio/') ? 'audio' : 'image');
                }
            }

            if ($downloadUrl === '' || ! $this->isAllowedMediaUrl($downloadUrl)) {
                Log::warning('WhatsApp media download blocked by URL policy', ['media_id' => $mediaId]);

                return null;
            }

            $binRes = Http::timeout(15)
                ->withToken($coexy['channel_token'])
                ->get($downloadUrl);

            if (! $binRes->successful()) {
                return null;
            }

            $bytes = $binRes->body();
            if ($bytes === '' || strlen($bytes) > self::MAX_MEDIA_BYTES) {
                return null;
            }

            return ['bytes' => $bytes, 'mime_type' => $mime];
        } catch (\Throwable $e) {
            Log::warning('WhatsApp media download exception: '.$e->getMessage());

            return null;
        }
    }

    private function transcribeAudio(string $provider, string $apiKey, string $bytes, string $mimeType): ?string
    {
        if ($provider === 'gemini') {
            $primaryModel = (string) config('services.ai.gemini_model', 'gemini-3.5-flash-lite');
            $fallbackModel = (string) config('services.ai.gemini_fallback_model', 'gemini-2.5-flash');
            $models = array_values(array_unique(array_filter([$primaryModel, $fallbackModel])));
            $encodedData = base64_encode($bytes);

            foreach ($models as $model) {
                try {
                    $res = Http::timeout(18)
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->post(
                            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                            [
                                'contents' => [[
                                    'parts' => [
                                        [
                                            'text' => 'Transcreva fielmente em português do Brasil o áudio enviado por um cliente de pizzaria/delivery. Retorne somente o texto falado, sem comentários extras.',
                                        ],
                                        [
                                            'inline_data' => [
                                                'mime_type' => $mimeType,
                                                'data' => $encodedData,
                                            ],
                                        ],
                                    ],
                                ]],
                            ]
                        );

                    if ($res->successful()) {
                        $text = trim((string) ($res->json('candidates.0.content.parts.0.text') ?? ''));
                        if ($text !== '') {
                            return $text;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("WhatsApp audio transcription failed on {$model}: ".$e->getMessage());
                }
            }

            return null;
        }

        try {
            if ($provider === 'openai') {
                $ext = match (true) {
                    str_contains($mimeType, 'mpeg'), str_contains($mimeType, 'mp3') => 'mp3',
                    str_contains($mimeType, 'mp4'), str_contains($mimeType, 'm4a') => 'm4a',
                    str_contains($mimeType, 'wav') => 'wav',
                    default => 'ogg',
                };

                $res = Http::timeout(20)
                    ->withToken($apiKey)
                    ->attach('file', $bytes, "whatsapp-audio.{$ext}")
                    ->post('https://api.openai.com/v1/audio/transcriptions', [
                        'model' => 'whisper-1',
                        'language' => 'pt',
                    ]);

                if ($res->successful()) {
                    return trim((string) ($res->json('text') ?? '')) ?: null;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsApp audio transcription failed: '.$e->getMessage());
        }

        return null;
    }

    private function analyzeImage(string $provider, string $apiKey, string $bytes, string $mimeType, string $caption = ''): ?string
    {
        $prompt = 'Um cliente de pizzaria/delivery enviou esta imagem pelo WhatsApp.'
            .($caption !== '' ? " Legenda do cliente: \"{$caption}\"." : '')
            .' Responda em português de forma curta e objetiva: se for comprovante PIX/pagamento, comece com "Comprovante PIX" e diga o valor; se for print de cardápio/pizza/promoção (ex.: Pizza do Dia), diga exatamente o nome do item mostrado; se for outra imagem, resuma em 1 frase.';

        $encodedData = base64_encode($bytes);

        if ($provider === 'gemini') {
            $primaryModel = (string) config('services.ai.gemini_model', 'gemini-3.5-flash-lite');
            $fallbackModel = (string) config('services.ai.gemini_fallback_model', 'gemini-2.5-flash');
            $models = array_values(array_unique(array_filter([$primaryModel, $fallbackModel])));

            foreach ($models as $model) {
                try {
                    $res = Http::timeout(18)
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->post(
                            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                            [
                                'contents' => [[
                                    'parts' => [
                                        ['text' => $prompt],
                                        [
                                            'inline_data' => [
                                                'mime_type' => $mimeType,
                                                'data' => $encodedData,
                                            ],
                                        ],
                                    ],
                                ]],
                            ]
                        );

                    if ($res->successful()) {
                        $text = trim((string) ($res->json('candidates.0.content.parts.0.text') ?? ''));
                        if ($text !== '') {
                            return $text;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("WhatsApp image analysis failed on {$model}: ".$e->getMessage());
                }
            }

            return null;
        }

        try {
            if ($provider === 'openai') {
                $dataUri = "data:{$mimeType};base64,{$encodedData}";
                $res = Http::timeout(20)
                    ->withToken($apiKey)
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => 'gpt-4o-mini',
                        'messages' => [[
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $prompt],
                                ['type' => 'image_url', 'image_url' => ['url' => $dataUri]],
                            ],
                        ]],
                        'max_tokens' => 200,
                    ]);

                if ($res->successful()) {
                    return trim((string) ($res->json('choices.0.message.content') ?? '')) ?: null;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsApp image analysis failed: '.$e->getMessage());
        }

        return null;
    }

    private function buildFriendlyFallbackReply(string $mediaType, ?StoreSetting $settings, string $reason): string
    {
        $menuUrl = $this->resolveTenantMenuUrl();

        if ($mediaType === 'audio') {
            return "Recebi seu áudio, mas não consegui ouvir agora 😅 Pode me escrever por texto o tamanho e os sabores, ou montar direto no cardápio?\n{$menuUrl}";
        }

        return "Recebi sua imagem! 📷 Pode me escrever por texto o que deseja pedir ou se é um comprovante?\n{$menuUrl}";
    }

    private function resolveTenantMenuUrl(): string
    {
        $baseUrl = rtrim((string) config('app.url', 'https://www.pedidofeito.tech'), '/');
        $slug = app(TenantContext::class)->tenant()?->slug;

        return $slug ? "{$baseUrl}/{$slug}" : "{$baseUrl}/menu";
    }

    private function normalizeMimeType(string $rawMime, string $mediaType): string
    {
        $clean = strtolower(trim(explode(';', $rawMime)[0] ?? ''));
        $expectedPrefix = $mediaType === 'audio' ? 'audio/' : 'image/';
        if ($clean === '' || ! str_starts_with($clean, $expectedPrefix) || ! preg_match('/^(audio|image)\/[a-z0-9\.\-\+]+$/', $clean)) {
            return $mediaType === 'audio' ? 'audio/ogg' : 'image/jpeg';
        }

        return $clean;
    }

    public function isAllowedMediaUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme !== 'https' || $host === '') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        foreach (self::ALLOWED_MEDIA_HOST_SUFFIXES as $allowed) {
            if (str_starts_with($allowed, '.')) {
                if (str_ends_with($host, $allowed)) {
                    return true;
                }
            } elseif ($host === $allowed) {
                return true;
            }
        }

        return false;
    }
}
