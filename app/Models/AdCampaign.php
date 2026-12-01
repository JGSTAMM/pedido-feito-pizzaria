<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdCampaign extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'name',
        'platform',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'daily_budget',
        'weekly_management_fee',
        'clicks_count',
        'orders_count',
        'revenue_generated',
        'status',
        'target_audience',
        'meta_campaign_id',
        'meta_adset_id',
        'meta_creative_id',
        'meta_ad_id',
        'effective_status',
        'impressions_count',
        'reach_count',
        'spend_amount',
        'cpc',
        'ctr',
        'radius_km',
        'creative_image_url',
        'ad_headline',
        'ad_body',
        'last_synced_at',
        'last_sync_error',
    ];

    protected $casts = [
        'daily_budget' => 'float',
        'weekly_management_fee' => 'float',
        'clicks_count' => 'integer',
        'orders_count' => 'integer',
        'revenue_generated' => 'float',
        'impressions_count' => 'integer',
        'reach_count' => 'integer',
        'spend_amount' => 'float',
        'cpc' => 'float',
        'ctr' => 'float',
        'radius_km' => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class, 'utm_campaign', 'utm_campaign');
    }
}
