<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OmnichannelDispatchService
{
    public function __construct(
        private readonly WhatsAppDispatchService $whatsAppDispatchService,
        private readonly MetaAdsService $metaAdsService,
    ) {}

    /**
     * Dispatches a real outbound message to WhatsApp (Coexy/Meta), Instagram Direct (Meta Send API),
     * Facebook Messenger (Meta Send API), or Google Business Messages (Google Business Communications API).
     *
     * @return array<string, mixed>
     */
    public function sendReply(
        AiConversation $conversation,
        string|array $messageText,
        bool $isHuman = false,
        ?StoreSetting $settings = null,
        ?string $idempotencyKey = null
    ): array {
        $settings ??= StoreSetting::current();
        $channel = strtolower(trim((string) $conversation->channel));
        $messages = is_array($messageText)
            ? array_values(array_filter(array_map(fn ($m) => trim((string) $m), $messageText)))
            : [trim($messageText)];
        $joinedText = implode("\n\n", $messages);

        if ($channel === 'whatsapp') {
            $explicitJid = trim((string) ($conversation->external_recipient_id ?? '')) ?: null;
            if (empty($conversation->customer_phone) && $explicitJid === null) {
                return [
                    'delivered' => false,
                    'provider' => 'whatsapp',
                    'reason' => 'missing_customer_phone',
                ];
            }

            if (count($messages) > 1) {
                return $this->whatsAppDispatchService->sendMessages(
                    (string) $conversation->customer_phone,
                    $messages,
                    $settings,
                    $idempotencyKey,
                    $explicitJid
                );
            }

            return $this->whatsAppDispatchService->sendMessage(
                (string) $conversation->customer_phone,
                $joinedText,
                $settings,
                $idempotencyKey,
                $explicitJid
            );
        }

        $messageText = $joinedText;

        if ($channel === 'instagram') {
            $creds = $this->metaAdsService->resolveCredentials($settings);
            $recipientId = trim((string) ($conversation->external_recipient_id ?? ''));

            if ($creds['access_token'] === '' || $creds['ig_user_id'] === '' || $recipientId === '') {
                return [
                    'delivered' => false,
                    'provider' => 'meta_instagram_send_api',
                    'reason' => 'missing_instagram_credentials_or_recipient_id',
                ];
            }

            try {
                $res = Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(12)
                    ->post("{$creds['graph_url']}/{$creds['ig_user_id']}/messages", [
                        'recipient' => ['id' => $recipientId],
                        'message' => ['text' => $messageText],
                    ]);

                return [
                    'delivered' => $res->successful(),
                    'provider' => 'meta_instagram_send_api',
                    'message_id' => $res->json('message_id'),
                    'recipient_id' => $res->json('recipient_id') ?? $recipientId,
                    'status_code' => $res->status(),
                    'error' => $res->successful() ? null : ($res->json('error.message') ?? 'HTTP '.$res->status()),
                ];
            } catch (\Throwable $e) {
                Log::warning('Instagram Send API dispatch failed: '.$e->getMessage());

                return [
                    'delivered' => false,
                    'provider' => 'meta_instagram_send_api',
                    'error' => $e->getMessage(),
                ];
            }
        }

        if ($channel === 'facebook') {
            $creds = $this->metaAdsService->resolveCredentials($settings);
            $recipientId = trim((string) ($conversation->external_recipient_id ?? ''));

            if ($creds['access_token'] === '' || $creds['page_id'] === '' || $recipientId === '') {
                return [
                    'delivered' => false,
                    'provider' => 'meta_messenger_send_api',
                    'reason' => 'missing_facebook_page_credentials_or_recipient_id',
                ];
            }

            try {
                $res = Http::withToken($creds['access_token'])
                    ->acceptJson()
                    ->timeout(12)
                    ->post("{$creds['graph_url']}/{$creds['page_id']}/messages", [
                        'recipient' => ['id' => $recipientId],
                        'messaging_type' => 'RESPONSE',
                        'message' => ['text' => $messageText],
                    ]);

                return [
                    'delivered' => $res->successful(),
                    'provider' => 'meta_messenger_send_api',
                    'message_id' => $res->json('message_id'),
                    'recipient_id' => $res->json('recipient_id') ?? $recipientId,
                    'status_code' => $res->status(),
                    'error' => $res->successful() ? null : ($res->json('error.message') ?? 'HTTP '.$res->status()),
                ];
            } catch (\Throwable $e) {
                Log::warning('Facebook Messenger Send API dispatch failed: '.$e->getMessage());

                return [
                    'delivered' => false,
                    'provider' => 'meta_messenger_send_api',
                    'error' => $e->getMessage(),
                ];
            }
        }

        if ($channel === 'google_business') {
            $agentToken = trim((string) ($settings->google_business_agent_token ?: config('services.google_business.agent_token', '')));
            $threadId = trim((string) ($conversation->external_thread_id ?? ''));

            if ($agentToken === '' || $threadId === '') {
                return [
                    'delivered' => false,
                    'provider' => 'google_business_messages_api',
                    'reason' => 'missing_google_business_token_or_thread_id',
                ];
            }

            try {
                $res = Http::withToken($agentToken)
                    ->acceptJson()
                    ->timeout(12)
                    ->post("https://businesscommunications.googleapis.com/v1/conversations/{$threadId}/messages", [
                        'messageId' => (string) Str::uuid(),
                        'representative' => [
                            'representativeType' => $isHuman ? 'HUMAN' : 'BOT',
                            'displayName' => $isHuman
                                ? ($settings->store_name ?: 'Atendente')
                                : ($settings->whatsapp_ai_agent_name ?: 'Maya'),
                        ],
                        'text' => $messageText,
                    ]);

                return [
                    'delivered' => $res->successful(),
                    'provider' => 'google_business_messages_api',
                    'message_id' => $res->json('name'),
                    'status_code' => $res->status(),
                    'error' => $res->successful() ? null : ($res->json('error.message') ?? 'HTTP '.$res->status()),
                ];
            } catch (\Throwable $e) {
                Log::warning('Google Business Messages API dispatch failed: '.$e->getMessage());

                return [
                    'delivered' => false,
                    'provider' => 'google_business_messages_api',
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'delivered' => false,
            'provider' => $channel,
            'reason' => 'unsupported_channel',
        ];
    }
}
