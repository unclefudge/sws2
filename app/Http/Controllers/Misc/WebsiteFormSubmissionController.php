<?php

namespace App\Http\Controllers\Misc;

use App\Http\Controllers\Controller;
use App\Models\Misc\WebsiteEnquiryFormSetting;
use App\Models\Misc\WebsiteFormSubmission;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use nilsenj\Toastr\Facades\Toastr;
use Yajra\Datatables\Datatables;

class WebsiteFormSubmissionController extends Controller
{
    public function index()
    {
        return view('manage/settings/client-enquiry-form/list', ['formOptions' => $this->formOptions(), 'statusOptions' => $this->statusOptions(),]);
    }

    public function editConfig()
    {
        $formOptions = $this->formOptions();
        $defaultMessages = [
            'request_designer_visit' => 'Thank you for your enquiry. We will be in touch shortly.',
            'request_fixed_price_quotation' => 'Thank you for your fixed price quotation request. We will be in touch shortly.',
        ];

        $settings = [];
        foreach ($formOptions as $formKey => $label) {
            $settings[$formKey] = WebsiteEnquiryFormSetting::firstOrCreate(
                ['form_key' => $formKey],
                ['standard_message' => $defaultMessages[$formKey]]
            );
        }

        return view('manage/settings/client-enquiry-form/config', compact('formOptions', 'settings'));
    }

    public function saveConfig(Request $request)
    {
        $formOptions = $this->formOptions();
        $rules = [];

        foreach ($formOptions as $formKey => $label) {
            $rules["forms.$formKey.standard_message"] = ['required', 'string', 'max:4000'];
            $rules["forms.$formKey.temporary_message"] = ['nullable', 'string', 'max:4000'];
            $rules["forms.$formKey.temporary_start_at"] = ['nullable', 'date_format:Y-m-d\\TH:i'];
            $rules["forms.$formKey.temporary_end_at"] = ['nullable', 'date_format:Y-m-d\\TH:i'];
        }

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($request, $formOptions) {
            foreach ($formOptions as $formKey => $label) {
                $form = $request->input("forms.$formKey", []);
                $hasTemporarySetting = filled($form['temporary_message'] ?? null)
                    || filled($form['temporary_start_at'] ?? null)
                    || filled($form['temporary_end_at'] ?? null);

                if ($hasTemporarySetting && (
                        blank($form['temporary_message'] ?? null)
                        || blank($form['temporary_start_at'] ?? null)
                        || blank($form['temporary_end_at'] ?? null)
                    )) {
                    $validator->errors()->add("forms.$formKey.temporary_message", 'Enter the temporary message, start date and return date together, or clear all three fields.');
                    continue;
                }

                if (!empty($form['temporary_start_at']) && !empty($form['temporary_end_at'])
                    && $form['temporary_end_at'] <= $form['temporary_start_at']) {
                    $validator->errors()->add("forms.$formKey.temporary_end_at", 'The return date must be after the start date.');
                }
            }
        });

        $validated = $validator->validate();

        foreach ($formOptions as $formKey => $label) {
            $form = $validated['forms'][$formKey];
            WebsiteEnquiryFormSetting::updateOrCreate(
                ['form_key' => $formKey],
                [
                    'standard_message' => $form['standard_message'],
                    'temporary_message' => $form['temporary_message'] ?: null,
                    'temporary_start_at' => $form['temporary_start_at']
                        ? Carbon::createFromFormat('Y-m-d\\TH:i', $form['temporary_start_at'], config('app.timezone'))->format('Y-m-d H:i:s')
                        : null,
                    'temporary_end_at' => $form['temporary_end_at']
                        ? Carbon::createFromFormat('Y-m-d\\TH:i', $form['temporary_end_at'], config('app.timezone'))->format('Y-m-d H:i:s')
                        : null,
                ]
            );
        }

        Toastr::success("Saved config");

