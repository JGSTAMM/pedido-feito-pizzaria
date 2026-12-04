<?php

namespace App\Services;

use App\Models\StoreSetting;
use App\Models\TrialLead;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LeadProspectorService
{
    public const TEXT_SEARCH_URL = 'https://places.googleapis.com/v1/places:searchText';

    public const FIELD_MASK = 'places.id,places.displayName,places.formattedAddress,places.nationalPhoneNumber,places.internationalPhoneNumber,places.rating,places.userRatingCount,places.websiteUri,places.googleMapsUri,places.primaryTypeDisplayName,nextPageToken';

    /**
     * Searches real local restaurants/pizzerias/food businesses via Google Places API (New).
     * Never returns fake placeholder businesses when unconfigured.
     *
     * @return array<string, mixed>
     */
    public function searchRestaurants(
        string $segment,
        string $city,
        ?string $pageToken = null,
        ?StoreSetting $settings = null,
    ): array {
        $settings ??= StoreSetting::current();
        $apiKey = trim((string) ($settings->google_maps_api_key ?: config('services.google_maps.api_key', '')));

        if ($apiKey === '') {
            return [
                'success' => false,
                'requires_credentials' => true,
                'error' => 'Configure a Google Maps / Places API Key do Pedido Feito HQ em Configurações → Integrações para buscar restaurantes reais.',
                'results' => [],
                'next_page_token' => null,
            ];
        }

        $cleanSegment = trim($segment) !== '' ? trim($segment) : 'Restaurantes e Pizzarias';
        $cleanCity = trim($city) !== '' ? trim($city) : 'Torres, RS';
        $textQuery = "{$cleanSegment} em {$cleanCity}";

        $body = [
            'textQuery' => $textQuery,
            'languageCode' => 'pt-BR',
            'regionCode' => 'BR',
            'pageSize' => 20,
        ];
        if (! empty($pageToken)) {
            $body['pageToken'] = $pageToken;
        }

        try {
            $response = Http::acceptJson()
                ->timeout(15)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => self::FIELD_MASK,
                ])
                ->post(self::TEXT_SEARCH_URL, $body);

            if (! $response->successful()) {
                $err = $response->json('error.message') ?? "HTTP {$response->status()}";

                return [
                    'success' => false,
                    'requires_credentials' => $response->status() === 401 || $response->status() === 403,
                    'error' => "Falha na Google Places API: {$err}",
                    'results' => [],
                    'next_page_token' => null,
                ];
            }

            $places = (array) $response->json('places', []);
            $existingPlaceIds = TrialLead::whereNotNull('google_place_id')
                ->pluck('google_place_id')
                ->flip()
                ->all();
            $existingPhones = TrialLead::where('phone', '!=', '')
                ->pluck('phone')
                ->flip()
                ->all();

            $results = collect($places)->map(function (array $place) use ($cleanSegment, $cleanCity, $existingPlaceIds, $existingPhones) {
                $placeId = (string) ($place['id'] ?? '');
                $name = (string) ($place['displayName']['text'] ?? 'Estabelecimento');
                $rawPhone = (string) ($place['internationalPhoneNumber'] ?? $place['nationalPhoneNumber'] ?? '');
                $phoneDigits = $this->normalizePhoneDigits($rawPhone);
                $website = ! empty($place['websiteUri']) ? (string) $place['websiteUri'] : null;

                $alreadyInCrm = ($placeId !== '' && isset($existingPlaceIds[$placeId]))
                    || ($phoneDigits !== '' && isset($existingPhones[$phoneDigits]));

                return [
                    'google_place_id' => $placeId,
                    'restaurant_name' => $name,
                    'segment' => (string) ($place['primaryTypeDisplayName']['text'] ?? $cleanSegment),
                    'city' => $cleanCity,
                    'address' => (string) ($place['formattedAddress'] ?? ''),
                    'phone' => $phoneDigits,
                    'phone_formatted' => (string) ($place['nationalPhoneNumber'] ?? $rawPhone),
                    'website' => $website,
                    'google_maps_url' => (string) ($place['googleMapsUri'] ?? ''),
                    'google_rating' => isset($place['rating']) ? round((float) $place['rating'], 2) : null,
                    'google_reviews_count' => isset($place['userRatingCount']) ? (int) $place['userRatingCount'] : null,
                    'is_hot_lead' => $website === null,
                    'already_in_crm' => $alreadyInCrm,
                ];
            })->values()->all();

            return [
                'success' => true,
                'query' => $textQuery,
                'results' => $results,
                'next_page_token' => $response->json('nextPageToken'),
            ];
        } catch (\Throwable $e) {
            Log::warning('LeadProspectorService error: '.$e->getMessage());

            return [
                'success' => false,
                'error' => 'Erro de comunicação com Google Places API: '.$e->getMessage(),
                'results' => [],
                'next_page_token' => null,
            ];
        }
    }

    /**
     * Imports selected Google Places results into trial_leads with automatic deduplication.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{imported: int, skipped: int, leads: array<int, TrialLead>}
     */
    public function importProspects(array $items): array
    {
        $imported = 0;
        $skipped = 0;
        $leads = [];

        foreach ($items as $item) {
            $placeId = trim((string) ($item['google_place_id'] ?? ''));
            $phone = $this->normalizePhoneDigits((string) ($item['phone'] ?? ''));
            $name = trim((string) ($item['restaurant_name'] ?? ''));
            if ($name === '') {
                $skipped++;
                continue;
            }

            $existing = null;
            if ($placeId !== '') {
                $existing = TrialLead::where('google_place_id', $placeId)->first();
            }
            if (! $existing && $phone !== '') {
                $existing = TrialLead::where('phone', $phone)->first();
            }

            if ($existing) {
                $skipped++;
                continue;
            }

            [$city, $state] = $this->splitCityState((string) ($item['city'] ?? ''));

            $lead = TrialLead::create([
                'name' => 'Gestor '.$name,
                'restaurant_name' => $name,
                'segment' => $item['segment'] ?? null,
                'city' => $city,
                'state' => $state,
                'address' => $item['address'] ?? null,
                'website' => $item['website'] ?? null,
                'google_place_id' => $placeId !== '' ? $placeId : null,
                'google_maps_url' => $item['google_maps_url'] ?? null,
                'google_rating' => $item['google_rating'] ?? null,
                'google_reviews_count' => $item['google_reviews_count'] ?? null,
                'phone' => $phone,
                'email' => '',
                'source' => 'google_places',
                'status' => 'prospected',
                'notes' => empty($item['website'])
                    ? 'Lead Quente (sem site próprio detectado no Google Maps).'
                    : 'Prospectado via Google Places.',
            ]);

            $leads[] = $lead;
            $imported++;
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'leads' => $leads,
        ];
    }

    private function normalizePhoneDigits(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) >= 10 && strlen($digits) <= 11 && ! str_starts_with($digits, '55')) {
            return '55'.$digits;
        }

        return $digits;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function splitCityState(string $rawCity): array
    {
        $clean = trim($rawCity);
        if ($clean === '') {
            return [null, null];
        }

        if (preg_match('/^(.+?)\s*[,\-\/]\s*([A-Z]{2})$/i', $clean, $m)) {
            return [trim($m[1]), strtoupper($m[2])];
        }

        return [$clean, null];
    }
}
