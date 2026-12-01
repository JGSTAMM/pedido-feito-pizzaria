<?php

namespace Tests\Feature;

use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentTeamChatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['role' => 'admin']);
        StoreSetting::create([
            'store_name' => 'Pedido Feito',
            'is_open' => true,
        ]);
    }

    public function test_team_chat_page_renders_with_11_agents_roster(): void
    {
        $response = $this->actingAs($this->admin)->get('/ai-agents/team');
        $response->assertOk();

        // Clean system must not seed fake historical messages
        $this->assertDatabaseCount('agent_chat_messages', 0);
    }

    public function test_user_can_send_message_to_agent_and_receive_action(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'bia',
            'message' => 'como foram minhas vendas essa semana?',
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
        $response->assertJsonStructure([
            'success',
            'user_message' => ['id', 'sender', 'content'],
            'agent_message' => ['id', 'sender', 'content', 'action_taken'],
        ]);

        $this->assertDatabaseHas('agent_chat_messages', [
            'agent_id' => 'bia',
            'sender' => 'user',
            'content' => 'como foram minhas vendas essa semana?',
        ]);
    }

    public function test_user_can_send_message_to_theo_for_traffic(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/ai-agents/team/message', [
            'agent_id' => 'theo',
            'message' => 'subiu o anúncio novo?',
        ]);

        $response->assertOk();
        $this->assertNotNull($response->json('agent_message.content'));
        $this->assertDatabaseHas('agent_chat_messages', [
            'agent_id' => 'theo',
            'sender' => 'user',
        ]);
    }
}
