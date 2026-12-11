<?php

namespace App\Http\Controllers;

use App\Application\Orders\BuildKdsOrdersAction;
use App\Application\Orders\UpdateKdsOrderStatusAction;
use App\Application\Printing\PrintQueueService;
use App\Models\Order;
use App\Services\IfoodIntegrationService;
use App\Services\OrderNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class KdsController extends Controller
{
    public function __construct(
        private readonly BuildKdsOrdersAction $buildKdsOrdersAction,
        private readonly UpdateKdsOrderStatusAction $updateKdsOrderStatusAction,
        private readonly PrintQueueService $printQueueService,
    ) {}

    public function index(Request $request)
    {
        return app(OrderController::class)->index($request, 'kds');
    }

    public function updateStatus(Order $order, $status)
    {
        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            return redirect()->back()->with('error', 'Este pedido aguarda confirmação do pagamento online e só entra na cozinha após ser pago.');
        }

        $this->updateKdsOrderStatusAction->execute($order, (string) $status);

        try {
            app(OrderNotificationService::class)->notifyStatusChange($order->fresh(), (string) $status);
        } catch (\Throwable) {
            // Best-effort notification
        }

        try {
            app(IfoodIntegrationService::class)->syncOrderStatus($order->fresh(), (string) $status);
        } catch (\Throwable) {
            // Best-effort iFood status callback
        }

        return redirect()->back();
    }

    public function reprint(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            $blockedMsg = 'Este pedido aguarda confirmação do pagamento online e só pode ser impresso após ser pago.';
            if ($request->header('X-Inertia')) {
                return redirect()->back()->with('error', $blockedMsg);
            }

            return response()->json([
                'success' => false,
                'message' => $blockedMsg,
            ], 422);
        }

        $job = $this->printQueueService->enqueueKitchenTicket($order, force: true);
        $agentStatus = $this->printQueueService->getAgentStatus();
        $agentOnline = (bool) ($agentStatus['is_online'] ?? false);

        if ($request->header('X-Inertia')) {
            return redirect()->back()->with('success', $agentOnline
                ? "Comanda #{$order->short_code} enviada para o Agente Térmico!"
                : 'Agente offline — imprima pelo navegador.');
        }

        return response()->json([
            'success' => true,
            'job_id' => $job?->id,
            'agent_online' => $agentOnline,
        ]);
    }

    public function agentStatus(): JsonResponse
    {
        return response()->json($this->printQueueService->getAgentStatus());
    }
}
