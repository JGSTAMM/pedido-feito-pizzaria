<?php

namespace Tests\Feature;

use App\Models\BlockedContact;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceAndRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['role' => 'admin']);
        StoreSetting::create(['store_name' => 'Pedido Feito', 'is_open' => true]);
    }

    public function test_attendance_dashboard_renders(): void
    {
        $this->actingAs($this->admin)
            ->get('/attendance')
            ->assertOk();
    }

    public function test_can_block_and_unblock_contact(): void
    {
        $res = $this->actingAs($this->admin)
            ->postJson('/attendance/block-contact', [
                'phone' => '11988887777',
                'name' => 'Spammer Test',
                'reason' => 'Trote constante',
            ]);

        $res->assertOk();
        $this->assertDatabaseHas('blocked_contacts', ['phone' => '11988887777']);

        $blocked = BlockedContact::where('phone', '11988887777')->first();
        $del = $this->actingAs($this->admin)
            ->deleteJson("/attendance/blocked-contacts/{$blocked->id}");

        $del->assertOk();
        $this->assertDatabaseMissing('blocked_contacts', ['phone' => '11988887777']);
    }

    public function test_can_update_recovery_coupon(): void
    {
        $res = $this->actingAs($this->admin)
            ->postJson('/attendance/recovery-coupon', [
                'code' => 'VOLTEI15',
                'discount_percentage' => 15,
            ]);

        $res->assertOk();
        $this->assertDatabaseHas('coupons', ['code' => 'VOLTEI15', 'discount_value' => 15]);
    }
}
