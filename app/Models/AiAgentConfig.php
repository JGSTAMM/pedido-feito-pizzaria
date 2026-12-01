<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiAgentConfig extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'agent_id',
        'name',
        'role',
        'category',
        'is_autonomous',
        'status_label',
        'parameters',
        'runs_count',
        'last_result_summary',
        'last_run_at',
    ];

    protected $casts = [
        'is_autonomous' => 'boolean',
        'parameters' => 'array',
        'runs_count' => 'integer',
        'last_run_at' => 'datetime',
    ];
}
