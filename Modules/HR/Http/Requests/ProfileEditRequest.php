<?php

namespace Modules\HR\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProfileEditRequest extends FormRequest
{
    /**
     * People edit their own profile. HR edits the others.
     *
     * @return bool
     */
    public function authorize()
    {
        return $this->user()->id == $this->route('userId') || $this->user()->can('hr_employees.update');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'name' => 'required|regex:/^[a-zA-Z ]+$/',
            'nickName' => 'required|regex:/^[a-zA-Z ]+$/',
            'designationId' => 'exists:hr_job_designation,id',
            'domainId' => 'exists:hr_job_domains,id',
        ];
    }

    public function messages()
    {
        return [
            'name.regex' => 'Name should contain only alphabets !',
            'nickName.regex' => 'Nick name should contain only alphabets !',
        ];
    }
}
