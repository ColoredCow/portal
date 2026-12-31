<?php

namespace App\Helpers;

use App\Models\Setting;
use App\Services\PdfService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\Application;

class FileHelper
{
    /**
     * Retrieve file path based upon year and month.
     *
     * @param string $year  year directory of the file
     * @param string $month month directory of the file
     * @param string $file  invoice file name
     */
    public static function getFilePath($year, $month, $file)
    {
        $filePath = $year . '/' . $month . '/' . $file;

        if (! Storage::exists($filePath)) {
            return false;
        }

        return $filePath;
    }

    /**
     * Retrieve storage directory based upon current year and month.
     *
     * @return string
     */
    public static function getCurrentStorageDirectory()
    {
        $now = now();

        return $now->format('Y') . '/' . $now->format('m');
    }

    public static function getOfferLetterFileName(Applicant $applicant)
    {
        $dashedApplicantName = str_replace(' ', '-', $applicant->name);
        $timestamp = now()->format('Ymd');

        return "{$dashedApplicantName}-{$timestamp}.pdf";
    }

    public static function generateOfferLetter(Application $application, $offerLetterPreview = false)
    {
        $offer_letter_body = Setting::getOfferLetterTemplate()['body'];
        $job = $application->job;
        $applicant = $application->applicant;
        $pdf = app(PdfService::class)->loadView('hr.application.draft-joining-letter', compact('applicant', 'job', 'offer_letter_body'), 'letter');
        $fileName = self::getOfferLetterFileName($applicant);
        if ($offerLetterPreview) {
            return $pdf->inline($fileName);
        }
        $application->update([
            'offer_letter' => self::storeOfferLetter($pdf, $fileName),
        ]);

        return $application->offer_letter;
    }

    /**
     * Save an offer letter in private storage and return its path there.
     */
    public static function storeOfferLetter($pdf, string $fileName): string
    {
        $filePath = config('constants.hr.offer-letters-dir') . '/' . $fileName;
        Storage::disk('local')->put($filePath, $pdf->output());

        return $filePath;
    }

    /**
     * Send a file from private storage. Browsers show PDFs and images. They download any other type,
     * so a file from outside never opens as a page of the portal.
     */
    public static function privateFileResponse(?string $path, string $name)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $type = [
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
        ][$extension] ?? null;

        return Storage::disk('local')->response($path, Str::slug($name) . '.' . $extension, [
            'Content-Type' => $type ?? 'application/octet-stream',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ], $type ? 'inline' : 'attachment');
    }
}
