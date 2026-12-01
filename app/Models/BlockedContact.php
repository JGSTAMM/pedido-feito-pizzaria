<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlockedContact extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'phone',
        'name',
        'reason',
        'blocked_by',
    ];
}
