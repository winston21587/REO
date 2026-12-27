<?php

namespace App\Services;

use App\Models\ProtocolDocument;
use App\Models\StagedUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProtocolStorageService
{
    /**
     * Resolve the active protocol storage disk ('r2' when fully configured, else 'private').
     */
    public function activeDisk(): string
    {
        $configured = (string) config('reo.uploads.disk', config('filesystems.protocol_disk', 'private'));

        if ($configured === 'r2') {
            $hasCreds = filled(config('filesystems.disks.r2.key'))
                && filled(config('filesystems.disks.r2.secret'))
                && filled(config('filesystems.disks.r2.bucket'))
                && filled(config('filesystems.disks.r2.endpoint'));

            if ($hasCreds) {
                return 'r2';
            }

            Log::warning('FILESYSTEM_PROTOCOL_DISK is set to r2, but R2 credentials/bucket are incomplete. Falling back to private local disk.');
        }

        return 'private';
    }

    public function isR2Disk(?string $disk = null): bool
    {
        return ($disk ?? $this->activeDisk()) === 'r2';
    }

    public function generateProtocolKey(int $protocolId, string $extension): string
    {
        $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin');

        return sprintf('protocols/%d/%s.%s', $protocolId, (string) Str::uuid(), $ext);
    }

    public function generateStagedKey(int $userId, string $token, string $extension): string
    {
        $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin');

        return sprintf('staged/%d/%s.%s', $userId, $token, $ext);
    }

    /**
     * Validate a local file on disk using binary finfo magic-byte inspection.
     *
     * @param  list<string>|null  $allowedExtensions
     * @return array{mime_type: string, size_bytes: int, sha256: string, extension: string}
     */
    public function validateLocalFile(string $absolutePath, string $extension, ?array $allowedExtensions = null): array
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new InvalidArgumentException('Uploaded file could not be read from disk.');
        }

        $ext = strtolower(trim($extension));
        $mimeMap = config('reo.uploads.allowed_mimes_by_extension', []);

        if (! array_key_exists($ext, $mimeMap)) {
            throw new InvalidArgumentException("File extension .{$ext} is not permitted.");
        }

        if ($allowedExtensions !== null && ! in_array($ext, array_map('strtolower', $allowedExtensions), true)) {
            throw new InvalidArgumentException("File type .{$ext} is not accepted for this document slot.");
        }

        $sizeBytes = (int) filesize($absolutePath);
        $maxBytes = (int) config('reo.uploads.max_file_size_bytes', 25 * 1024 * 1024);

        if ($sizeBytes <= 0) {
            throw new InvalidArgumentException('Uploaded file is empty.');
        }

        if ($sizeBytes > $maxBytes) {
            $maxMb = (int) config('reo.uploads.max_file_size_mb', 25);
            throw new InvalidArgumentException("File exceeds the {$maxMb} MB maximum file size limit.");
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower((string) $finfo->file($absolutePath));

        $allowedMimes = array_map('strtolower', (array) $mimeMap[$ext]);

        if (! in_array($detectedMime, $allowedMimes, true)) {
            throw new InvalidArgumentException("File content signature ({$detectedMime}) does not match .{$ext} format.");
        }

        // Extra binary magic-byte sanity check for PDF & Office formats
        $handle = fopen($absolutePath, 'rb');
        $header = $handle ? fread($handle, 8) : '';
        if ($handle) {
            fclose($handle);
        }

        if ($ext === 'pdf' && ! str_starts_with($header, '%PDF-')) {
            throw new InvalidArgumentException('File does not contain a valid PDF binary header.');
        }

        if ($ext === 'docx' && ! str_starts_with($header, "PK\x03\x04")) {
            throw new InvalidArgumentException('File does not contain a valid DOCX archive signature.');
        }

        if ($ext === 'doc' && ! str_starts_with($header, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") && ! str_starts_with($header, '{\\rtf')) {
            throw new InvalidArgumentException('File does not contain a valid Word (.doc) binary signature.');
        }

        $canonicalMime = match ($ext) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => $detectedMime,
        };

        $sha256 = hash_file('sha256', $absolutePath);
        if ($sha256 === false) {
            throw new RuntimeException('Unable to compute SHA-256 checksum.');
        }

        return [
            'mime_type' => $canonicalMime,
            'size_bytes' => $sizeBytes,
            'sha256' => $sha256,
            'extension' => $ext,
        ];
    }

    /**
     * Store a validated direct UploadedFile into private/R2 storage under a UUID key.
     *
     * @param  list<string>|null  $allowedExtensions
     * @return array{disk: string, storage_key: string, original_filename: string, mime_type: string, extension: string, size_bytes: int, sha256: string}
     */
    public function storeUploadedFile(UploadedFile $file, int $protocolId, ?array $allowedExtensions = null): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $meta = $this->validateLocalFile($file->getRealPath(), $ext, $allowedExtensions);

        $disk = $this->activeDisk();
        $storageKey = $this->generateProtocolKey($protocolId, $meta['extension']);

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open uploaded file stream.');
        }

        try {
            Storage::disk($disk)->put($storageKey, $stream, [
                'visibility' => 'private',
                'ContentType' => $meta['mime_type'],
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return [
            'disk' => $disk,
            'storage_key' => $storageKey,
            'original_filename' => $this->sanitizeOriginalFilename($file->getClientOriginalName(), $meta['extension']),
            'mime_type' => $meta['mime_type'],
            'extension' => $meta['extension'],
            'size_bytes' => $meta['size_bytes'],
            'sha256' => $meta['sha256'],
        ];
    }

    /**
     * Store raw generated binary content (e.g. TCPDF Recommendation Letter / Certificate PDF).
     *
     * @return array{disk: string, storage_key: string, mime_type: string, extension: string, size_bytes: int, sha256: string}
     */
    public function storeBinary(string $contents, int $protocolId, string $extension = 'pdf', string $mimeType = 'application/pdf', ?string $disk = null): array
    {
        $targetDisk = $disk ?? $this->activeDisk();
        $ext = strtolower($extension);
        $storageKey = $this->generateProtocolKey($protocolId, $ext);

        Storage::disk($targetDisk)->put($storageKey, $contents, [
            'visibility' => 'private',
            'ContentType' => $mimeType,
        ]);

        return [
            'disk' => $targetDisk,
            'storage_key' => $storageKey,
            'mime_type' => $mimeType,
            'extension' => $ext,
            'size_bytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
        ];
    }

    /**
     * Generate a short-lived presigned PUT URL for direct browser -> Cloudflare R2 upload.
     *
     * @return array{url: string, headers: array<string, mixed>}
     */
    public function createPresignedPutUrl(string $storageKey, string $contentType): array
    {
        $ttl = (int) config('reo.uploads.presigned_put_ttl_minutes', 15);
        $result = Storage::disk('r2')->temporaryUploadUrl(
            $storageKey,
            now()->addMinutes($ttl),
            ['ContentType' => $contentType]
        );

        return [
            'url' => $result['url'],
            'headers' => array_merge($result['headers'] ?? [], [
                'Content-Type' => $contentType,
            ]),
        ];
    }

    /**
     * Generate a 5-minute private presigned GET URL when stored on Cloudflare R2.
     */
    public function createPresignedGetUrl(ProtocolDocument $document, bool $forceDownload = false): ?string
    {
        if (! $this->isR2Disk($document->disk)) {
            return null;
        }

        $ttl = (int) config('reo.uploads.signed_url_ttl_minutes', 5);
        $disposition = ($forceDownload || $document->isWord()) ? 'attachment' : 'inline';
        $safeName = $this->safeHeaderFilename($document->original_filename);

        return Storage::disk($document->disk)->temporaryUrl(
            $document->storage_key,
            now()->addMinutes($ttl),
            [
                'ResponseContentType' => $document->mime_type,
                'ResponseContentDisposition' => "{$disposition}; filename=\"{$safeName}\"",
            ]
        );
    }

    /**
     * Promote a completed StagedUpload into permanent protocol storage, cleaning staged object after commit.
     *
     * @return array{disk: string, storage_key: string}
     */
    public function promoteStagedUpload(StagedUpload $staged, int $protocolId): array
    {
        $disk = $staged->disk;
        $targetKey = $this->generateProtocolKey($protocolId, $staged->extension);

        if (! Storage::disk($disk)->exists($staged->storage_key)) {
            throw new RuntimeException('Staged upload file is missing from storage.');
        }

        Storage::disk($disk)->copy($staged->storage_key, $targetKey);

        $oldKey = $staged->storage_key;
        $this->deleteAfterCommit($disk, $oldKey);

        return [
            'disk' => $disk,
            'storage_key' => $targetKey,
        ];
    }

    /**
     * Stream a confidential document directly through Laravel with ETag and strict private cache headers.
     */
    public function streamDocument(ProtocolDocument $document, bool $forceDownload = false): StreamedResponse
    {
        $disk = Storage::disk($document->disk);

        if (! $disk->exists($document->storage_key)) {
            abort(404, 'Document file not found in secure storage.');
        }

        $disposition = ($forceDownload || (! $document->isPdf() && ! $document->isImage()))
            ? 'attachment'
            : 'inline';
        $safeFilename = $this->safeHeaderFilename($document->original_filename);
        $etag = '"' . ($document->sha256 ?: md5($document->storage_key . $document->size_bytes)) . '"';

        $headers = [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
            'Content-Length' => (string) $document->size_bytes,
            'Content-Disposition' => "{$disposition}; filename=\"{$safeFilename}\"",
            'Cache-Control' => 'private, max-age=300',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];

        return response()->stream(function () use ($disk, $document): void {
            $stream = $disk->readStream($document->storage_key);
            if ($stream === false) {
                return;
            }
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, $headers);
    }

    /**
     * Schedule physical object deletion STRICTLY after the enclosing DB transaction commits.
     */
    public function deleteAfterCommit(string $disk, string $storageKey): void
    {
        DB::afterCommit(function () use ($disk, $storageKey): void {
            $this->deleteNow($disk, $storageKey);
        });
    }

    public function deleteNow(string $disk, string $storageKey): void
    {
        try {
            if (Storage::disk($disk)->exists($storageKey)) {
                Storage::disk($disk)->delete($storageKey);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to delete storage object', [
                'disk' => $disk,
                'key' => $storageKey,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function sanitizeOriginalFilename(string $filename, string $fallbackExt = 'pdf'): string
    {
        $base = basename($filename);
        $clean = preg_replace('/[^\w.\- ()]+/u', '_', $base) ?: ('document.' . $fallbackExt);

        return Str::limit($clean, 240, '');
    }

    public function safeHeaderFilename(string $filename): string
    {
        $ascii = Str::ascii($filename);
        $clean = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', $ascii) ?: 'document';

        return trim(str_replace('"', '', $clean)) ?: 'document';
    }
}
