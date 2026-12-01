<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CategoryStatus extends Model
{
    protected $primaryKey = 'category_name';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'category_name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
