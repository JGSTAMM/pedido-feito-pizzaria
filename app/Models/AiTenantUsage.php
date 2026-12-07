<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiTenantUsage extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'ai_tenant_usage';

    protected $fillable = [
        'saas_tenant_id',
        'year_month',
        'messages_count',
        'tool_calls_count',
        'input_tokens',
        'output_tokens',
        'estimated_cost_usd',
    ];

    protected function casts(): array
    {
        return [
            'messages_count' => 'integer',
            'tool_calls_count' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'estimated_cost_usd' => 'float',
        ];
    }

    public static function currentMonthFor(?string $tenantId): self
    {
        $yearMonth = now()->format('Y-m');

        return static::withoutGlobalScopes()->firstOrCreate(
            [
                'saas_tenant_id' => $tenantId,
                'year_month' => $yearMonth,
            ],
            [
                'messages_count' => 0,
                'tool_calls_count' => 0,
                'input_tokens' => 0,
                'output_tokens' => 0,
                'estimated_cost_usd' => 0.0,
            ]
        );
    }
}
