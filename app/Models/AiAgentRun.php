<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiAgentRun extends Model
{
    use HasUuids;

    protected $fillable = [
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
