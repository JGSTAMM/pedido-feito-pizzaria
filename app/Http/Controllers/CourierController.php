<?php

namespace App\Http\Controllers;

use App\Models\Courier;
use App\Models\Order;
use App\Services\WhatsAppDispatchService;
use Illuminate\Http\JsonResponse;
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
                'neighborhood_name' => $order->neighborhood?->name ?? $order->custom_neighborhood,
                'delivery_fee' => (float) $order->delivery_fee,
                'total_amount' => (float) $order->total_amount,
                'is_paid' => $order->paid_at !== null || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED,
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

    /**
     * Manually calls a saved courier via the connected WhatsApp bridge (with optional delivery order details).
     */
    public function callCourier(
        Request $request,
        Courier $courier,
        WhatsAppDispatchService $dispatchService,
    ): JsonResponse {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'order_id' => ['nullable', 'uuid'],
        ]);

        $finalMessage = trim((string) $validated['message']);

        if (! empty($validated['order_id'])) {
            $order = Order::with('neighborhood')->find($validated['order_id']);
            if ($order) {
                $address = trim((string) ($order->delivery_address ?: 'Retirar no balcão'));
                if (! empty($order->delivery_complement)) {
                    $address .= ' - '.trim((string) $order->delivery_complement);
                }
                $neighborhoodName = trim((string) ($order->neighborhood?->name ?? $order->custom_neighborhood ?? ''));
                $mapsQuery = $neighborhoodName !== '' ? "{$address}, {$neighborhoodName}" : $address;
                $mapsUrl = 'https://www.google.com/maps/search/?api=1&query='.urlencode($mapsQuery);

                $isPaid = $order->paid_at !== null || $order->online_payment_status === Order::ONLINE_PAYMENT_APPROVED;
                $totalFormatted = number_format((float) $order->total_amount, 2, ',', '.');
                $notesLower = mb_strtolower((string) ($order->notes ?? ''));

                if ($isPaid) {
                    $paymentStatus = '✅ PAGO ONLINE';
                } elseif (str_contains($notesLower, 'maquininha') || str_contains($notesLower, 'cartão na entrega') || str_contains($notesLower, 'cartao na entrega')) {
                    $paymentStatus = "💳 LEVAR MAQUININHA — R$ {$totalFormatted}";
                } else {
                    $paymentStatus = "💵 COBRAR NA ENTREGA: R$ {$totalFormatted}";
                    if ((float) ($order->change_amount ?? 0) > 0) {
                        $paymentStatus .= ' (Troco: R$ '.number_format((float) $order->change_amount, 2, ',', '.').')';
                    }
                }

                $orderLines = [
                    "📦 *Pedido #{$order->short_code}*",
                    '👤 Cliente: '.($order->customer_name ?: 'Cliente'),
                    "📍 Endereço: {$address}",
                ];
                if ($neighborhoodName !== '') {
                    $orderLines[] = "🏘️ Bairro: {$neighborhoodName}";
                }
                $orderLines[] = "💳 Pagamento: {$paymentStatus}";
                $orderLines[] = "🗺️ Rota GPS: {$mapsUrl}";

                $finalMessage .= "\n\n".implode("\n", $orderLines);
            }
        }

        $delivery = $dispatchService->sendMessage(
            $courier->phone,
            $finalMessage,
            null,
            'courier-call-'.$courier->id.'-'.now()->timestamp
        );

        $digits = preg_replace('/\D+/', '', (string) $courier->phone) ?? '';
        if ($digits !== '' && ! str_starts_with($digits, '55')) {
            $digits = '55'.$digits;
        }
        $fallbackUrl = $digits !== ''
            ? 'https://wa.me/'.$digits.'?text='.rawurlencode($finalMessage)
            : null;

        $wasSent = ($delivery['status'] ?? null) === 'delivered'
            || in_array($delivery['delivered_via'] ?? '', ['whatsapp_bridge', 'coexy_meta_proxy', 'api_gateway'], true);

        return response()->json([
            'success' => true,
            'sent' => $wasSent,
            'delivery' => $delivery,
            'message_text' => $finalMessage,
            'whatsapp_fallback_url' => $fallbackUrl,
            'courier' => [
                'id' => $courier->id,
                'name' => $courier->name,
                'phone' => $courier->phone,
            ],
        ]);
    }
}
