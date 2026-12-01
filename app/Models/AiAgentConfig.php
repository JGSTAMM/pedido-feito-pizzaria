<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAgentConfig extends Model
{
    protected $primaryKey = 'agent_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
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
