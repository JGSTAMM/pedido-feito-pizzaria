<?php

namespace App\Services;

use App\Models\AiTenantUsage;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PlatformAiGateway
{
    private const MAX_TOOL_ROUNDS = 4;

    /**
     * Resolves active credential source in strict security order:
     * 1. Tenant BYOK key (if configured in Advanced Mode — does not consume platform quota)
     * 2. Platform Master key from .env (checks monthly tenant quota)
     * 3. Fallback (native_nlp)
     *
     * @return array{ok: bool, provider: string, model: ?string, api_key: ?string, is_byok: bool, reason: ?string}
     */
    public function resolveCredential(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $tenantProvider = strtolower(trim((string) ($settings->ai_provider ?? '')));
        $tenantKey = trim((string) ($settings->ai_api_key ?? ''));

        if ($tenantKey !== '' && in_array($tenantProvider, ['gemini', 'openai'], true)) {
            return [
                'ok' => true,
                'provider' => $tenantProvider,
                'model' => $tenantProvider === 'gemini'
                    ? (string) config('services.ai.gemini_model', 'gemini-3.5-flash-lite')
                    : (string) config('services.ai.openai_model', 'gpt-4o-mini'),
                'api_key' => $tenantKey,
                'is_byok' => true,
                'reason' => null,
            ];
        }

        $masterProvider = strtolower(trim((string) config('services.ai.master_provider', 'gemini')));
        $geminiKey = trim((string) config('services.ai.gemini_key', ''));
        $openaiKey = trim((string) config('services.ai.openai_key', ''));

        $resolvedProvider = null;
        $resolvedKey = '';

        if ($masterProvider === 'openai' && $openaiKey !== '') {
            $resolvedProvider = 'openai';
            $resolvedKey = $openaiKey;
        } elseif ($geminiKey !== '') {
            $resolvedProvider = 'gemini';
            $resolvedKey = $geminiKey;
        } elseif ($openaiKey !== '') {
            $resolvedProvider = 'openai';
            $resolvedKey = $openaiKey;
        }

        if ($resolvedProvider === null || $resolvedKey === '') {
            return [
                'ok' => false,
                'provider' => 'native_nlp',
                'model' => null,
                'api_key' => null,
                'is_byok' => false,
                'reason' => 'no_key',
            ];
        }

        $snapshot = $this->getUsageSnapshot();
        if ($snapshot['quota_exceeded']) {
            return [
                'ok' => false,
                'provider' => $resolvedProvider,
                'model' => null,
                'api_key' => null,
                'is_byok' => false,
                'reason' => 'quota_exceeded',
            ];
        }

        return [
            'ok' => true,
            'provider' => $resolvedProvider,
            'model' => $resolvedProvider === 'gemini'
                ? (string) config('services.ai.gemini_model', 'gemini-3.5-flash-lite')
                : (string) config('services.ai.openai_model', 'gpt-4o-mini'),
            'api_key' => $resolvedKey,
            'is_byok' => false,
            'reason' => null,
        ];
    }

    /**
     * Returns current month AI usage and quota limit for the active or specified tenant.
     *
     * @return array<string, mixed>
     */
    public function getUsageSnapshot(?SaasTenant $tenant = null, ?StoreSetting $settings = null): array
    {
        $tenant ??= app(TenantContext::class)->tenant();
        $tenantId = $tenant?->id;
        $settings ??= StoreSetting::first();

        $limit = $tenant
            ? $tenant->effectiveAiMonthlyLimit()
            : max(100, (int) config('services.ai.default_monthly_quota', 1000));

        $usage = AiTenantUsage::currentMonthFor($tenantId);
        $used = (int) $usage->messages_count;
        $remaining = max(0, $limit - $used);
        $percent = $limit > 0 ? min(100, (int) round(($used / $limit) * 100)) : 0;

        $byokActive = trim((string) ($settings?->ai_api_key ?? '')) !== ''
            && in_array($settings?->ai_provider, ['gemini', 'openai'], true);

        $hasMasterKey = trim((string) config('services.ai.gemini_key', '')) !== ''
            || trim((string) config('services.ai.openai_key', '')) !== '';

        $masterProvider = strtolower(trim((string) config('services.ai.master_provider', 'gemini')));
        $model = $masterProvider === 'openai' && trim((string) config('services.ai.openai_key', '')) !== ''
            ? (string) config('services.ai.openai_model', 'gpt-4o-mini')
            : (string) config('services.ai.gemini_model', 'gemini-3.5-flash-lite');

        return [
            'year_month' => $usage->year_month,
            'used' => $used,
            'limit' => $limit,
            'remaining' => $remaining,
            'percent' => $percent,
            'tool_calls_count' => (int) $usage->tool_calls_count,
            'input_tokens' => (int) $usage->input_tokens,
            'output_tokens' => (int) $usage->output_tokens,
            'estimated_cost_usd' => (float) $usage->estimated_cost_usd,
            'quota_exceeded' => ! $byokActive && $used >= $limit,
            'byok_active' => $byokActive,
            'platform_ai_configured' => $hasMasterKey || $byokActive,
            'provider' => $byokActive ? (string) $settings->ai_provider : ($hasMasterKey ? $masterProvider : 'native_nlp'),
            'model' => ($hasMasterKey || $byokActive) ? $model : 'native_nlp',
        ];
    }

    /**
     * Executes a chat turn with native Gemini / OpenAI Function/Tool Calling loop.
     *
     * @param  array<int, array<string, mixed>>  $tools
     * @param  callable(string, array<string, mixed>): array<string, mixed>  $toolExecutor
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{ok: bool, text: ?string, provider: string, model: ?string, reason: ?string, tool_calls_executed: int, input_tokens: int, output_tokens: int}
     */
    public function chatWithTools(
        string $systemPrompt,
        string $userMessage,
        array $tools,
        callable $toolExecutor,
        ?StoreSetting $settings = null,
        array $history = []
    ): array {
        $cred = $this->resolveCredential($settings);
        if (! $cred['ok']) {
            return [
                'ok' => false,
                'text' => null,
                'provider' => $cred['provider'],
                'model' => $cred['model'],
                'reason' => $cred['reason'],
                'tool_calls_executed' => 0,
                'input_tokens' => 0,
                'output_tokens' => 0,
            ];
        }

        try {
            if ($cred['provider'] === 'gemini') {
                $primaryModel = (string) $cred['model'];
                $modelsToTry = [$primaryModel];
                $fallbackModel = (string) config('services.ai.gemini_fallback_model', 'gemini-2.5-flash');
                if ($fallbackModel !== '' && $fallbackModel !== $primaryModel) {
                    $modelsToTry[] = $fallbackModel;
                }

                $result = null;
                foreach ($modelsToTry as $idx => $modelCandidate) {
                    $result = $this->runGeminiToolLoop(
                        (string) $cred['api_key'],
                        $modelCandidate,
                        $systemPrompt,
                        $userMessage,
                        $tools,
                        $toolExecutor,
                        $history
                    );

                    if ($result['ok']) {
                        break;
                    }

                    // Only retry / try fallback on transient or model-level failures
                    $reason = (string) ($result['reason'] ?? '');
                    $isRetryable = in_array($reason, ['http_429', 'http_500', 'http_502', 'http_503', 'http_504', 'http_404', 'empty_response', 'upstream_error'], true);
                    if (! $isRetryable) {
                        break;
                    }

                    // One quick retry on the same model before stepping to fallback
                    if ($idx === 0 && in_array($reason, ['http_429', 'http_500', 'http_502', 'http_503', 'http_504'], true)) {
                        usleep(350000);
                        $retryResult = $this->runGeminiToolLoop(
                            (string) $cred['api_key'],
                            $modelCandidate,
                            $systemPrompt,
                            $userMessage,
                            $tools,
                            $toolExecutor,
                            $history
                        );
                        if ($retryResult['ok']) {
                            $result = $retryResult;
                            break;
                        }
                        $result = $retryResult;
                    }
                }
            } else {
                $result = $this->runOpenAiToolLoop((string) $cred['api_key'], (string) $cred['model'], $systemPrompt, $userMessage, $tools, $toolExecutor, $history);
            }

            if ($result['ok']) {
                $this->recordUsage(
                    provider: $cred['provider'],
                    isByok: $cred['is_byok'],
                    toolCalls: $result['tool_calls_executed'],
                    inputTokens: $result['input_tokens'],
                    outputTokens: $result['output_tokens']
                );
            }

            return $result;
        } catch (\Throwable $e) {
            Log::warning('PlatformAiGateway chatWithTools failed', [
                'provider' => $cred['provider'],
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'text' => null,
                'provider' => $cred['provider'],
                'model' => $cred['model'],
                'reason' => 'upstream_error',
                'tool_calls_executed' => 0,
                'input_tokens' => 0,
                'output_tokens' => 0,
            ];
        }
    }

    /**
     * Executes a single text generation turn (no tool loop) using Platform Master Key + quota tracking.
     *
     * @return array{ok: bool, text: ?string, provider: string, reason: ?string}
     */
    public function simpleChat(
        string $systemPrompt,
        string $userMessage,
        ?StoreSetting $settings = null,
        int $maxTokens = 300
    ): array {
        $cred = $this->resolveCredential($settings);
        if (! $cred['ok']) {
            return [
                'ok' => false,
                'text' => null,
                'provider' => $cred['provider'],
                'reason' => $cred['reason'],
            ];
        }

        try {
            $inTokens = 0;
            $outTokens = 0;
            $text = null;

            if ($cred['provider'] === 'gemini') {
                $primaryModel = (string) $cred['model'];
                $modelsToTry = [$primaryModel];
                $fallbackModel = (string) config('services.ai.gemini_fallback_model', 'gemini-2.5-flash');
                if ($fallbackModel !== '' && $fallbackModel !== $primaryModel) {
                    $modelsToTry[] = $fallbackModel;
                }

                foreach ($modelsToTry as $modelCandidate) {
                    try {
                        $res = Http::timeout(12)
                            ->acceptJson()
                            ->withHeaders(['x-goog-api-key' => (string) $cred['api_key']])
                            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$modelCandidate}:generateContent", [
                                'system_instruction' => [
                                    'parts' => [['text' => $systemPrompt]],
                                ],
                                'contents' => [
                                    ['role' => 'user', 'parts' => [['text' => $userMessage]]],
                                ],
                                'generationConfig' => [
                                    'maxOutputTokens' => $maxTokens,
                                ],
                            ]);

                        if ($res->successful()) {
                            $text = $this->extractGeminiText($res->json('candidates.0.content.parts', []));
                            $inTokens = (int) $res->json('usageMetadata.promptTokenCount', 0);
                            $outTokens = (int) $res->json('usageMetadata.candidatesTokenCount', 0);
                            if ($text !== null && $text !== '') {
                                break;
                            }
                        }
                    } catch (\Throwable $geminiEx) {
                        Log::warning("PlatformAiGateway simpleChat attempt failed on {$modelCandidate}", [
                            'error' => $geminiEx->getMessage(),
                        ]);
                    }
                }
            } else {
                $model = (string) $cred['model'];
                $res = Http::timeout(12)
                    ->acceptJson()
                    ->withToken((string) $cred['api_key'])
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => $model,
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userMessage],
                        ],
                        'max_tokens' => $maxTokens,
                    ]);

                if ($res->successful()) {
                    $text = trim((string) $res->json('choices.0.message.content')) ?: null;
                    $inTokens = (int) $res->json('usage.prompt_tokens', 0);
                    $outTokens = (int) $res->json('usage.completion_tokens', 0);
                }
            }

            if ($text !== null && $text !== '') {
                $this->recordUsage($cred['provider'], $cred['is_byok'], 0, $inTokens, $outTokens);

                return [
                    'ok' => true,
                    'text' => $text,
                    'provider' => $cred['provider'],
                    'reason' => null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('PlatformAiGateway simpleChat failed', ['error' => $e->getMessage()]);
        }

        return [
            'ok' => false,
            'text' => null,
            'provider' => $cred['provider'],
            'reason' => 'upstream_error',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $tools
     * @param  callable(string, array<string, mixed>): array<string, mixed>  $toolExecutor
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function runGeminiToolLoop(
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userMessage,
        array $tools,
        callable $toolExecutor,
        array $history
    ): array {
        $contents = $this->normalizeGeminiContents($history, $userMessage);

        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
        $toolCallsExecuted = 0;
        $inputTokens = 0;
        $outputTokens = 0;
        $finalText = null;

        for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
            $payload = [
                'system_instruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => 0.4,
                    'maxOutputTokens' => 700,
                ],
            ];

            if ($tools !== []) {
                $payload['tools'] = [['functionDeclarations' => $tools]];
            }

            $res = Http::timeout(22)
                ->acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post($endpoint, $payload);

            if (! $res->successful()) {
                Log::warning('PlatformAiGateway Gemini HTTP error', [
                    'model' => $model,
                    'round' => $round,
                    'status' => $res->status(),
                    'body' => mb_substr($res->body(), 0, 500),
                ]);

                return [
                    'ok' => false,
                    'text' => null,
                    'provider' => 'gemini',
                    'model' => $model,
                    'reason' => 'http_'.$res->status(),
                    'tool_calls_executed' => $toolCallsExecuted,
                    'input_tokens' => $inputTokens,
                    'output_tokens' => $outputTokens,
                ];
            }

            $inputTokens += (int) $res->json('usageMetadata.promptTokenCount', 0);
            $outputTokens += (int) $res->json('usageMetadata.candidatesTokenCount', 0);

            $parts = $res->json('candidates.0.content.parts', []);
            if (! is_array($parts)) {
                $parts = [];
            }

            $functionCalls = array_values(array_filter(
                $parts,
                fn ($p) => is_array($p) && isset($p['functionCall']['name'])
            ));

            if ($functionCalls === []) {
                $finalText = $this->extractGeminiText($parts);
                break;
            }

            $contents[] = [
                'role' => 'model',
                'parts' => $this->normalizeGeminiModelParts($parts),
            ];

            $responseParts = [];
            foreach ($functionCalls as $part) {
                $fc = $part['functionCall'];
                $fnName = (string) $fc['name'];
                $fnArgs = is_array($fc['args'] ?? null) ? $fc['args'] : [];
                $toolOutput = $toolExecutor($fnName, $fnArgs);
                $toolCallsExecuted++;

                $fnResp = [
                    'name' => $fnName,
                    'response' => ['result' => $toolOutput],
                ];
                if (! empty($fc['id'])) {
                    $fnResp['id'] = (string) $fc['id'];
                }

                $responseParts[] = ['functionResponse' => $fnResp];
            }

            $contents[] = [
                'role' => 'user',
                'parts' => $responseParts,
            ];
        }

        if ($finalText === null || trim($finalText) === '') {
            return [
                'ok' => false,
                'text' => null,
                'provider' => 'gemini',
                'model' => $model,
                'reason' => 'empty_response',
                'tool_calls_executed' => $toolCallsExecuted,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
            ];
        }

        return [
            'ok' => true,
            'text' => trim($finalText),
            'provider' => 'gemini',
            'model' => $model,
            'reason' => null,
            'tool_calls_executed' => $toolCallsExecuted,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $tools
     * @param  callable(string, array<string, mixed>): array<string, mixed>  $toolExecutor
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function runOpenAiToolLoop(
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userMessage,
        array $tools,
        callable $toolExecutor,
        array $history
    ): array {
        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];
        foreach (array_slice($history, -8) as $h) {
            $messages[] = [
                'role' => $h['role'] === 'agent' ? 'assistant' : 'user',
                'content' => (string) $h['content'],
            ];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        $openAiTools = array_map(fn (array $t) => [
            'type' => 'function',
            'function' => $t,
        ], $tools);

        $toolCallsExecuted = 0;
        $inputTokens = 0;
        $outputTokens = 0;
        $finalText = null;

        for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
            $payload = [
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => 450,
            ];
            if ($openAiTools !== []) {
                $payload['tools'] = $openAiTools;
            }

            $res = Http::timeout(20)
                ->acceptJson()
                ->withToken($apiKey)
                ->post('https://api.openai.com/v1/chat/completions', $payload);

            if (! $res->successful()) {
                return [
                    'ok' => false,
                    'text' => null,
                    'provider' => 'openai',
                    'model' => $model,
                    'reason' => 'http_'.$res->status(),
                    'tool_calls_executed' => $toolCallsExecuted,
                    'input_tokens' => $inputTokens,
                    'output_tokens' => $outputTokens,
                ];
            }

            $inputTokens += (int) $res->json('usage.prompt_tokens', 0);
            $outputTokens += (int) $res->json('usage.completion_tokens', 0);

            $choiceMsg = $res->json('choices.0.message', []);
            $toolCalls = is_array($choiceMsg['tool_calls'] ?? null) ? $choiceMsg['tool_calls'] : [];

            if ($toolCalls === []) {
                $finalText = trim((string) ($choiceMsg['content'] ?? '')) ?: null;
                break;
            }

            $messages[] = $choiceMsg;

            foreach ($toolCalls as $tc) {
                $fnName = (string) ($tc['function']['name'] ?? '');
                $rawArgs = (string) ($tc['function']['arguments'] ?? '{}');
                $decoded = json_decode($rawArgs, true);
                $fnArgs = is_array($decoded) ? $decoded : [];
                $toolOutput = $toolExecutor($fnName, $fnArgs);
                $toolCallsExecuted++;

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) ($tc['id'] ?? 'call_'.$round),
                    'content' => json_encode($toolOutput, JSON_UNESCAPED_UNICODE) ?: '{}',
                ];
            }
        }

        if ($finalText === null || $finalText === '') {
            return [
                'ok' => false,
                'text' => null,
                'provider' => 'openai',
                'model' => $model,
                'reason' => 'empty_response',
                'tool_calls_executed' => $toolCallsExecuted,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
            ];
        }

        return [
            'ok' => true,
            'text' => $finalText,
            'provider' => 'openai',
            'model' => $model,
            'reason' => null,
            'tool_calls_executed' => $toolCallsExecuted,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
        ];
    }

    /**
     * Ensures Gemini multiturn contents strictly alternate user/model and start with user.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array<string, mixed>>
     */
    private function normalizeGeminiContents(array $history, string $userMessage): array
    {
        $contents = [];
        foreach (array_slice($history, -8) as $h) {
            $text = trim((string) ($h['content'] ?? ''));
            if ($text === '') {
                continue;
            }
            $role = ($h['role'] ?? '') === 'agent' ? 'model' : 'user';
            if ($contents === [] && $role === 'model') {
                continue;
            }
            $lastIdx = count($contents) - 1;
            if ($lastIdx >= 0 && $contents[$lastIdx]['role'] === $role) {
                $contents[$lastIdx]['parts'][0]['text'] .= "\n".$text;
            } else {
                $contents[] = [
                    'role' => $role,
                    'parts' => [['text' => $text]],
                ];
            }
        }

        $lastIdx = count($contents) - 1;
        if ($lastIdx >= 0 && $contents[$lastIdx]['role'] === 'user') {
            $contents[$lastIdx]['parts'][0]['text'] .= "\n".$userMessage;
        } else {
            $contents[] = [
                'role' => 'user',
                'parts' => [['text' => $userMessage]],
            ];
        }

        return $contents;
    }

    /**
     * Normalizes model parts echoed back to Gemini during tool calling so empty
     * functionCall.args serializes as JSON object `{}` instead of JSON array `[]`.
     *
     * @param  array<int, mixed>  $parts
     * @return array<int, mixed>
     */
    private function normalizeGeminiModelParts(array $parts): array
    {
        return array_map(function ($part) {
            if (! is_array($part) || ! isset($part['functionCall']) || ! is_array($part['functionCall'])) {
                return $part;
            }

            $fc = $part['functionCall'];
            $args = $fc['args'] ?? [];
            $fc['args'] = (is_array($args) && $args !== []) ? $args : (object) [];
            $part['functionCall'] = $fc;

            return $part;
        }, $parts);
    }

    /**
     * Concatenates Gemini text parts directly (without injecting artificial "\n" mid-token)
     * and skips internal thinking parts when present.
     *
     * @param  array<int, mixed>  $parts
     */
    private function extractGeminiText(array $parts): ?string
    {
        $chunks = [];
        foreach ($parts as $part) {
            if (! is_array($part) || ! empty($part['thought'])) {
                continue;
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $chunks[] = $part['text'];
            }
        }

        $joined = trim(implode('', $chunks));

        return $joined !== '' ? $joined : null;
    }

    private function recordUsage(
        string $provider,
        bool $isByok,
        int $toolCalls,
        int $inputTokens,
        int $outputTokens
    ): void {
        if ($isByok) {
            return;
        }

        $tenantId = app(TenantContext::class)->id();
        $usage = AiTenantUsage::currentMonthFor($tenantId);

        // Approximate public cloud pricing for cost visibility (USD)
        $inRate = $provider === 'openai' ? 0.00000015 : 0.00000015;
        $outRate = $provider === 'openai' ? 0.00000060 : 0.00000060;
        $cost = round(($inputTokens * $inRate) + ($outputTokens * $outRate), 6);

        DB::table('ai_tenant_usage')
            ->where('id', $usage->id)
            ->update([
                'messages_count' => DB::raw('messages_count + 1'),
                'tool_calls_count' => DB::raw('tool_calls_count + '.max(0, $toolCalls)),
                'input_tokens' => DB::raw('input_tokens + '.max(0, $inputTokens)),
                'output_tokens' => DB::raw('output_tokens + '.max(0, $outputTokens)),
                'estimated_cost_usd' => DB::raw('estimated_cost_usd + '.$cost),
                'updated_at' => now(),
            ]);
    }
}
