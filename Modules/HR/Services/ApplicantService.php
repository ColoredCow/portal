<?php

namespace Modules\HR\Services;

use App\Rules\UploadedFileType;
use Modules\HR\Entities\ApplicantMeta;
use Modules\HR\Http\Requests\ApplicantMetaRequest;

class ApplicantService
{
    /** Inside storage, but outside the public folder, so the web server never serves these files itself. */
    private const DOCUMENTS_FOLDER = 'app/Employee-Documents-Details';

    public function storeApplicantOnboardingDetails(ApplicantMetaRequest $request)
    {
        $keyConfigs = config('hr.applicant_form-details');
        $uploadConfigs = config('hr.applicant_upload_details');
        $encryptConfigs = config('hr.encrypted-applicant-details');

        foreach ($keyConfigs as $key=>$label) {
            ApplicantMeta::updateOrCreate([
                'hr_applicant_id' => $request->get('hr_applicant_id'),
                'key' => $label,
                'value' => $request->get($key),
            ]);
        }

        foreach ($encryptConfigs as $key=>$label) {
            ApplicantMeta::updateOrInsert(
                [
                'key' => $label,
                'hr_applicant_id' => $request->get('hr_applicant_id'),
                ],
                [
                'hr_applicant_id' => $request->get('hr_applicant_id'),
                'key' => $label,
                'value' => encrypt($request->get($key)),
                ]
            );
        }

        foreach ($uploadConfigs as $key=>$label) {
            if ($request->file($key)) {
                $file = $request->file($key);
                $extension = UploadedFileType::extension($file, UploadedFileType::SCANS);
                abort_unless((bool) $extension, 422, 'This type of file is not allowed.');
                $fileName = $key . (int) $request->get('hr_applicant_id') . '.' . $extension;
                $file->move(storage_path(self::DOCUMENTS_FOLDER), $fileName);
                ApplicantMeta::updateOrInsert(
                    [
                    'key' => $label,
                    'hr_applicant_id' => $request->get('hr_applicant_id'),
                    ],
                    [
                    'hr_applicant_id' => $request->get('hr_applicant_id'),
                    'key' => $label,
                    'value' => $fileName,
                    ]
                );
            }
        }
    }
    /**
     * @return string|null The full path, or null when the joiner has no such document.
     */
    public function getOnboardingDocumentPath($applicantId, string $document)
    {
        $label = config('hr.applicant_upload_details')[$document] ?? '';
        $fileName = ApplicantMeta::where('hr_applicant_id', $applicantId)->where('key', $label)->value('value');
        $path = storage_path(self::DOCUMENTS_FOLDER . '/' . basename((string) $fileName));

        return is_file($path) ? $path : null;
    }
}
