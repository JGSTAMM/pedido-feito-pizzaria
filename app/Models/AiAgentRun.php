<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiAgentRun extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'agent_id',
        'agent_name',
        'trigger_type',
        'action_title',
        'result_summary',
        'payload',
        'status',
    ];

    protected $casts = [
        'payload' => 'array',
    ];
}
