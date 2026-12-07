<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;

class CustomerCsvImportService
{
    public function __construct(
        private readonly WhatsAppDispatchService $dispatchService,
    ) {}

    public function generateTemplateCsv(): string
    {
        $out = "\xEF\xBB\xBF";
        $out .= "nome;telefone;cashback;pontos;numero_de_pedidos\r\n";
        $out .= "Maria Silva;51999998888;15.00;120;5\r\n";
        $out .= "João Souza;51988887777;0;40;2\r\n";

        return $out;
    }

    public function exportCustomersCsv(): string
    {
        $out = "\xEF\xBB\xBF";
        $out .= "nome;telefone;cashback;pontos;numero_de_pedidos;atender_ia;enviar_disparos\r\n";

        $customers = Customer::orderByDesc('orders_count')->orderBy('name')->get();
        foreach ($customers as $c) {
            $cashback = number_format(((int) ($c->cashback_balance ?? 0)) / 100, 2, '.', '');
            $line = [
                str_replace([';', "\r", "\n"], ' ', (string) $c->name),
                (string) $c->phone,
                $cashback,
                (int) ($c->points_balance ?? 0),
                (int) ($c->orders_count ?? 0),
                ($c->allow_ai_reply ?? true) ? 'sim' : 'nao',
                ($c->allow_marketing_dispatch ?? false) ? 'sim' : 'nao',
            ];
            $out .= implode(';', $line)."\r\n";
        }

        return $out;
    }

    /**
     * Parses CSV content into validated preview rows for inline review/editing before saving.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, valid_count: int, error_count: int}
     */
    public function parseAndValidate(string $rawCsv): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $rawCsv) ?? $rawCsv;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $converted = @mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
            if (is_string($converted)) {
                $content = $converted;
            }
        }

        $lines = preg_split("/\r\n|\n|\r/", trim($content)) ?: [];
        if ($lines === []) {
            return ['rows' => [], 'total' => 0, 'valid_count' => 0, 'error_count' => 0];
        }

        $headerLine = $lines[0];
        $delimiter = substr_count($headerLine, ';') >= substr_count($headerLine, ',') ? ';' : ',';
        $headers = array_map(
            fn ($h) => strtolower(trim((string) $h)),
            str_getcsv($headerLine, $delimiter)
        );

        $hasHeaderRow = in_array('nome', $headers, true)
            || in_array('telefone', $headers, true)
            || in_array('phone', $headers, true);

        $dataLines = $hasHeaderRow ? array_slice($lines, 1) : $lines;

        $rows = [];
        $validCount = 0;
        $errorCount = 0;

        foreach ($dataLines as $idx => $line) {
            if (trim($line) === '') {
                continue;
            }

            $cols = str_getcsv($line, $delimiter);
            $mapped = $this->mapColumns($cols, $hasHeaderRow ? $headers : null);
            $validated = $this->validateRowPayload($mapped, $idx + 1);

            if ($validated['valid']) {
                $validCount++;
            } else {
                $errorCount++;
            }

            $rows[] = $validated;
        }

        return [
            'rows' => $rows,
            'total' => count($rows),
            'valid_count' => $validCount,
            'error_count' => $errorCount,
        ];
    }

    /**
     * Imports validated customer rows preserving anti-spam opt-in protection (allow_marketing_dispatch = false for new CSV contacts).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{imported: int, updated: int, skipped: int}
     */
    public function commitValidatedRows(array $rows): array
    {
        return DB::transaction(function () use ($rows): array {
            $imported = 0;
            $updated = 0;
            $skipped = 0;

            foreach ($rows as $row) {
                $check = $this->validateRowPayload($row, (int) ($row['row_number'] ?? 1));
                if (! $check['valid']) {
                    $skipped++;
                    continue;
                }

                $phone = $check['phone'];
                $existing = Customer::where('phone', $phone)
                    ->orWhere('phone', preg_replace('/^55/', '', $phone))
                    ->first();

                $cashbackCents = (int) round($check['cashback_brl'] * 100);

                if ($existing) {
                    $existing->update([
                        'name' => $check['name'] ?: $existing->name,
                        'cashback_balance' => max((int) $existing->cashback_balance, $cashbackCents),
                        'points_balance' => max((int) $existing->points_balance, $check['points']),
                        'orders_count' => max((int) $existing->orders_count, $check['orders_count']),
                        'imported_from_csv' => true,
                    ]);
                    $updated++;
                } else {
                    Customer::create([
                        'name' => $check['name'] ?: 'Cliente Importado',
                        'phone' => $phone,
                        'cashback_balance' => $cashbackCents,
                        'points_balance' => $check['points'],
                        'orders_count' => $check['orders_count'],
                        'allow_ai_reply' => true,
                        'allow_marketing_dispatch' => false, // Anti-spam protection: activated only after customer chats or orders
                        'imported_from_csv' => true,
                    ]);
                    $imported++;
                }
            }

            return [
                'imported' => $imported,
                'updated' => $updated,
                'skipped' => $skipped,
            ];
        });
    }

    /**
     * @param  array<int, string|null>  $cols
     * @param  array<int, string>|null  $headers
     * @return array<string, mixed>
     */
    private function mapColumns(array $cols, ?array $headers): array
    {
        if ($headers === null) {
            return [
                'name' => $cols[0] ?? '',
                'phone' => $cols[1] ?? '',
                'cashback' => $cols[2] ?? '0',
                'points' => $cols[3] ?? '0',
                'orders_count' => $cols[4] ?? '0',
            ];
        }

        $assoc = [];
        foreach ($headers as $i => $key) {
            $assoc[$key] = $cols[$i] ?? '';
        }

        return [
            'name' => $assoc['nome'] ?? $assoc['name'] ?? $cols[0] ?? '',
            'phone' => $assoc['telefone'] ?? $assoc['phone'] ?? $assoc['celular'] ?? $cols[1] ?? '',
            'cashback' => $assoc['cashback'] ?? $cols[2] ?? '0',
            'points' => $assoc['pontos'] ?? $assoc['points'] ?? $cols[3] ?? '0',
            'orders_count' => $assoc['numero_de_pedidos'] ?? $assoc['pedidos'] ?? $assoc['orders_count'] ?? $cols[4] ?? '0',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function validateRowPayload(array $row, int $rowNumber): array
    {
        $errors = [];
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            $errors[] = 'Nome obrigatório';
        }

        $rawPhone = (string) ($row['phone'] ?? '');
        $digits = preg_replace('/\D+/', '', $rawPhone) ?: '';
        if (strlen($digits) < 10) {
            $errors[] = 'Telefone inválido (mínimo 10 dígitos com DDD)';
        }
        $normalizedPhone = $digits !== '' ? $this->dispatchService->normalizePhone($digits) : '';

        $rawCashback = str_replace(',', '.', trim((string) ($row['cashback_brl'] ?? $row['cashback'] ?? '0')));
        $cashbackBrl = is_numeric($rawCashback) ? max(0.0, (float) $rawCashback) : 0.0;
        if ($rawCashback !== '' && ! is_numeric($rawCashback)) {
            $errors[] = 'Cashback inválido';
        }

        $points = max(0, (int) ($row['points'] ?? 0));
        $ordersCount = max(0, (int) ($row['orders_count'] ?? 0));

        return [
            'row_number' => $rowNumber,
            'name' => $name,
            'phone' => $normalizedPhone ?: $digits,
            'cashback_brl' => round($cashbackBrl, 2),
            'points' => $points,
            'orders_count' => $ordersCount,
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }
}
