<?php

namespace App\Services;

use App\Models\Neighborhood;
use App\Models\StoreSetting;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleMapsService
{
    public function resolveApiKey(?StoreSetting $settings = null): string
    {
        $settings ??= StoreSetting::current();

        return trim((string) ($settings->google_maps_api_key ?: config('services.google_maps.api_key', '')));
    }

    public function isConfigured(?StoreSetting $settings = null): bool
    {
        return $this->resolveApiKey($settings) !== '';
    }

    public function resolveOrigin(?StoreSetting $settings = null): string
    {
        $settings ??= StoreSetting::current();

        if (! empty($settings->store_latitude) && ! empty($settings->store_longitude)) {
            return "{$settings->store_latitude},{$settings->store_longitude}";
        }

        return trim((string) ($settings->full_address ?: 'Torres, RS, Brasil'));
    }

    /**
     * Verifies Google Maps Platform API Key live against Geocoding API.
     *
     * @return array<string, mixed>
     */
    public function verifyConnection(?StoreSetting $settings = null): array
    {
        $settings ??= StoreSetting::current();
        $apiKey = $this->resolveApiKey($settings);

        if ($apiKey === '') {
            return [
                'connected' => false,
                'message' => 'Informe a Google Maps API Key para ativar o cálculo real de distância (Distance Matrix) e Geocoding.',
            ];
        }

        try {
            $res = Http::acceptJson()
                ->timeout(10)
                ->get('https://maps.googleapis.com/maps/api/geocode/json', [
                    'address' => $this->resolveOrigin($settings),
                    'language' => 'pt-BR',
                    'key' => $apiKey,
                ]);

            $status = (string) $res->json('status', 'ERROR');
            if ($res->successful() && in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
                $formatted = (string) ($res->json('results.0.formatted_address') ?? $this->resolveOrigin($settings));
                $loc = $res->json('results.0.geometry.location');

                if (is_array($loc) && isset($loc['lat'], $loc['lng']) && empty($settings->store_latitude)) {
                    $settings->update([
                        'store_latitude' => (float) $loc['lat'],
                        'store_longitude' => (float) $loc['lng'],
                    ]);
                }

                return [
                    'connected' => true,
                    'status' => $status,
                    'formatted_address' => $formatted,
                    'location' => $loc,
                    'message' => "Google Maps Platform conectada ao vivo! Origem validada: {$formatted}",
                ];
            }

            $errMsg = (string) ($res->json('error_message') ?? "Status {$status}");

            return [
                'connected' => false,
                'status' => $status,
                'message' => "Falha na validação Google Maps API: {$errMsg}",
            ];
        } catch (\Throwable $e) {
            return [
                'connected' => false,
                'message' => 'Erro ao conectar com Google Maps API: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Calculates real driving distance (km), driving time (minutes), and dynamic delivery fee
     * via Google Maps Distance Matrix API when configured, or falls back to Neighborhood table.
     *
     * @return array{provider: string, distance_km: ?float, distance_text: ?string, duration_minutes: int, duration_text: ?string, delivery_fee: float, origin_address?: string, destination_address?: string}
     */
    public function calculateDeliveryQuote(
        string $destinationAddress,
        ?string $neighborhoodName = null,
        ?StoreSetting $settings = null
    ): array {
        $settings ??= StoreSetting::current();
        $baseFee = (float) ($settings->delivery_base_fee ?? 5.00);
        $feePerKm = (float) ($settings->delivery_fee_per_km ?? 2.00);
        $apiKey = $this->resolveApiKey($settings);

        if ($apiKey !== '' && trim($destinationAddress) !== '') {
            $origin = $this->resolveOrigin($settings);
            $normalizedDest = mb_strtolower(trim(preg_replace('/\s+/', ' ', $destinationAddress) ?? ''));
            $tenantScope = app(TenantContext::class)->id() ?: 'global';
            $cacheKey = 'gmaps_quote_v1:'.sha1("{$tenantScope}|{$origin}|{$normalizedDest}");

            try {
                $cachedRoute = Cache::get($cacheKey);

                if (! is_array($cachedRoute)) {
                    $res = Http::acceptJson()
                        ->timeout(10)
                        ->get('https://maps.googleapis.com/maps/api/distancematrix/json', [
                            'origins' => $origin,
                            'destinations' => trim($destinationAddress),
                            'mode' => 'driving',
                            'language' => 'pt-BR',
                            'key' => $apiKey,
                        ]);

                    $elementStatus = (string) $res->json('rows.0.elements.0.status', '');
                    if ($res->successful() && $elementStatus === 'OK') {
                        $distanceMeters = (int) $res->json('rows.0.elements.0.distance.value', 0);
                        $durationSeconds = (int) $res->json('rows.0.elements.0.duration.value', 0);
                        $distanceKm = round($distanceMeters / 1000, 2);
                        $durationMinutes = max(5, (int) ceil($durationSeconds / 60));

                        $cachedRoute = [
                            'distance_km' => $distanceKm,
                            'distance_text' => (string) ($res->json('rows.0.elements.0.distance.text') ?? "{$distanceKm} km"),
                            'duration_minutes' => $durationMinutes,
                            'duration_text' => (string) ($res->json('rows.0.elements.0.duration.text') ?? "{$durationMinutes} min"),
                            'origin_address' => (string) ($res->json('origin_addresses.0') ?? ''),
                            'destination_address' => (string) ($res->json('destination_addresses.0') ?? $destinationAddress),
                            'cached' => false,
                        ];

                        Cache::put($cacheKey, array_merge($cachedRoute, ['cached' => true]), now()->addDays(30));
                    }
                }

                if (is_array($cachedRoute) && isset($cachedRoute['distance_km'])) {
                    $distanceKm = (float) $cachedRoute['distance_km'];
                    $calculatedFee = round(max($baseFee, $baseFee + ($distanceKm * $feePerKm)), 2);

                    return array_merge($cachedRoute, [
                        'provider' => 'google_maps_distance_matrix',
                        'delivery_fee' => $calculatedFee,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('GoogleMapsService Distance Matrix failed: '.$e->getMessage());
            }
        }

        $neighborhood = null;
        if ($neighborhoodName !== null && trim($neighborhoodName) !== '') {
            $neighborhood = Neighborhood::where('name', 'like', '%'.trim($neighborhoodName).'%')->first();
        }
        $neighborhood ??= Neighborhood::first();

        $fallbackFee = $neighborhood ? (float) $neighborhood->delivery_fee : $baseFee;
        $estMinutes = (int) ($settings->estimated_delivery_minutes ?: 35);

        return [
            'provider' => 'neighborhood_table',
            'distance_km' => null,
            'distance_text' => null,
            'duration_minutes' => $estMinutes,
            'duration_text' => "{$estMinutes} min",
            'delivery_fee' => round($fallbackFee, 2),
            'destination_address' => $destinationAddress,
        ];
    }
}
