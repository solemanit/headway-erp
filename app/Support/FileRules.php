<?php

namespace App\Support;

/**
 * Validation rules for uploaded files (docs/ARCHITECTURE.md §3.9).
 *
 * Each method returns the file-specific rules only; callers add presence rules:
 *   'document' => ['required', ...FileRules::document()]
 *
 * Every rule set checks the content-detected type twice (mimes: guessed
 * extension, mimetypes: detected MIME type), the client extension (extensions:)
 * and the size limit from settings. A PHP script renamed to .pdf therefore fails
 * on its detected content, and a valid PDF named .exe fails on its extension.
 */
final class FileRules
{
    /** Extensions that may ever be accepted as documents, with their MIME types. */
    public const DOCUMENT_TYPES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/x-zip-compressed'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/x-zip-compressed'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
    ];

    public const IMAGE_TYPES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    /** Office Open XML formats are ZIP containers; content sniffing may report them as ZIP. */
    private const OOXML_EXTENSIONS = ['docx', 'pptx', 'xlsx'];

    private const EXPENSE_DOCUMENT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx'];

    /**
     * Course documents: pdf, doc, docx, ppt, pptx, xls, xlsx, zip (restricted further
     * by the allowed_document_types setting), up to document_max_size_mb.
     *
     * @return list<string>
     */
    public static function document(): array
    {
        return self::build(self::documentExtensions(), self::kilobytes('document_max_size_mb', 20));
    }

    /**
     * Images (logo, thumbnails, photos): jpg, jpeg, png, webp up to image_max_size_mb.
     *
     * @return list<string>
     */
    public static function image(): array
    {
        return self::build(array_keys(self::IMAGE_TYPES), self::kilobytes('image_max_size_mb', 2));
    }

    /**
     * Expense supporting documents (bills, receipts): pdf, images and Word/Excel
     * files up to document_max_size_mb.
     *
     * @return list<string>
     */
    public static function expenseDocument(): array
    {
        return self::build(self::EXPENSE_DOCUMENT_EXTENSIONS, self::kilobytes('document_max_size_mb', 20));
    }

    /**
     * Document extensions allowed by settings, never wider than DOCUMENT_TYPES.
     *
     * @return list<string>
     */
    public static function documentExtensions(): array
    {
        $configured = setting('allowed_document_types');
        $configured = is_array($configured) ? array_map(fn ($ext) => strtolower(trim((string) $ext)), $configured) : [];

        $allowed = array_values(array_intersect(array_keys(self::DOCUMENT_TYPES), $configured));

        return $allowed !== [] ? $allowed : array_keys(self::DOCUMENT_TYPES);
    }

    /**
     * @param  list<string>  $extensions
     * @return list<string>
     */
    private static function build(array $extensions, int $maxKilobytes): array
    {
        $types = self::DOCUMENT_TYPES + self::IMAGE_TYPES;

        $mimeTypes = [];
        foreach ($extensions as $extension) {
            array_push($mimeTypes, ...($types[$extension] ?? []));
        }

        $contentExtensions = $extensions;
        if (array_intersect($extensions, self::OOXML_EXTENSIONS) !== []) {
            $contentExtensions[] = 'zip';
        }

        return [
            'file',
            'mimes:'.implode(',', array_values(array_unique($contentExtensions))),
            'mimetypes:'.implode(',', array_values(array_unique($mimeTypes))),
            'extensions:'.implode(',', $extensions),
            'max:'.$maxKilobytes,
        ];
    }

    /** Size setting (in MB) converted to the kilobytes expected by the max: rule. */
    private static function kilobytes(string $settingKey, int $fallbackMb): int
    {
        $megabytes = (int) setting($settingKey, $fallbackMb);

        return max(1, $megabytes) * 1024;
    }
}
