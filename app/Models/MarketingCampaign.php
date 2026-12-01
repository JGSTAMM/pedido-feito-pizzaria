<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketingCampaign extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'title',
        'type',
        'audience_filter',
        'channel',
        'message_template',
        'coupon_id',
        'discount_label',
        'status',
        'schedule_type',
        'send_hour',
        'days_of_week',
        'total_sent',
        'total_opened',
        'total_converted',
        'revenue_generated',
        'last_dispatched_at',
    ];

    protected $casts = [
        'days_of_week' => 'array',
        'last_dispatched_at' => 'datetime',
        'total_sent' => 'integer',
        'total_opened' => 'integer',
        'total_converted' => 'integer',
        'revenue_generated' => 'float',
    ];

    public function dispatches()
    {
        return $this->hasMany(CampaignDispatch::class);
    }

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }
}
