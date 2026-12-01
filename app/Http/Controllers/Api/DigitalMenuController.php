<?php

namespace App\Http\Controllers\Api;

use App\Application\DigitalMenu\GetDigitalCatalogAction;
use App\Http\Controllers\Controller;
use App\Services\GoogleMapsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DigitalMenuController extends Controller
{
    public function __construct(private readonly GetDigitalCatalogAction $getDigitalCatalogAction) {}

    /**
     * Retorna todos os dados para o cardápio digital.
     * Endpoint PÚBLICO (sem autenticação).
     *
     * GET /api/digital-menu
     */
    public function index()
    {
        return response()->json($this->getDigitalCatalogAction->execute());
    }

    /**
     * Calcula distância real (km), tempo de rota no trânsito e taxa de entrega
     * via Google Maps Distance Matrix API (com fallback para tabela de bairros).
     *
     * POST /api/digital-menu/delivery-quote
     */
    public function deliveryQuote(Request $request, GoogleMapsService $googleMapsService): JsonResponse
    {
        $validated = $request->validate([
            'address' => ['required', 'string', 'max:500'],
            'neighborhood' => ['nullable', 'string', 'max:150'],
        ]);

        $quote = $googleMapsService->calculateDeliveryQuote(
            (string) $validated['address'],
            $validated['neighborhood'] ?? null
        );

        return response()->json([
            'success' => true,
            'quote' => $quote,
        ]);
    }
}
