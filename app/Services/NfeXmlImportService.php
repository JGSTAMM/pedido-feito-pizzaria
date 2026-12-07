<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\NfeImport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;

class NfeXmlImportService
{
    public function __construct(
        private readonly CmvRecipeService $cmvService,
    ) {}

    /**
     * Parses a Brazilian NF-e XML (protected against XXE) into supplier info, key, and candidate ingredient matches.
     *
     * @return array<string, mixed>
     */
    public function parseXml(string $xmlContent): array
    {
        $trimmed = trim($xmlContent);
        if ($trimmed === '') {
            throw new \InvalidArgumentException('Arquivo XML vazio.');
        }

        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $trimmed)) {
            throw new \InvalidArgumentException('XML contém declarações DOCTYPE/ENTITY não permitidas.');
        }

        $previousErrors = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($trimmed, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if (! $xml instanceof SimpleXMLElement) {
                throw new \InvalidArgumentException('Não foi possível ler a estrutura XML da NF-e.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        // Support both root <nfeProc><NFe><infNFe> and direct <NFe><infNFe> / <infNFe>, with or without namespace
        $infNFe = $this->findFirstNode($xml, 'infNFe');
        if (! $infNFe) {
            throw new \InvalidArgumentException('Estrutura NF-e inválida: nó <infNFe> não encontrado.');
        }

        $protChNFe = $this->nodeText($this->findFirstNode($xml, 'chNFe'));
        $rawIdAttr = trim((string) ($infNFe->attributes()['Id'] ?? ''));
        $accessKey = $protChNFe !== '' ? $protChNFe : preg_replace('/^NFe/i', '', $rawIdAttr);

        $emit = $this->findFirstNode($infNFe, 'emit');
        $supplierName = $emit ? ($this->nodeText($this->findFirstNode($emit, 'xNome')) ?: $this->nodeText($this->findFirstNode($emit, 'xFant'))) : 'Fornecedor NF-e';

        $ide = $this->findFirstNode($infNFe, 'ide');
        $rawDate = $ide ? ($this->nodeText($this->findFirstNode($ide, 'dhEmi')) ?: $this->nodeText($this->findFirstNode($ide, 'dEmi'))) : '';
        $issuedAt = null;
        if ($rawDate !== '') {
            try {
                $issuedAt = Carbon::parse($rawDate)->toIso8601String();
            } catch (\Throwable) {
                $issuedAt = null;
            }
        }

        $icmsTot = $this->findFirstNode($infNFe, 'ICMSTot');
        $totalNf = $icmsTot ? (float) $this->nodeText($this->findFirstNode($icmsTot, 'vNF')) : 0.0;

        $existingIngredients = Ingredient::where('kind', Ingredient::KIND_PURCHASED)->get();
        $detNodes = $this->findAllNodes($infNFe, 'det');
        $items = [];

        foreach ($detNodes as $idx => $det) {
            $prod = $this->findFirstNode($det, 'prod');
            if (! $prod) {
                continue;
            }

            $name = $this->nodeText($this->findFirstNode($prod, 'xProd'));
            if ($name === '') {
                continue;
            }

            $code = $this->nodeText($this->findFirstNode($prod, 'cProd'));
            $rawUnit = strtoupper($this->nodeText($this->findFirstNode($prod, 'uCom')) ?: 'UN');
            $qty = (float) ($this->nodeText($this->findFirstNode($prod, 'qCom')) ?: 1);
            $unitPrice = (float) ($this->nodeText($this->findFirstNode($prod, 'vUnCom')) ?: 0);
            $totalPrice = (float) ($this->nodeText($this->findFirstNode($prod, 'vProd')) ?: ($qty * $unitPrice));
            if ($unitPrice <= 0 && $qty > 0 && $totalPrice > 0) {
                $unitPrice = round($totalPrice / $qty, 4);
            }

            $normalizedUnit = $this->mapNfeUnit($rawUnit);
            $matched = $this->findBestIngredientMatch($name, $existingIngredients);

            $items[] = [
                'line' => (int) ($det->attributes()['nItem'] ?? ($idx + 1)),
                'code' => $code,
                'name' => $name,
                'raw_unit' => $rawUnit,
                'unit' => $normalizedUnit,
                'quantity' => round($qty, 4),
                'unit_price' => round($unitPrice, 4),
                'total_price' => round($totalPrice, 2),
                'action' => $matched ? 'match' : 'create',
                'ingredient_id' => $matched?->id,
                'matched_name' => $matched?->name,
            ];
        }

        if ($items === []) {
            throw new \InvalidArgumentException('Nenhum item <det><prod> foi encontrado no XML.');
        }

        return [
            'access_key' => $accessKey ?: null,
            'supplier_name' => $supplierName ?: 'Fornecedor NF-e',
            'issued_at' => $issuedAt,
            'total_amount' => round($totalNf > 0 ? $totalNf : array_sum(array_column($items, 'total_price')), 2),
            'already_imported' => $accessKey ? NfeImport::where('access_key', $accessKey)->exists() : false,
            'items' => $items,
        ];
    }

    /**
     * Applies user-confirmed NF-e item mappings: updates existing ingredient costs (converting units safely)
     * or creates new purchased ingredients, cascades to prepared ingredients, and records NfeImport log.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<int, array<string, mixed>>  $mappings
     */
    public function applyImport(array $meta, array $mappings, ?string $userId = null): NfeImport
    {
        return DB::transaction(function () use ($meta, $mappings, $userId): NfeImport {
            $matchedCount = 0;

            foreach ($mappings as $row) {
                $action = (string) ($row['action'] ?? 'ignore');
                if ($action === 'ignore') {
                    continue;
                }

                $nfeUnit = $this->cmvService->normalizeUnit((string) ($row['unit'] ?? 'un'));
                $nfeUnitPrice = max(0.0, (float) ($row['unit_price'] ?? 0));
                $name = trim((string) ($row['name'] ?? 'Insumo NF-e'));

                if ($action === 'match' && ! empty($row['ingredient_id'])) {
                    /** @var Ingredient|null $ingredient */
                    $ingredient = Ingredient::find($row['ingredient_id']);
                    if (! $ingredient) {
                        continue;
                    }

                    // Convert price per NF-e unit into price per Ingredient unit (e.g. R$ 40/kg -> R$ 0.04/g)
                    $qtyOfNfePerIngUnit = $this->cmvService->convertQuantity(1.0, (string) $ingredient->unit, $nfeUnit);
                    $adjustedCost = $qtyOfNfePerIngUnit !== null
                        ? ($nfeUnitPrice * $qtyOfNfePerIngUnit)
                        : $nfeUnitPrice;

                    $ingredient->update([
                        'unit_cost_cents' => (int) round($adjustedCost * 100),
                    ]);
                    $matchedCount++;
                } elseif ($action === 'create' && $name !== '') {
                    Ingredient::create([
                        'name' => mb_substr($name, 0, 160),
                        'kind' => Ingredient::KIND_PURCHASED,
                        'unit' => $nfeUnit,
                        'unit_cost_cents' => (int) round($nfeUnitPrice * 100),
                        'prep_loss_percent' => 0,
                        'is_active' => true,
                    ]);
                    $matchedCount++;
                }
            }

            $this->cmvService->recalculatePreparedIngredients();

            return NfeImport::create([
                'access_key' => isset($meta['access_key']) ? mb_substr((string) $meta['access_key'], 0, 60) : null,
                'supplier_name' => isset($meta['supplier_name']) ? mb_substr((string) $meta['supplier_name'], 0, 180) : null,
                'issued_at' => ! empty($meta['issued_at']) ? Carbon::parse((string) $meta['issued_at']) : now(),
                'total_amount_cents' => (int) round(((float) ($meta['total_amount'] ?? 0)) * 100),
                'items_matched' => $matchedCount,
                'raw_items' => $mappings,
                'imported_by' => $userId,
            ]);
        });
    }

    private function mapNfeUnit(string $raw): string
    {
        $u = strtoupper(trim($raw));

        return match (true) {
            in_array($u, ['KG', 'KGS', 'QUILO', 'QUILOS'], true) => 'kg',
            in_array($u, ['G', 'GR', 'GRS', 'GRAMA', 'GRAMAS'], true) => 'g',
            in_array($u, ['L', 'LT', 'LTS', 'LITRO', 'LITROS'], true) => 'l',
            in_array($u, ['ML', 'MLS'], true) => 'ml',
            default => 'un',
        };
    }

    private function findBestIngredientMatch(string $nfeName, iterable $ingredients): ?Ingredient
    {
        $cleanNfe = mb_strtolower(preg_replace('/[^a-zA-Z0-9\s]/u', ' ', $nfeName) ?? $nfeName);
        $best = null;
        $bestScore = 0.0;

        foreach ($ingredients as $ing) {
            $cleanIng = mb_strtolower(trim((string) $ing->name));
            if ($cleanIng === '') {
                continue;
            }
            if (str_contains($cleanNfe, $cleanIng) || str_contains($cleanIng, trim($cleanNfe))) {
                return $ing;
            }
            similar_text($cleanIng, $cleanNfe, $pct);
            if ($pct >= 62.0 && $pct > $bestScore) {
                $bestScore = $pct;
                $best = $ing;
            }
        }

        return $best;
    }

    private function findFirstNode(SimpleXMLElement $root, string $localName): ?SimpleXMLElement
    {
        $nodes = $root->xpath(".//*[local-name()='{$localName}']");
        if (is_array($nodes) && isset($nodes[0]) && $nodes[0] instanceof SimpleXMLElement) {
            return $nodes[0];
        }

        return null;
    }

    /**
     * @return array<int, SimpleXMLElement>
     */
    private function findAllNodes(SimpleXMLElement $root, string $localName): array
    {
        $nodes = $root->xpath(".//*[local-name()='{$localName}']");

        return is_array($nodes) ? $nodes : [];
    }

    private function nodeText(?SimpleXMLElement $node): string
    {
        return $node ? trim((string) $node) : '';
    }
}