        return redirect('/settings/client-enquiry-form/config')->with('success', 'Enquiry form messages updated.');
    }

    public function getSubmissions(Request $request)
    {
        $records = WebsiteFormSubmission::query()
            ->select(['id', 'uuid', 'form_key', 'status', 'step', 'email', 'full_name', 'phone', 'suburb',
                'postcode', 'state', 'rejection_reason', 'zoho_lead_id', 'zoho_status', 'created_at', 'updated_at',
            ]);

        if ($request->filled('form_key') && $request->get('form_key') !== 'all') {
            $records->where('form_key', $request->get('form_key'));
        }

        if ($request->filled('status') && $request->get('status') !== 'all') {
            $records->where('status', $request->get('status'));
        }

        if ($request->filled('search_text')) {
            $search = trim((string)$request->get('search_text'));

            $records->where(function ($query) use ($search) {
                $query->where('email', 'like', '%' . $search . '%')
                    ->orWhere('full_name', 'like', '%' . $search . '%')
                    ->orWhere('phone', 'like', '%' . $search . '%')
                    ->orWhere('suburb', 'like', '%' . $search . '%')
                    ->orWhere('postcode', 'like', '%' . $search . '%')
                    ->orWhere('zoho_lead_id', 'like', '%' . $search . '%')
                    ->orWhere('uuid', 'like', '%' . $search . '%');
            });
        }

        return Datatables::of($records)
            ->addColumn('view', function ($record) {
                return '<div class="text-center"><a href="/settings/client-enquiry-form/' . $record->id . '"><i class="fa fa-eye"></i></a></div>';
            })
            ->editColumn('form_key', function ($record) {
                return $this->formLabel($record->form_key);
            })
            ->editColumn('status', function ($record) {
                return $this->statusLabel($record->status);
            })
            ->editColumn('zoho_status', function ($record) {
                if (!$record->zoho_status) {
                    return '';
                }

                return $record->zoho_status === 'success'
                    ? '<span class="label label-sm label-success">Success</span>'
                    : '<span class="label label-sm label-danger">Failed</span>';
            })
            ->editColumn('created_at', function ($record) {
                return $record->created_at ? '<a href="/settings/client-enquiry-form/' . $record->id . '">' . $record->created_at->format('d/m/Y H:i') : '';
            })
            ->editColumn('updated_at', function ($record) {
                return $record->updated_at ? $record->updated_at->format('d/m/Y H:i') : '';
            })
            ->rawColumns(['view', 'created_at', 'status', 'zoho_status'])
            ->make(true);
    }

    public function show($id)
    {
        $submission = WebsiteFormSubmission::findOrFail($id);

        return view('manage/settings/client-enquiry-form/view', [
            'submission' => $submission,
            'formLabel' => $this->formLabel($submission->form_key),
            'statusLabel' => $this->statusLabel($submission->status),
            'payloadJson' => $this->prettyJson($submission->payload),
            'zohoResponseJson' => $this->prettyJson($submission->zoho_response),
        ]);
    }

    protected function formOptions(): array
    {
        return ['request_designer_visit' => 'Request Designer Visit', 'request_fixed_price_quotation' => 'Fixed Priced Quotation'];
    }

    protected function statusOptions(): array
    {
        return ['started' => 'Started', 'step1 complete' => 'Step 1 Complete', 'step1 followup' => 'Step 1 Followup', 'step1 expired' => 'Step 1 Expired', 'rejected' => 'Rejected', 'submitted before zoho' => 'Submitted Before Zoho', 'zoho created' => 'Zoho Created', 'zoho failed' => 'Zoho Failed',];
    }

    protected function formLabel(?string $formKey): string
    {
        $label = $this->formOptions()[$formKey] ?? ucwords(str_replace('_', ' ', (string)$formKey));

        // Remove "Request" or "Request a"
        $label = preg_replace('/\bRequest\s+a\b|\bRequest\b/i', '', $label);

        return trim(preg_replace('/\s+/', ' ', $label));
    }

    protected function statusLabel(?string $status): string
    {
        $label = $this->statusOptions()[$status] ?? ucwords(str_replace('_', ' ', (string)$status));

        return match ($status) {
            'zoho created' => '<span class="label label-sm label-success">' . e($label) . '</span>',
            'zoho failed' => '<span class="label label-sm label-danger">' . e($label) . '</span>',
            'rejected' => '<span class="label label-sm label-warning">' . e($label) . '</span>',
            'submitted before zoho' => '<span class="label label-sm label-info">' . e($label) . '</span>',
            'step1 complete' => '<span class="label label-sm label-primary">' . e($label) . '</span>',
            'step1 followup' => '<span class="label label-sm label-primary">' . e($label) . '</span>',
            'step1 expired' => '<span class="label label-sm label-warning">' . e($label) . '</span>',
            default => '<span class="label label-sm label-default">' . e($label) . '</span>',
        };
    }

    protected function prettyJson($value): string
    {
        if (empty($value)) {
            return '';
        }

        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
