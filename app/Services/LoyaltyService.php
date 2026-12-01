<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\DB;

class LoyaltyService
{
    /**
     * Clean and normalize a Brazilian phone number to digits only.
     */
    public function cleanPhone(?string $phone): string
    {
        if (! $phone) {
            return '';
        }

        return preg_replace('/\D+/', '', $phone);
    }

    /**
     * Look up a customer by phone and return their loyalty profile.
     */
    public function lookup(string $phone): ?array
    {
        $cleaned = $this->cleanPhone($phone);
        if (empty($cleaned)) {
            return null;
        }

        $customer = Customer::where('phone', $cleaned)
            ->orWhere('phone', 'like', '%'.substr($cleaned, -8))
            ->first();

        if (! $customer) {
            return null;
        }

        $settings = StoreSetting::first();
        $pointsGoal = (int) ($settings->points_reward_goal ?? 100);
        if ($pointsGoal <= 0) {
            $pointsGoal = 100;
        }

        $cashbackReais = round(($customer->cashback_balance ?? 0) / 100, 2);
        $points = (int) ($customer->points_balance ?? 0);
        $pointsProgress = min(100, round(($points / $pointsGoal) * 100));

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'cashback_balance' => (int) ($customer->cashback_balance ?? 0),
            'cashback_balance_reais' => $cashbackReais,
            'points_balance' => $points,
            'points_goal' => $pointsGoal,
            'points_progress' => $pointsProgress,
            'points_reward_name' => $settings->points_reward_name ?? 'R$ 25 de Desconto no Próximo Pedido',
            'orders_count' => (int) ($customer->orders_count ?? 0),
            'last_order_at' => $customer->last_order_at?->format('d/m/Y H:i'),
        ];
    }

    /**
     * Calculate potential cashback in cents for a given subtotal.
     */
    public function calculatePotentialCashback(float $subtotal): int
    {
        $settings = StoreSetting::first();
        if (! ($settings?->cashback_enabled ?? true)) {
            return 0;
        }

        $pct = (float) ($settings?->cashback_percentage ?? 5.0);

        return (int) round(($subtotal * ($pct / 100)) * 100);
    }

    /**
     * Credit cashback and loyalty points for an order that has been completed/paid.
     */
    public function creditForOrder(Order $order): array
    {
        return DB::transaction(function () use ($order) {
            $settings = StoreSetting::first();
            $customer = null;

            if ($order->customer_id) {
                $customer = Customer::find($order->customer_id);
            } elseif ($order->customer_phone) {
                $cleaned = $this->cleanPhone($order->customer_phone);
                $customer = Customer::where('phone', $cleaned)->first();
                if (! $customer && ! empty($order->customer_name)) {
                    $customer = Customer::create([
                        'name' => $order->customer_name,
                        'phone' => $cleaned,
                    ]);
                }
            }

            $subtotal = max(0, (float) $order->total_amount - (float) ($order->delivery_fee ?? 0));
            $cashbackEarned = 0;
            $pointsEarned = 0;

            if ($settings?->cashback_enabled ?? true) {
                $pct = (float) ($settings?->cashback_percentage ?? 5.0);
                $cashbackEarned = (int) round(($subtotal * ($pct / 100)) * 100);
            }

            if ($settings?->points_enabled ?? false) {
                $pointsPerReal = (int) ($settings?->points_per_real ?? 1);
                $pointsEarned = (int) (floor($subtotal) * $pointsPerReal);
            }

            if ($customer) {
                $customer->increment('cashback_balance', $cashbackEarned);
                $customer->increment('points_balance', $pointsEarned);
                $customer->increment('total_spent', (int) round((float) $order->total_amount * 100));
                $customer->increment('orders_count', 1);
                $customer->update(['last_order_at' => now()]);

                if (! $order->customer_id) {
                    $order->customer_id = $customer->id;
                }
            }

            $order->cashback_earned = $cashbackEarned;
            $order->points_earned = $pointsEarned;
            $order->save();

            return [
                'cashback_earned_cents' => $cashbackEarned,
                'cashback_earned_reais' => round($cashbackEarned / 100, 2),
                'points_earned' => $pointsEarned,
                'customer_id' => $customer?->id,
            ];
        });
    }

    /**
     * Debit cashback from a customer's balance.
     */
    public function debitCashback(Customer $customer, int $cents): bool
    {
        if ($cents <= 0) {
            return true;
        }

        if (($customer->cashback_balance ?? 0) < $cents) {
            return false;
        }

        $customer->decrement('cashback_balance', $cents);

        return true;
    }

    /**
     * Debit loyalty points from a customer.
     */
    public function debitPoints(Customer $customer, int $points): bool
    {
        if ($points <= 0) {
            return true;
        }

        if (($customer->points_balance ?? 0) < $points) {
            return false;
        }

        $customer->decrement('points_balance', $points);

        return true;
    }
}
