<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\HiaRefreshContractPdf;
use App\Models\Company\Company;
use App\Models\Site\Site;
use App\Models\Site\SiteContract;
use App\Services\Hia\HiaContractMapper;
use App\Services\Hia\HiaContractService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SiteContractSyncController extends Controller
{
    public function index()
    {
        return response()->json(SiteContract::with('site')->get());
    }

    public function store(Request $request, HiaContractService $hia, HiaContractMapper $mapper)
    {
        // Debug
        $saveEnabled = true;
        $today = Carbon::now();
        $cc = Company::find(3);

        // Logging
        Log::channel('single')->debug('========= HIA Contract ==========');
        $log = "Zoho Sync: " . $today->format('Y-m-d h:ia') . "  (" . request('username') . ")\n";
        if (!$saveEnabled) $log .= "Save: DISABLED\n";

        // Min required fields
        $code = request('code');
        $companyId = request('company_id');
        $site = ($code && $companyId) ? Site::where('code', $code)->where('company_id', $companyId)->first() : null;

        // Get Site
        if (!$site) return $this->error('Invalid data', 404);

        // Get or Create Contract
        $contract = SiteContract::where('site_id', $site->id)->first();
        $hadExistingHiaContract = filled($contract?->hia_contract_id);
        $action = 'Update';

        if (!$contract) {
            $action = 'Create';
            if ($saveEnabled) $contract = SiteContract::create(['site_id' => $site->id, 'status' => 1]);
        }

        if (!$contract) return $this->error('Unable to create or locate SiteContract', 500);

        $fields = [
            'owner1_type', 'owner1_organisation', 'owner1_title', 'owner1_name', 'owner1_firstname', 'owner1_lastname', 'owner1_mobile', 'owner1_email', 'owner1_abn', 'owner1_acn',
            'owner2_type', 'owner2_organisation', 'owner2_title', 'owner2_name', 'owner2_firstname', 'owner2_lastname', 'owner2_mobile', 'owner2_email', 'owner2_abn', 'owner2_acn',
            'owner3_type', 'owner3_organisation', 'owner3_title', 'owner3_name', 'owner3_firstname', 'owner3_lastname', 'owner3_mobile', 'owner3_email', 'owner3_abn', 'owner3_acn',
            'owner4_type', 'owner4_organisation', 'owner4_title', 'owner4_name', 'owner4_firstname', 'owner4_lastname', 'owner4_mobile', 'owner4_email', 'owner4_abn', 'owner4_acn',
            'owner_address', 'owner_suburb', 'owner_state', 'owner_postcode',
            'contract_price', 'contract_net', 'contract_gst', 'deposit', 'building_period', 'initial_period',
            'land_lot', 'land_dp', 'land_title', 'land_address', 'land_suburb', 'land_state', 'land_postcode',
            'warranty_amount', 'special_conditions', 'special_conditions_full', 'stages',
        ];

        $data = [];
        foreach ($fields as $field) {
            if (!$request->has($field)) continue;
            $value = $request->input($field);
            $data[$field] = ($value === '') ? null : $value;
        }

        // HANDLE STAGES
        if ($request->has('stages') && is_array($request->stages)) {
            $data['stages'] = collect($request->stages)->sortBy('stage_no')->values()->toArray();
        }

        if ($saveEnabled && count($data)) $contract->update($data);

        // Refresh relationships/data before mapping to HIA
        $site->refresh();
        $contract->refresh();

        // -----------------------------
        // Sync to HIA
        // -----------------------------
        $hiaResult = null;
        $unavailableContractId = null;

        try {
            // Use site + related site_contract data in mapper
            $hiaData = $mapper->fromSite($site);
            $syncWarnings = [];
            if (empty($hiaData['payment']['progress_payment']['stages'])) {
                $syncWarnings[] = 'No progress claim steps supplied; HIA payment schedule left unchanged. For a new contract, review the template payment schedule in HIA before issuing.';
            }

            if ($saveEnabled) {
                if ($contract->hia_contract_id) {
                    // Update existing HIA contract
                    $existingHiaContract = $hia->getContractById((int)$contract->hia_contract_id);

                    if ((int)($existingHiaContract['Status'] ?? 0) === 4) {
                        // A contract-specific Zoho sync means Cape Cod now wants a
                        // genuine contract. HIA status 4 means the existing contract
                        // is no longer available/editable in their online portal, so
                        // create a replacement rather than attempting to update it.
                        $unavailableContractId = $contract->hia_contract_id;
                        $hiaContract = $hia->createContractFromTemplateAndData(9022, $hiaData);
                    } else {
                        $hiaContract = $hia->updateFetchedContract($existingHiaContract, $hiaData);
                    }
                } else {
                    // Create new HIA contract
                    $hiaContract = $hia->createContractFromTemplateAndData(9022, $hiaData);
                }

                $contractId = (int)($hiaContract['ContractId'] ?? 0);

                if ($contractId <= 0) {
                    throw new \RuntimeException('HIA returned no ContractId after synchronisation.');
                }

                $updateData = [
                    'hia_contract_id' => $contractId,
                    'hia_template_id' => $hiaContract['TemplateId'] ?? null,
                    'hia_xml' => $hiaContract['Source'] ?? null,
                    // Do not expose a previous PDF as the newly synchronised contract.
                    'hia_pdf' => null,
                ];

                if ($unavailableContractId) {
                    $auditNote = 'HIA contract ' . $unavailableContractId . ' (status 4 - not available in HIA portal) replaced by HIA contract ' . $contractId . ' following Zoho sync on ' . now()->format('d/m/Y H:i') . '.';
                    $updateData['notes'] = trim(implode("\n", array_filter([$contract->notes, $auditNote])));
                }

                // Save the confirmed HIA ID before queueing its PDF.
                // A subsequent retry will update this HIA contract rather than create another.
                $contract->update($updateData);

                $pdfError = null;
                $pdfStatus = 'queued';

                try {
                    $connection = config('queue.default');
                    $driver = config("queue.connections.{$connection}.driver");

                    if (!in_array($driver, ['database', 'redis', 'sqs', 'beanstalkd'], true)) {
                        throw new \RuntimeException('The PDF refresh requires an asynchronous queue connection.');
                    }

                    // Pass the expected XML revision so an obsolete job cannot publish an old PDF.
                    HiaRefreshContractPdf::dispatch(
                        (int) $contract->id,
                        (int) $site->id,
                        $contractId,
                        hash('sha256', (string) $contract->hia_xml),
                    )->onConnection($connection)->afterCommit();
                } catch (\Throwable $pdfException) {
                    $pdfStatus = 'queue_failed';
                    $pdfError = 'Unable to queue the HIA contract PDF refresh.';
                    Log::warning('HIA contract PDF queue dispatch failed after Zoho sync', [
                        'hia_contract_id' => $contractId,
                        'site_contract_id' => $contract->id,
                        'exception' => get_class($pdfException),
                    ]);
                }

                $hiaResult = [
                    'contract_id' => $contractId,
                    'template_id' => $hiaContract['TemplateId'] ?? null,
                    'pdf_path' => null,
                    'pdf_status' => $pdfStatus,
                    'sync_action' => $unavailableContractId ? 'created_from_unavailable' : ($hadExistingHiaContract ? 'updated' : 'created'),
                    'replaced_contract_id' => $unavailableContractId,
                    'pdf_error' => $pdfError,
                    'warnings' => $syncWarnings,
                ];
            }
        } catch (\Throwable $e) {
            Log::channel('single')->debug('---------- SiteContract saved, but HIA sync failed ----------');
            return $this->error('SiteContract saved, but HIA sync failed: ' . $e->getMessage(), 500);
        }

        $message = $unavailableContractId
            ? "Created HIA contract {$hiaResult['contract_id']} to replace portal-unavailable contract {$unavailableContractId}"
            : "{$action}d HIA contract";

        if (!empty($hiaResult['pdf_error'])) {
            $message .= '. Contract saved, but PDF refresh could not be queued';
        } elseif (($hiaResult['pdf_status'] ?? null) === 'queued') {
            $message .= '. PDF refresh queued';
        }

        if (!empty($hiaResult['warnings'])) {
            $message .= '. ' . implode(' ', $hiaResult['warnings']);
        }

        return $this->success($message, [
            'site_id' => $site->id,
            'site_contract_id' => $contract->id,
            'updated_fields' => array_keys($data),
            'hia' => $hiaResult,
        ]);
    }

    public function show(SiteContract $siteContract)
    {
        return response()->json($siteContract->load('site'));
    }

    protected function success($message, $data = [], $status = 200)
    {
        return response()->json(['status' => $status, 'message' => $message, 'data' => $data], $status);
    }

    protected function error($message, $status = 400)
    {
        return response()->json(['status' => $status, 'message' => $message], $status);
    }
}
