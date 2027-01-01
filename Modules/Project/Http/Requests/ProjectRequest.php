<?php

namespace Modules\Project\Http\Requests;

use App\Rules\TeamMemberDesignationRule;
use App\Rules\TeamMemberRule;
use App\Rules\UploadedFileType;
use Illuminate\Foundation\Http\FormRequest;

class ProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [];
        $request = $this->create_project ?? $this->update_section;

        switch ($request) {
            case 'project_details':
                $rules = [
                    'name' => 'required|string',
                    'client_id' => 'required|integer',
                    'status' => 'required|string',
                    'project_manager' => 'nullable|string',
                    'effort_sheet_url' => 'nullable|active_url|max:191',
                    'google_chat_webhook_url' => 'nullable|url',
                    'project_type' => 'required|string|in:monthly-billing,fixed-budget,non-billable',
                    'total_estimated_hours' => 'nullable|numeric|between:0,9999.99',
                    'monthly_estimated_hours' => 'nullable|numeric|between:0,9999.99',
                    'billing_level' => 'required|string|in:client,project',
                    'start_date' => 'nullable|date',
                    'end_date' => 'nullable|date',
                    'is_amc' => 'nullable',
                    'send_mail_to_infra' => 'nullable',
                ];
                break;

            case 'create_project':
                $rules = [
                    'name' => 'required|string|unique:projects',
                    'client_id' => 'required|integer',
                    'status' => 'required|string',
                    'project_manager' => 'nullable|string',
                    'effort_sheet_url' => 'nullable|active_url|max:191',
                    'google_chat_webhook_url' => 'nullable|url',
                    'project_type' => 'required|string|in:monthly-billing,fixed-budget,non-billable',
                    'total_estimated_hours' => 'nullable|numeric|between:0,9999.99',
                    'monthly_estimated_hours' => 'nullable|numeric|between:0,9999.99',
                    'billing_level' => 'required|string|in:client,project',
                    'start_date' => 'nullable|date',
                    'end_date' => 'nullable|date',
                    'is_amc' => 'nullable',
                    'send_mail_to_infra' => 'nullable',
                ];
                break;

            case 'project_team_members':
                if ($this->project_team_member) {
                    $rules = [
                        'project_team_member' => ['array',
                        new TeamMemberDesignationRule(),
                        new TeamMemberRule(),
                        ],
                    ];
                }
                break;

            case 'project_repository':
                if ($this->url) {
                    $rules = [
                        'url' => 'array',
                    ];
                }
        }

        // These apply to every section, so a file is never saved without a check.
        return $rules + [
            'contract_file' => ['nullable', 'file', new UploadedFileType(UploadedFileType::PDF), 'max:10240'],
            'invoiceTerms.*.delivery_report' => ['nullable', 'file', new UploadedFileType(UploadedFileType::DOCUMENTS), 'max:10240'],
        ];
    }

    public function attributes()
    {
        return [
            'invoiceTerms.*.delivery_report' => 'delivery report',
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'name.unique' => 'A project with that name already exist. Please try another name',
            'client_project_id.required' => 'Project ID is required',
            'client_project_id.integer' => 'Project ID should be a valid number',
            'invoice_email.email' => 'Email for invoice should a valid email address',
            'effort_sheet_url.max' => 'Url must be less than 191 characters',
            'effort_sheet_url.active_url' => 'Effortsheet url is not valid',
            'google_chat_webhook_url.url' => 'Google Chat Webhook URL is not valid',
            'type.required' => 'Project type is required',
        ];
    }
}
