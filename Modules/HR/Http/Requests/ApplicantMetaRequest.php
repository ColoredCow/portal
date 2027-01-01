<?php

namespace Modules\HR\Http\Requests;

use App\Rules\UploadedFileType;
use Illuminate\Foundation\Http\FormRequest;

class ApplicantMetaRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $scan = ['required', 'file', new UploadedFileType(UploadedFileType::SCANS), 'max:10240'];

        return [
            'preferred_name' => 'required|string',
            'date_of_birth' => 'required|date',
            'father_name' => 'required|string',
            'mother_name' => 'required|string',
            'current_address' => 'required|string',
            'permanent_address' => 'required|string',
            'emergency_contact_number' => 'required|integer',
            'blood_group' => 'required|string',
            'illness' => 'required|string',
            'head_shot_image' => $scan,
            'aadhar_card_number' => 'required|integer',
            'aadhar_card_scanned' => $scan,
            'pan_card_number' => 'required|integer',
            'scanned_copy_pan_card' => $scan,
            'acc_holder_name' => 'required|string',
            'bank_name' => 'required|string',
            'acc_number' => 'required|integer',
            'ifsc_code' => 'required|string',
            'passbook_first_page_img' => $scan,
            'uan_number' => 'required|integer',
            'hr_applicant_id' => 'required|integer',
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }
}
