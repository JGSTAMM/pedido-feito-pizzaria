<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiPendingAction extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'ai_pending_actions';

    protected $fillable = [
        'saas_tenant_id',
        'agent_id',
        'agent_chat_message_id',
        'action_type',
        'title',
        'summary',
        'payload',
        'status',
        'result_summary',
        'approved_by_user_id',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'executed_at' => 'datetime',
        ];
    }
}
