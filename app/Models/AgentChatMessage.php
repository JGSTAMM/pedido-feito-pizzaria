<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgentChatMessage extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'agent_id',
        'sender',
        'content',
        'action_taken',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];
}
