<?php

namespace Tests\Feature;

use App\Models\AiPendingAction;
use App\Models\Customer;
use App\Models\MarketingCampaign;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SpecialistAgentChatFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['role' => 'admin']);
        StoreSetting::create([
            'store_name' => 'Pizzaria Lucchese',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
        ]);

        config()->set('services.ai.master_provider', 'gemini');
        config()->set('services.ai.gemini_key', 'test_gemini_key_123');
        config()->set('services.ai.gemini_model', 'gemini-3.5-flash-lite');
        config()->set('services.ai.gemini_fallback_model', 'gemini-2.5-flash');
    }

    public function test_gemini_zero_arg_tool_call_serializes_args_as_json_object_not_array(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'functionCall' => [
                                    'id' => 'call_zero_arg_1',
                                    'name' => 'get_whatsapp_attendance_overview',
                                    'args' => [],
                                ],
                                'thoughtSignature' => 'sig_abc',
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 20],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'text' => "- **WhatsApp:** Pronto para atendimento\n- Quer disparar um aviso agora?",
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 160, 'candidatesTokenCount' => 30],
                ], 200),
        ]);

        $response = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'maya',
            'message' => 'como esta o atendimento hoje?',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('agent_message.metadata.provider', 'gemini')
            ->assertJsonPath('agent_message.metadata.tools_called.0', 'get_whatsapp_attendance_overview');

        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);

        // Verify Round 2 raw JSON body sent `"args":{}` (object) and NOT `"args":[]` (list)
        $round2RawBody = $recorded[1][0]->body();
        $this->assertStringContainsString('"args":{}', $round2RawBody);
        $this->assertStringNotContainsString('"args":[]', $round2RawBody);
    }

    public function test_maya_proposes_and_executes_whatsapp_broadcast_on_approval(): void
    {
        Customer::create([
            'name' => 'João Cliente',
            'phone' => '51999998888',
            'allow_marketing_dispatch' => true,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'functionCall' => [
                                    'id' => 'call_bc_1',
                                    'name' => 'propose_whatsapp_broadcast',
                                    'args' => [
                                        'title' => 'Pizzaria Aberta + Pizza do Dia R$ 70',
                                        'audience_filter' => 'all',
                                        'message_template' => 'Olá {nome}! A {loja} está aberta e hoje temos Pizza do Dia por R$ 70! Peça: {link_cardapio}',
                                    ],
                                ],
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 140, 'candidatesTokenCount' => 45],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'text' => 'Preparei o disparo **Pizzaria Aberta + Pizza do Dia R$ 70**. Clique em **Aprovar e Executar** abaixo.',
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 200, 'candidatesTokenCount' => 35],
                ], 200),
        ]);

        $chatRes = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'maya',
            'message' => 'vamos disparar aviso de pizzaria aberta e pizza do dia 70 reais',
        ]);

        $chatRes->assertOk()
            ->assertJsonPath('agent_message.metadata.pending_action.action_type', 'send_whatsapp_broadcast')
            ->assertJsonPath('agent_message.metadata.pending_action.status', 'pending');

        $actionId = $chatRes->json('agent_message.metadata.pending_action.id');
        $this->assertNotNull($actionId);

        $approveRes = $this->actingAs($this->admin)->postJson("/ai-agents/team/actions/{$actionId}/approve");
        $approveRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('action.status', 'executed');

        $this->assertDatabaseHas('marketing_campaigns', [
            'title' => 'Pizzaria Aberta + Pizza do Dia R$ 70',
            'channel' => 'whatsapp',
        ]);
        $this->assertSame('executed', AiPendingAction::find($actionId)?->status);
    }

    public function test_specialist_handoff_generates_one_click_handoff_metadata(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'functionCall' => [
                                    'id' => 'call_handoff_1',
                                    'name' => 'handoff_to_specialist',
                                    'args' => [
                                        'target_agent_id' => 'davi',
                                        'reason' => 'CMV e fechamento de caixa são especialidade do Davi.',
                                        'suggested_message' => 'Qual é o CMV estimado deste mês?',
                                    ],
                                ],
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 110, 'candidatesTokenCount' => 35],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'text' => 'Esse assunto é com o **Davi** (Gestor Financeiro). Clique no botão abaixo para abrir direto com ele.',
                            ]],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 170, 'candidatesTokenCount' => 25],
                ], 200),
        ]);

        $res = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'maya',
            'message' => 'qual meu CMV do mês?',
        ]);

        $res->assertOk()
            ->assertJsonPath('agent_message.metadata.handoff.agent_id', 'davi')
            ->assertJsonPath('agent_message.metadata.handoff.name', 'Davi')
            ->assertJsonPath('agent_message.action_taken', null);
    }

    public function test_upstream_failure_returns_honest_retryable_message_never_canned_fallback(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Service unavailable']], 503),
        ]);

        $res = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'maya',
            'message' => 'quero disparar uma promoção hoje',
        ]);

        $res->assertOk()
            ->assertJsonPath('agent_message.metadata.retryable', true)
            ->assertJsonPath('agent_message.metadata.original_prompt', 'quero disparar uma promoção hoje')
            ->assertJsonPath('agent_message.action_taken', null);

        $content = (string) $res->json('agent_message.content');
        $this->assertStringContainsString('Tentar novamente', $content);
        $this->assertStringNotContainsString('Atendimento WhatsApp & Omnichannel em tempo real', $content);
    }
}
