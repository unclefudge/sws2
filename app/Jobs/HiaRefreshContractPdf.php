<?php

namespace App\Jobs;

use App\Models\Site\SiteContract;
use App\Services\Hia\HiaContractService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class HiaRefreshContractPdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;
    public array $backoff = [30, 120];

    public function __construct(
        public int $siteContractId,
        public int $siteId,
        public int $hiaContractId,
        public string $expectedXmlHash,
    ) {
    }

    public function handle(HiaContractService $hia): void
    {
        $contract = SiteContract::find($this->siteContractId);

        if (!$this->matchesContract($contract)) {
            return;
        }

        // Do not hold a database lock during the remote HIA request.
        $started = microtime(true);
        $pdf = $hia->getContractPdf($this->hiaContractId);

        if (!str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('HIA did not return a valid PDF header.');
        }

        // Check again after the download in case the contract was updated or replaced.
        // Lock only while writing the local file and updating its database pointer.
        $saved = DB::transaction(function () use ($pdf) {
            $contract = SiteContract::query()
                ->whereKey($this->siteContractId)
                ->lockForUpdate()
                ->first();

            if (!$this->matchesContract($contract)) {
                return false;
            }

            $pdfPath = "site/{$this->siteId}/contracts/hia-contract-{$this->hiaContractId}.pdf";

            if (!Storage::disk('local')->put($pdfPath, $pdf)) {
                throw new RuntimeException('Unable to save HIA contract PDF to local storage.');
            }

            $contract->update(['hia_pdf' => $pdfPath]);

            return true;
        });

        if ($saved) {
            Log::info('HIA contract PDF refreshed', [
                'site_contract_id' => $this->siteContractId,
                'hia_contract_id' => $this->hiaContractId,
                'seconds' => round(microtime(true) - $started, 2),
            ]);
        }
    }

    protected function matchesContract(?SiteContract $contract): bool
    {
        return $contract !== null
            && (int) $contract->site_id === $this->siteId
            && (int) $contract->hia_contract_id === $this->hiaContractId
            && hash('sha256', (string) $contract->hia_xml) === $this->expectedXmlHash;
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('HIA contract PDF refresh failed after queue retries', [
            'site_contract_id' => $this->siteContractId,
            'hia_contract_id' => $this->hiaContractId,
            'exception' => $exception ? get_class($exception) : null,
        ]);
    }
}
