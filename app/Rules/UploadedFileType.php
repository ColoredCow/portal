<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Accepts a file only when its extension is allowed and its content matches that extension.
 */
class UploadedFileType implements Rule
{
    public const DOCUMENTS = ['pdf', 'doc', 'docx'];
    public const PDF = ['pdf'];
    public const SCANS = ['jpg', 'jpeg', 'png', 'pdf'];
    public const IMAGES = ['jpg', 'jpeg', 'png', 'webp'];
    public const LOGOS = ['jpg', 'jpeg', 'png'];
    public const SPREADSHEETS = ['xlsx', 'xls', 'csv'];

    /** The content types PHP reports for each extension. It sees some Office files only as zip, OLE or unknown files. */
    private const CONTENT_TYPES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    /** Newer Office files are zip files. Each one lists its parts, and the list names the kind of document. */
    private const OFFICE_KINDS = [
        'docx' => 'wordprocessingml',
        'xlsx' => 'spreadsheetml',
    ];

    private $extensions;

    public function __construct(array $extensions)
    {
        $this->extensions = $extensions;
    }

    /**
     * @phpcsSuppress SlevomatCodingStandard.Functions.UnusedParameter
     */
    public function passes($attribute, $value)
    {
        return self::extension($value, $this->extensions) !== null;
    }

    public function message()
    {
        return trans('validation.mimes', ['values' => implode(', ', $this->extensions)]);
    }

    /**
     * A new name for the file. It takes nothing from the name the user gave, apart from an extension checked against the content.
     *
     * @param array  $allowed The extensions this upload accepts
     * @param string $label   Words that help people recognise the file, such as the project name
     */
    public static function storageName(UploadedFile $file, array $allowed, string $label = ''): string
    {
        $extension = self::extension($file, $allowed);
        abort_unless((bool) $extension, 422, 'This type of file is not allowed.');
        $label = Str::limit(Str::slug($label), 60, '');

        return ltrim($label . '-' . Str::random(20), '-') . '.' . $extension;
    }

    /**
     * @return string|null The extension, or null when it is not allowed or does not match the content
     */
    public static function extension($file, array $allowed): ?string
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return null;
        }
        $extension = strtolower($file->getClientOriginalExtension());
        $matches = in_array($extension, $allowed, true)
            && in_array($file->getMimeType(), self::CONTENT_TYPES[$extension] ?? [], true)
            && (! isset(self::OFFICE_KINDS[$extension]) || self::isOfficeFile($file, self::OFFICE_KINDS[$extension]));

        return $matches ? $extension : null;
    }

    private static function isOfficeFile(UploadedFile $file, string $kind): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($file->getPathname()) !== true) {
            return false;
        }
        $parts = (string) $zip->getFromName('[Content_Types].xml', 1024 * 1024);
        $zip->close();

        return Str::contains($parts, $kind);
    }
}
