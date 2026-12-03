<?php

namespace App\Services\Files;

use App\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Stores, replaces, deletes and serves uploaded files (docs/ARCHITECTURE.md §3.9).
 *
 * Private files (course documents, expense documents, photos) use the "local"
 * disk and are only served through authorized endpoints via download()/inline().
 * Public files (institute logo, course thumbnails) use the "public" disk and are
 * exposed through publicUrl(). Stored names are random; the original client
 * name is returned as metadata only. Uploads are never executed or extracted.
 */
class FileStorageService
{
    public const PUBLIC_DISK = 'public';

    /** MIME types that may be rendered inline by the browser (preview). */
    public const INLINE_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    public function __construct(private readonly FilesystemFactory $filesystem) {}

    /**
     * @return array{path: string, original_name: string, mime_type: string, extension: string, size_bytes: int}
     */
    public function store(UploadedFile $file, string $directory, string $disk = 'local'): array
    {
        if (! $file->isValid()) {
            throw new BusinessRuleException('The file failed to upload. Please try again.', 422, [], 'upload_failed');
        }

        $extension = $this->extensionFor($file);
        $name = Str::random(40).'.'.$extension;
        $directory = trim(str_replace('\\', '/', $directory), '/');

        $path = $file->storeAs($directory, $name, ['disk' => $disk]);
        if ($path === false) {
            throw new RuntimeException("Unable to store the uploaded file on the [{$disk}] disk.");
        }

        return [
            'path' => $path,
            'original_name' => $this->originalName($file, $extension),
            'mime_type' => mb_substr($file->getMimeType() ?: 'application/octet-stream', 0, 150),
            'extension' => $extension,
            'size_bytes' => (int) $file->getSize(),
        ];
    }

    /**
     * Store the new file first, then remove the old one, so a failed upload never
     * leaves the record without a file.
     *
     * @return array{path: string, original_name: string, mime_type: string, extension: string, size_bytes: int}
     */
    public function replace(?string $oldPath, UploadedFile $file, string $directory, string $disk = 'local'): array
    {
        $stored = $this->store($file, $directory, $disk);

        if ($oldPath !== null && $oldPath !== '' && $oldPath !== $stored['path']) {
            $this->delete($oldPath, $disk);
        }

        return $stored;
    }

    public function delete(?string $path, string $disk = 'local'): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $this->disk($disk)->delete($path);
    }

    public function exists(?string $path, string $disk = 'local'): bool
    {
        return $path !== null && $path !== '' && $this->disk($disk)->exists($path);
    }

    /** Stream the file as an attachment (forces a download). */
    public function download(string $path, string $downloadName, string $disk = 'local'): StreamedResponse
    {
        $this->ensureExists($path, $disk);

        $response = $this->disk($disk)->download($path, $this->safeDownloadName($downloadName, $path));
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /** Stream the file for in-browser preview. Only PDFs and images may be previewed. */
    public function inline(string $path, string $name, string $disk = 'local'): StreamedResponse
    {
        $this->ensureExists($path, $disk);

        $mimeType = $this->disk($disk)->mimeType($path) ?: 'application/octet-stream';
        if (! in_array($mimeType, self::INLINE_MIME_TYPES, true)) {
            throw new BusinessRuleException(
                'Preview is only available for PDF and image files. Download the file instead.',
                422,
                [],
                'preview_unsupported',
            );
        }

        return $this->disk($disk)->response($path, $this->safeDownloadName($name, $path), [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function publicUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return $this->disk(self::PUBLIC_DISK)->url($path);
    }

    /** Absolute local filesystem path (used to embed public images in PDFs). */
    public function localPath(?string $path, string $disk = self::PUBLIC_DISK): ?string
    {
        if (! $this->exists($path, $disk)) {
            return null;
        }

        return $this->disk($disk)->path($path);
    }

    /** @return FilesystemAdapter */
    private function disk(string $disk): Filesystem
    {
        return $this->filesystem->disk($disk);
    }

    private function ensureExists(string $path, string $disk): void
    {
        if (! $this->exists($path, $disk)) {
            throw new NotFoundHttpException('File not found.');
        }
    }

    /**
     * The stored extension is the (validated) client extension, lower-cased.
     * Executable/markup extensions are refused regardless of caller validation.
     */
    private function extensionFor(UploadedFile $file): string
    {
        $extension = strtolower(trim($file->getClientOriginalExtension()));

        if ($extension === '' || preg_match('/^[a-z0-9]{1,10}$/', $extension) !== 1) {
            $extension = strtolower((string) $file->guessExtension());
        }

        if ($extension === '' || preg_match('/^[a-z0-9]{1,10}$/', $extension) !== 1) {
            $extension = 'bin';
        }

        $blocked = config('erp.uploads.blocked_extensions', []);
        $guessed = strtolower((string) $file->guessExtension());
        if (in_array($extension, $blocked, true) || ($guessed !== '' && in_array($guessed, $blocked, true))) {
            throw new BusinessRuleException('This file type is not allowed.', 422, [], 'file_type_blocked');
        }

        return $extension;
    }

    private function originalName(UploadedFile $file, string $extension): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name));

        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'file.'.$extension;
        }

        return mb_substr($name, -255);
    }

    private function safeDownloadName(string $name, string $path): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"]+/u', '', $name));

        return $name !== '' ? $name : basename($path);
    }
}
