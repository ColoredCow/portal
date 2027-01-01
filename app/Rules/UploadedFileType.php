<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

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

    /** The content types PHP reports for each extension. Some tools write Office files that it only sees as zip or OLE files. */
    private const CONTENT_TYPES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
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
        return in_array(self::extension($value), $this->extensions, true);
    }

    public function message()
    {
        return trans('validation.mimes', ['values' => implode(', ', $this->extensions)]);
    }

    /**
     * A new name for the file. It takes nothing from the name the user gave, apart from an extension checked against the content.
     *
     * @param string $label Words that help people recognise the file, such as the project name
     */
    public static function storageName(UploadedFile $file, string $label = ''): string
    {
        $extension = self::extension($file);
        abort_unless((bool) $extension, 422, 'This type of file is not allowed.');
        $label = Str::limit(Str::slug($label), 60, '');

        return ltrim($label . '-' . Str::random(20), '-') . '.' . $extension;
    }

    /**
     * @return string|null The extension, or null when it is unknown or does not match the content
     */
    public static function extension($file): ?string
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return null;
        }
        $extension = strtolower($file->getClientOriginalExtension());

        return in_array($file->getMimeType(), self::CONTENT_TYPES[$extension] ?? [], true) ? $extension : null;
    }
}
