<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Order extends Model
{
    use BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'saas_tenant_id',
        'table_id',
        'user_id',
        'type',
        'status',
        'customer_name',
        'customer_phone',
        'payer_email',
        'delivery_address',
        'delivery_complement',
        'neighborhood_id',
        'custom_neighborhood',
        'delivery_fee',
        'change_amount',
        'cash_register_id',
        'short_code',
        'online_payment_status',
        'payment_gateway_id',
        'payment_method_online',
        'pix_qr_code',
        'pix_qr_code_base64',
        'rejection_reason',
        'paid_at',
        'accepted_at',
        'rejected_at',
        'total_amount',
        'service_fee_amount',
        'discount_amount',
        'discount_approved_by',
        'notes',
        'courier_id',
        'dispatched_at',
        'scheduled_for',
        'coupon_code',
        'cashback_earned',
        'cashback_used',
        'points_earned',
        'points_used',
        'utm_campaign',
        'abandoned_cart_id',
        'source_channel',
        'external_order_id',
        'external_metadata',
    ];

    // Order statuses
    const STATUS_AWAITING_PAYMENT = 'awaiting_payment';

    const STATUS_PAID_ONLINE = 'paid_online';

    const STATUS_ACCEPTED = 'accepted';

    const STATUS_REJECTED = 'rejected';

    const STATUS_CANCELLED = 'cancelled';

    const STATUS_PENDING = 'pending';

    const STATUS_PREPARING = 'preparing';

    const STATUS_READY = 'ready';

    const STATUS_DISPATCHED = 'dispatched';

    const STATUS_DELIVERED = 'delivered';

    const STATUS_PAID = 'paid';

    const STATUS_COMPLETED = 'completed';

    // Online payment statuses
    const ONLINE_PAYMENT_PENDING = 'pending';

    const ONLINE_PAYMENT_APPROVED = 'approved';

    const ONLINE_PAYMENT_REJECTED = 'rejected';

    const ONLINE_PAYMENT_REFUNDED = 'refunded';

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($order) {
            if ($order->type === 'delivery' && ! $order->status) {
                $order->status = self::STATUS_PENDING;
            }

            // Generate unique short code with guard against infinite loop
            if (empty($order->short_code)) {
                $maxAttempts = 10;
                $attempts = 0;
                do {
                    $code = strtoupper(Str::random(5));
                    $attempts++;
                    if ($attempts >= $maxAttempts) {
                        throw new \RuntimeException('Unable to generate a unique short_code after '.$maxAttempts.' attempts.');
                    }
                } while (self::where('short_code', $code)->exists());

                $order->short_code = $code;
            }
        });
    }

    protected $casts = [
        'paid_at' => 'datetime',
        'ready_at' => 'datetime',
        'accepted_at' => 'datetime',
        'rejected_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'scheduled_for' => 'datetime',
        'external_metadata' => 'array',
    ];

    protected function totalAmount(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) round($value * 100),
        );
    }

    protected function deliveryFee(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) round($value * 100),
        );
    }

    protected function changeAmount(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) round($value * 100),
        );
    }

    // ==================== Relationships ====================

    public function table()
    {
        return $this->belongsTo(Table::class);
    }

    // Removed: customer() - no Customer model in this project; use user() instead

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function neighborhood()
    {
        return $this->belongsTo(Neighborhood::class);
    }

    public function courier()
    {
        return $this->belongsTo(Courier::class, 'courier_id');
    }

    // ==================== Scopes ====================

    public function scopeOnlinePending($query)
    {
        return $query->where('status', self::STATUS_PAID_ONLINE);
    }

    public function scopeAwaitingPayment($query)
    {
        return $query->where('status', self::STATUS_AWAITING_PAYMENT);
    }

    public function scopeActiveKitchen($query)
    {
        return $query->whereIn('status', [
            self::STATUS_PENDING,
            self::STATUS_PREPARING,
            self::STATUS_READY,
            self::STATUS_ACCEPTED,
        ]);
    }

    // ==================== Helpers ====================

    public function adCampaign()
    {
        return $this->belongsTo(AdCampaign::class, 'utm_campaign', 'utm_campaign');
    }

    public function isOnlineOrder(): bool
    {
        return ! empty($this->payment_gateway_id);
    }

    public function isPaidOnline(): bool
    {
        return $this->online_payment_status === self::ONLINE_PAYMENT_APPROVED;
    }

    public function canBeAccepted(): bool
    {
        return $this->status === self::STATUS_PAID_ONLINE;
    }

    public function canBeRejected(): bool
    {
        return in_array($this->status, [
            self::STATUS_PAID_ONLINE,
            self::STATUS_AWAITING_PAYMENT,
        ]);
    }

    /**
     * Exclude orders composed exclusively of beverages when counting meals/orders.
     * Orders without any items (e.g., minimal test fixtures) are preserved.
     */
    public function scopeExcludingDrinkOnly($query)
    {
        $beverageCategories = [
            'bebida', 'bebidas', 'drink', 'drinks', 'suco', 'sucos',
            'refrigerante', 'refrigerantes', 'cerveja', 'cervejas',
            'agua', 'água', 'vinho', 'vinhos', 'chopp', 'cervejas e chopp',
        ];
        $beverageKeywords = [
            '%cerveja%', '%coca%', '%guarana%', '%guaraná%', '%suco%',
            '%agua%', '%água%', '%fanta%', '%sprite%', '%heineken%',
            '%chopp%', '%vinho%', '%red bull%', '%monster%', '%refri%',
        ];

        return $query->where(function ($q) use ($beverageCategories, $beverageKeywords) {
            $q->doesntHave('items')
                ->orWhereHas('items', function ($itemQ) use ($beverageCategories, $beverageKeywords) {
                    $itemQ->whereIn('type', ['pizza', 'pizza_custom', 'pizza_flavor'])
                        ->orWhereNotNull('pizza_size_id')
                        ->orWhereHas('product', function ($prodQ) use ($beverageCategories, $beverageKeywords) {
                            $placeholders = implode(',', array_fill(0, count($beverageCategories), '?'));
                            $prodQ->whereRaw("LOWER(TRIM(COALESCE(category, ''))) NOT IN ({$placeholders})", $beverageCategories)
                                ->whereRaw("LOWER(COALESCE(category, '')) NOT LIKE ?", ['%bebid%'])
                                ->whereRaw("LOWER(COALESCE(category, '')) NOT LIKE ?", ['%drink%']);

                            foreach ($beverageKeywords as $kw) {
                                $prodQ->whereRaw("LOWER(COALESCE(name, '')) NOT LIKE ?", [$kw]);
                            }
                        });
                });
        });
    }
}
