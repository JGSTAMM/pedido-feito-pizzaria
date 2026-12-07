<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SaasTenant extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'restaurant_name',
        'slug',
        'is_internal_hq',
        'cnpj_cpf',
        'segment',
        'city',
        'state',
        'menu_url',
        'owner_name',
        'owner_email',
        'owner_phone',
        'owner_user_id',
        'partner_restaurant_id',
        'saas_plan_id',
        'monthly_fee',
        'billing_day',
        'grace_period_days',
        'ai_monthly_message_limit',
        'subscription_status',
        'trial_ends_at',
        'started_at',
        'next_due_date',
        'suspended_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_internal_hq' => 'boolean',
            'monthly_fee' => 'float',
            'billing_day' => 'integer',
            'grace_period_days' => 'integer',
            'ai_monthly_message_limit' => 'integer',
            'trial_ends_at' => 'datetime',
            'started_at' => 'date',
            'next_due_date' => 'date',
            'suspended_at' => 'datetime',
        ];
    }

    public function scopeClientTenants($query)
    {
        return $query->where('is_internal_hq', false);
    }

    public function scopeInternalHq($query)
    {
        return $query->where('is_internal_hq', true);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function partnerRestaurant(): BelongsTo
    {
        return $this->belongsTo(PartnerRestaurant::class, 'partner_restaurant_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'saas_tenant_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SaasInvoice::class, 'saas_tenant_id');
    }

    public function isOverdue(?Carbon $today = null): bool
    {
        $now = ($today ?? now())->copy()->startOfDay();

        if ($this->subscription_status === 'past_due') {
            return true;
        }

        if ($this->subscription_status === 'active' && $this->next_due_date) {
            return $this->next_due_date->copy()->startOfDay()->lt($now);
        }

        return false;
    }

    public function daysOverdue(?Carbon $today = null): int
    {
        $now = ($today ?? now())->copy()->startOfDay();

        if (! $this->next_due_date) {
            return 0;
        }

        $due = $this->next_due_date->copy()->startOfDay();

        return $due->lt($now) ? (int) $due->diffInDays($now) : 0;
    }

    public function isInGracePeriod(?Carbon $today = null): bool
    {
        if (in_array($this->subscription_status, ['suspended', 'cancelled'], true)) {
            return false;
        }

        $daysOver = $this->daysOverdue($today);
        $grace = max(0, (int) ($this->grace_period_days ?? 5));

        return $daysOver > 0 && $daysOver <= $grace;
    }

    public function isBlockedByBilling(?Carbon $today = null): bool
    {
        $now = ($today ?? now())->copy()->startOfDay();

        if (in_array($this->subscription_status, ['suspended', 'cancelled'], true)) {
            return true;
        }

        if ($this->subscription_status === 'trial') {
            return $this->trial_ends_at !== null && $this->trial_ends_at->copy()->endOfDay()->lt($now);
        }

        if (in_array($this->subscription_status, ['active', 'past_due'], true) && $this->next_due_date) {
            $grace = max(0, (int) ($this->grace_period_days ?? 5));
            $cutoff = $this->next_due_date->copy()->startOfDay()->addDays($grace);

            return $now->gt($cutoff);
        }

        return false;
    }

    public static function makeUniqueSlug(string $name, ?string $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'cliente';
        $slug = $base;
        $counter = 2;

        while (
            static::where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function computeNextCycleDueDate(?Carbon $baseDate = null): Carbon
    {
        $billingDay = max(1, min(28, (int) ($this->billing_day ?: 10)));
        $ref = ($baseDate ?? $this->next_due_date ?? now())->copy()->startOfDay();
        $nextMonth = $ref->copy()->addMonthNoOverflow();

        return $nextMonth->day(min($billingDay, $nextMonth->daysInMonth));
    }

    public function effectiveAiMonthlyLimit(): int
    {
        $tenantLimit = $this->ai_monthly_message_limit;
        if ($tenantLimit !== null && (int) $tenantLimit > 0) {
            return (int) $tenantLimit;
        }

        return max(100, (int) config('services.ai.default_monthly_quota', 1000));
    }
}
