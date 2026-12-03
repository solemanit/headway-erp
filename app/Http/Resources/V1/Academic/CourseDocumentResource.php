<?php

namespace App\Http\Resources\V1\Academic;

use App\Models\CourseDocument;
use App\Services\Academic\CourseDocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A course document. The stored path is never exposed: the file is served by
 * the authorized download/preview endpoints (absolute URLs). preview_url is
 * null when the file type cannot be shown inline (only PDFs and images can).
 *
 * @property CourseDocument $resource
 */
class CourseDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $document = $this->resource;
        $actor = $request->user();
        $previewable = CourseDocumentService::isPreviewable($document);

        return [
            'id' => $document->id,
            'course_id' => $document->course_id,
            'course' => $this->whenLoaded('course', fn () => $document->course === null ? null : [
                'id' => $document->course->id,
                'code' => $document->course->code,
                'name' => $document->course->name,
            ]),
            'course_module_id' => $document->course_module_id,
            'module' => $this->whenLoaded('module', fn () => $document->module === null ? null : [
                'id' => $document->module->id,
                'title' => $document->module->title,
            ]),
            'title' => $document->title,
            'description' => $document->description,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'extension' => $document->extension,
            'size_bytes' => $document->size_bytes,
            'size_label' => self::sizeLabel($document->size_bytes),
            'version' => $document->version,
            'uploaded_by' => $document->uploaded_by,
            'uploader' => $this->whenLoaded('uploader', fn () => $document->uploader === null ? null : [
                'id' => $document->uploader->id,
                'name' => $document->uploader->name,
            ]),
            'previewable' => $previewable,
            'download_url' => route('api.v1.course-documents.download', ['document' => $document->id]),
            'preview_url' => $previewable ? route('api.v1.course-documents.preview', ['document' => $document->id]) : null,
            'created_at' => $document->created_at?->toIso8601String(),
            'updated_at' => $document->updated_at?->toIso8601String(),
            'can' => $this->when($actor !== null, function () use ($actor, $document): array {
                $edit = $actor->can('update', $document);

                return [
                    'edit' => $edit,
                    'replace' => $edit,
                    'delete' => $actor->can('delete', $document),
                ];
            }),
        ];
    }

    /** Human-readable size, e.g. "512 B", "1.5 MB" (no intl dependency). */
    public static function sizeLabel(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max(0, $bytes);
        $size = (float) $bytes;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) $bytes : number_format($size, 1)).' '.$units[$unit];
    }
}
