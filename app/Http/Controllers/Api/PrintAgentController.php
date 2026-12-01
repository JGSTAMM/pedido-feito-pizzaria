<?php

namespace App\Http\Controllers\Api;

use App\Application\Printing\PrintAgentPackageBuilder;
use App\Application\Printing\PrintQueueService;
use App\Http\Controllers\Controller;
use App\Models\Printer;
use App\Models\PrinterSetting;
use App\Models\PrintJob;
use App\Services\PrintService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrintAgentController extends Controller
{
    public function __construct(
        private readonly PrintQueueService $printQueueService,
        private readonly PrintAgentPackageBuilder $printAgentPackageBuilder,
    ) {}

    private function authenticateAgent(Request $request): bool
    {
        $header = (string) $request->header('Authorization', '');
        if (! str_starts_with($header, 'Bearer ')) {
            return false;
        }

        $token = trim(substr($header, 7));
        if ($token === '') {
            return false;
        }

        $matchedSetting = PrinterSetting::withoutGlobalScopes()
            ->where('key', 'print_agent_token')
            ->get(['saas_tenant_id', 'value'])
            ->first(fn (PrinterSetting $s) => ! empty($s->value) && hash_equals((string) $s->value, $token));

        if ($matchedSetting) {
            app(TenantContext::class)->setById($matchedSetting->saas_tenant_id);

            return true;
        }

        if (! PrinterSetting::withoutGlobalScopes()->where('key', 'print_agent_token')->exists()) {
            $expectedToken = $this->printQueueService->getOrCreateAgentToken();

            return hash_equals($expectedToken, $token);
        }

        return false;
    }

    public function poll(Request $request): JsonResponse
    {
        if (! $this->authenticateAgent($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $rawPrinters = is_array($request->input('printers')) ? array_slice($request->input('printers'), 0, 25) : [];
        $sanitizedPrinters = array_values(array_filter(array_map(
            fn ($p) => is_scalar($p) ? mb_substr(trim((string) $p), 0, 120) : '',
            $rawPrinters
        )));

        // Record heartbeat
        $this->printQueueService->recordHeartbeat([
            'version' => mb_substr(trim((string) $request->input('version', '1.0.0')), 0, 32),
            'platform' => mb_substr(trim((string) $request->input('platform', '')), 0, 32),
            'printers' => $sanitizedPrinters,
            'active_printer' => mb_substr(trim((string) $request->input('active_printer', '')), 0, 120),
            'ip' => $request->ip(),
        ]);

        $jobs = DB::transaction(function () {
            $pendingJobs = PrintJob::readyToClaim()
                ->lockForUpdate()
                ->orderBy('created_at', 'asc')
                ->limit(5)
                ->get();

            foreach ($pendingJobs as $job) {
                $job->status = 'processing';
                $job->claimed_at = now();
                $job->attempts = (int) $job->attempts + 1;
                $job->save();
            }

            return $pendingJobs;
        });

        $agentConfig = $this->printAgentPackageBuilder->getConfig();
        $printerIps = [];
        foreach (Printer::whereNotNull('ip_address')->get(['name', 'ip_address']) as $printer) {
            $name = strtolower(trim((string) $printer->name));
            $ip = trim((string) $printer->ip_address);
            if ($name !== '' && $ip !== '' && PrintService::isAllowedPrinterIp($ip)) {
                $printerIps[$name] = $ip;
            }
        }

        return response()->json([
            'jobs' => $jobs,
            'config' => $agentConfig,
            'printer_ips' => (object) $printerIps,
            'timestamp' => now()->timestamp,
        ]);
    }

    public function ack(Request $request, string $printJob): JsonResponse
    {
        if (! $this->authenticateAgent($request)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $success = $request->boolean('success', true);
        $printerName = mb_substr(trim((string) $request->input('printer_name', '')), 0, 120);
        $error = $request->input('error') !== null
            ? mb_substr(trim((string) $request->input('error')), 0, 500)
            : null;

        return DB::transaction(function () use ($printJob, $success, $printerName, $error): JsonResponse {
            /** @var PrintJob|null $lockedJob */
            $lockedJob = PrintJob::where('id', $printJob)->lockForUpdate()->first();
            if (! $lockedJob) {
                return response()->json(['error' => 'Print job not found'], 404);
            }

            if ($lockedJob->status !== 'processing') {
                return response()->json([
                    'success' => false,
                    'error' => 'Print job must be claimed (processing) before acknowledgment.',
                    'status' => $lockedJob->status,
                ], 409);
            }

            if ($success) {
                $lockedJob->status = 'printed';
                $lockedJob->printed_at = now();
                $lockedJob->printer_name = $printerName !== '' ? $printerName : $lockedJob->printer_name;
                $lockedJob->error_message = null;
            } else {
                if ($lockedJob->attempts >= 3) {
                    $lockedJob->status = 'failed';
                    $lockedJob->error_message = (string) ($error ?: 'Excedeu o número máximo de tentativas de impressão.');
                } else {
                    $lockedJob->status = 'pending'; // Retry on next poll
                    $lockedJob->error_message = (string) $error;
                }
            }

            $lockedJob->save();

            return response()->json([
                'success' => true,
                'status' => $lockedJob->status,
            ]);
        });
    }
}
