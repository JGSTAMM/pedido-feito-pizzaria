<?php

namespace App\Http\Controllers;

use App\Models\Courier;
use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourierController extends Controller
{
    public function index(): Response
    {
        $today = today();
        $monthStart = now()->subDays(30);

        $couriers = Courier::orderBy('name')->get()->map(function (Courier $courier) use ($today, $monthStart) {
            $todayOrders = Order::where('courier_id', $courier->id)
                ->whereDate('created_at', $today)
                ->get();

            $monthOrders = Order::where('courier_id', $courier->id)
                ->where('created_at', '>=', $monthStart)
                ->get();

            $feesToday = $todayOrders->sum(fn (Order $o) => (float) $o->delivery_fee * ($courier->fee_share_percentage / 100));
            $feesMonth = $monthOrders->sum(fn (Order $o) => (float) $o->delivery_fee * ($courier->fee_share_percentage / 100));

            return [
                'id' => $courier->id,
                'name' => $courier->name,
                'phone' => $courier->phone,
                'vehicle_type' => $courier->vehicle_type,
                'vehicle_plate' => $courier->vehicle_plate,
                'daily_rate' => (float) $courier->daily_rate,
                'fee_share_percentage' => (int) $courier->fee_share_percentage,
                'is_active' => (bool) $courier->is_active,
                'deliveries_today' => $todayOrders->count(),
                'deliveries_month' => $monthOrders->count(),
                'fees_today' => round($feesToday, 2),
                'total_payout_today' => round((float) $courier->daily_rate + $feesToday, 2),
                'fees_month' => round($feesMonth, 2),
            ];
        });

        $activeDeliveries = Order::with('courier', 'neighborhood')
            ->where('type', 'delivery')
            ->whereIn('status', ['ready', 'dispatched'])
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'short_code' => $order->short_code,
                'customer_name' => $order->customer_name,
                'delivery_address' => $order->delivery_address,
                'delivery_fee' => (float) $order->delivery_fee,
                'total_amount' => (float) $order->total_amount,
                'status' => $order->status,
                'courier_id' => $order->courier_id,
                'courier_name' => $order->courier?->name,
                'whatsapp_route_url' => $order->courier ? $order->courier->buildWhatsAppRouteUrl($order) : null,
            ]);

        return Inertia::render('Couriers/Index', [
            'couriers' => $couriers,
            'activeDeliveries' => $activeDeliveries,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'vehicle_type' => ['nullable', 'string', 'in:moto,bike,carro'],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
            'daily_rate' => ['nullable', 'numeric', 'min:0'],
            'fee_share_percentage' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Courier::create([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'vehicle_type' => $validated['vehicle_type'] ?? 'moto',
            'vehicle_plate' => $validated['vehicle_plate'] ?? null,
            'daily_rate' => (float) ($validated['daily_rate'] ?? 0),
            'fee_share_percentage' => (int) ($validated['fee_share_percentage'] ?? 100),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return redirect()->back()->with('success', 'Entregador cadastrado com sucesso!');
    }

    public function update(Request $request, Courier $courier)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'vehicle_type' => ['nullable', 'string', 'in:moto,bike,carro'],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
            'daily_rate' => ['nullable', 'numeric', 'min:0'],
            'fee_share_percentage' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $courier->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'vehicle_type' => $validated['vehicle_type'] ?? $courier->vehicle_type,
            'vehicle_plate' => $validated['vehicle_plate'] ?? null,
            'daily_rate' => (float) ($validated['daily_rate'] ?? $courier->daily_rate),
            'fee_share_percentage' => (int) ($validated['fee_share_percentage'] ?? $courier->fee_share_percentage),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $courier->is_active,
        ]);

        return redirect()->back()->with('success', 'Entregador atualizado com sucesso!');
    }

    public function destroy(Courier $courier)
    {
        $courier->delete();

        return redirect()->back()->with('success', 'Entregador removido!');
    }
}
