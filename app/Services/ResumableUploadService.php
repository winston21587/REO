<?php

namespace App\Services;

use App\Enums\DocumentScope;
use App\Models\DocumentRequirement;
use App\Models\StagedUpload;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ResumableUploadService
{
    public function __construct(
        private readonly ProtocolStorageService $storage,
    ) {}

    /**
     * Initialize a resumable upload (R2 presigned PUT or local chunked).
     *
     * @param  array{
     *     original_filename: string,
     *     size_bytes: int,
     *     mime_type?: ?string,
     *     document_requirement_id?: ?int,
     *     protocol_id?: ?int,
     *     slot_label?: ?string,
     *     role_scope?: ?string
     * }  $payload
     * @return array<string, mixed>
     */
    public function initUpload(User $user, array $payload): array
    {
        $originalName = trim((string) ($payload['original_filename'] ?? ''));
        $sizeBytes = (int) ($payload['size_bytes'] ?? 0);
        $maxBytes = (int) config('reo.uploads.max_file_size_bytes', 25 * 1024 * 1024);

        if ($originalName === '' || $sizeBytes <= 0) {
            throw new InvalidArgumentException('Valid filename and positive file size are required.');
        }

        if ($sizeBytes > $maxBytes) {
            $maxMb = (int) config('reo.uploads.max_file_size_mb', 25);
            throw new InvalidArgumentException("File exceeds the {$maxMb} MB maximum size limit.");
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedMimeMap = config('reo.uploads.allowed_mimes_by_extension', []);

        if ($extension === '' || ! array_key_exists($extension, $allowedMimeMap)) {
            throw new InvalidArgumentException("File extension .{$extension} is not permitted.");
        }

        $requirement = null;
        if (! empty($payload['document_requirement_id'])) {
            $requirement = DocumentRequirement::findOrFail((int) $payload['document_requirement_id']);
            $allowedForSlot = $requirement->allowedExtensions();
            if (! in_array($extension, $allowedForSlot, true)) {
                throw new InvalidArgumentException(
                    "Slot \"{$requirement->name}\" only accepts: " . strtoupper(implode(', ', $allowedForSlot)) . '.'
                );
            }
        }

        $roleScope = DocumentScope::tryFrom((string) ($payload['role_scope'] ?? ''))
            ?? DocumentScope::ResearcherSubmission;

        $slotLabel = trim((string) ($payload['slot_label'] ?? ''))
            ?: ($requirement?->name ?? $roleScope->label());

        $disk = $this->storage->activeDisk();
        $isR2 = $this->storage->isR2Disk($disk);
        $token = (string) Str::uuid();
        $storageKey = $this->storage->generateStagedKey($user->id, $token, $extension);
        $ttlHours = (int) config('reo.uploads.staged_ttl_hours', 24);

        $chunkSize = $isR2
            ? (int) config('reo.uploads.r2_chunk_size_bytes', 4 * 1024 * 1024)
            : (int) config('reo.uploads.local_chunk_size_bytes', 2 * 1024 * 1024);

        $totalChunks = $isR2 ? 1 : max(1, (int) ceil($sizeBytes / $chunkSize));
        $mimeType = $this->canonicalMimeForExtension($extension, $payload['mime_type'] ?? null);

        $staged = StagedUpload::create([
            'token' => $token,
            'user_id' => $user->id,
            'protocol_id' => $payload['protocol_id'] ?? null,
            'document_requirement_id' => $requirement?->id,
            'slot_label' => $slotLabel,
            'role_scope' => $roleScope,
            'disk' => $disk,
            'storage_key' => $storageKey,
            'upload_mode' => $isR2 ? 'presigned_put' : 'chunked',
            'original_filename' => $this->storage->sanitizeOriginalFilename($originalName, $extension),
            'mime_type' => $mimeType,
            'extension' => $extension,
            'size_bytes' => $sizeBytes,
            'total_chunks' => $totalChunks,
            'uploaded_chunks' => [],
            'status' => 'pending',
            'expires_at' => now()->addHours($ttlHours),
        ]);

        if ($isR2) {
            $presigned = $this->storage->createPresignedPutUrl($storageKey, $mimeType);

            return [
                'token' => $staged->token,
                'mode' => 'presigned_put',
                'upload_url' => $presigned['url'],
                'headers' => $presigned['headers'],
                'chunk_size' => $chunkSize,
                'total_chunks' => 1,
                'expires_at' => $staged->expires_at->toIso8601String(),
            ];
        }

        return [
            'token' => $staged->token,
            'mode' => 'chunked',
            'chunk_url_template' => "/api/uploads/{$staged->token}/chunk/{index}",
            'chunk_size' => $chunkSize,
            'total_chunks' => $totalChunks,
            'expires_at' => $staged->expires_at->toIso8601String(),
        ];
    }

    /**
     * Store a single binary chunk for local chunked uploads.
     *
     * @return array{token: string, index: int, uploaded_chunks: list<int>, total_chunks: int}
     */
    public function storeChunk(StagedUpload $staged, int $index, string $rawBytes): array
    {
        if ($staged->status !== 'pending' || $staged->isExpired()) {
            throw new InvalidArgumentException('Staged upload session is no longer active.');
        }

        if ($staged->upload_mode !== 'chunked') {
            throw new InvalidArgumentException('Chunk uploads are only accepted for chunked sessions.');
        }

        if ($index < 0 || $index >= $staged->total_chunks) {
            throw new InvalidArgumentException("Invalid chunk index {$index}.");
        }

        $maxChunk = (int) config('reo.uploads.local_chunk_size_bytes', 2 * 1024 * 1024) + 65536;
        if (strlen($rawBytes) === 0 || strlen($rawBytes) > $maxChunk) {
            throw new InvalidArgumentException('Chunk payload is empty or exceeds maximum chunk size.');
        }

        $chunkDir = $this->chunkDirectory($staged->token);
        File::ensureDirectoryExists($chunkDir, 0755);

        $chunkPath = $chunkDir . DIRECTORY_SEPARATOR . "{$index}.part";
        if (file_put_contents($chunkPath, $rawBytes, LOCK_EX) === false) {
            throw new RuntimeException('Failed to persist upload chunk.');
        }

        $uploaded = collect((array) $staged->uploaded_chunks)
            ->map(static fn ($i) => (int) $i)
            ->push($index)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $staged->forceFill(['uploaded_chunks' => $uploaded])->save();

        return [
            'token' => $staged->token,
            'index' => $index,
            'uploaded_chunks' => $uploaded,
            'total_chunks' => $staged->total_chunks,
        ];
    }

    /**
     * Stitch chunks (local) or verify object (R2), inspect binary finfo MIME + SHA-256, and mark completed.
     */
    public function completeUpload(StagedUpload $staged, ?string $expectedSha256 = null): StagedUpload
    {
        if ($staged->status === 'completed') {
            return $staged;
        }

        if ($staged->status !== 'pending' || $staged->isExpired()) {
            throw new InvalidArgumentException('Staged upload session expired or cannot be completed.');
        }

        $allowedExtensions = $staged->requirement?->allowedExtensions();
        $tmpDir = storage_path('app/private/tmp');
        File::ensureDirectoryExists($tmpDir, 0755);
        $tmpFile = $tmpDir . DIRECTORY_SEPARATOR . $staged->token . '.tmp';

        try {
            if ($staged->upload_mode === 'chunked') {
                $this->stitchChunksToFile($staged, $tmpFile);
                $meta = $this->storage->validateLocalFile($tmpFile, $staged->extension, $allowedExtensions);

                if ($expectedSha256 !== null && $expectedSha256 !== '' && ! hash_equals(strtolower($expectedSha256), $meta['sha256'])) {
                    throw new InvalidArgumentException('Uploaded file checksum mismatch. Please retry upload.');
                }

                $stream = fopen($tmpFile, 'rb');
                if ($stream === false) {
                    throw new RuntimeException('Failed to read assembled upload.');
                }

                try {
                    Storage::disk($staged->disk)->put($staged->storage_key, $stream, [
                        'visibility' => 'private',
                        'ContentType' => $meta['mime_type'],
                    ]);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                $this->removeChunkDirectory($staged->token);
            } else {
                // Verify direct-to-R2 object exists, within size limit, and passes binary finfo check
                $r2 = Storage::disk($staged->disk);
                if (! $r2->exists($staged->storage_key)) {
                    throw new InvalidArgumentException('Uploaded file was not found in cloud storage.');
                }

                $remoteSize = (int) $r2->size($staged->storage_key);
                $maxBytes = (int) config('reo.uploads.max_file_size_bytes', 25 * 1024 * 1024);
                if ($remoteSize <= 0 || $remoteSize > $maxBytes) {
                    $this->storage->deleteNow($staged->disk, $staged->storage_key);
                    throw new InvalidArgumentException('Uploaded cloud object failed size verification.');
                }

                $readStream = $r2->readStream($staged->storage_key);
                $writeStream = fopen($tmpFile, 'wb');
                if ($readStream === false || $writeStream === false) {
                    throw new RuntimeException('Failed to verify uploaded cloud object.');
                }
                try {
                    stream_copy_to_stream($readStream, $writeStream);
                } finally {
                    fclose($readStream);
                    fclose($writeStream);
                }

                try {
                    $meta = $this->storage->validateLocalFile($tmpFile, $staged->extension, $allowedExtensions);
                } catch (\Throwable $validationError) {
                    $this->storage->deleteNow($staged->disk, $staged->storage_key);
                    throw $validationError;
                }

                if ($expectedSha256 !== null && $expectedSha256 !== '' && ! hash_equals(strtolower($expectedSha256), $meta['sha256'])) {
                    $this->storage->deleteNow($staged->disk, $staged->storage_key);
                    throw new InvalidArgumentException('Uploaded file checksum mismatch.');
                }
            }

            $staged->forceFill([
                'mime_type' => $meta['mime_type'],
                'size_bytes' => $meta['size_bytes'],
                'sha256' => $meta['sha256'],
                'status' => 'completed',
            ])->save();

            return $staged->refresh();
        } finally {
            if (is_file($tmpFile)) {
                @unlink($tmpFile);
            }
        }
    }

    public function cancelUpload(StagedUpload $staged): void
    {
        $this->removeChunkDirectory($staged->token);
        $this->storage->deleteNow($staged->disk, $staged->storage_key);

        $staged->forceFill(['status' => 'cancelled'])->save();
    }

    public function cleanupExpired(): int
    {
        $cleaned = 0;

        StagedUpload::expired()->chunkById(100, function ($uploads) use (&$cleaned): void {
            foreach ($uploads as $staged) {
                try {
                    $this->removeChunkDirectory($staged->token);
                    $this->storage->deleteNow($staged->disk, $staged->storage_key);
                    $staged->forceFill(['status' => 'expired'])->save();
                    $cleaned++;
                } catch (\Throwable $e) {
                    Log::warning('Failed cleaning expired staged upload', [
                        'staged_id' => $staged->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });

        return $cleaned;
    }

    private function stitchChunksToFile(StagedUpload $staged, string $destinationPath): void
    {
        $chunkDir = $this->chunkDirectory($staged->token);
        $out = fopen($destinationPath, 'wb');
        if ($out === false) {
            throw new RuntimeException('Cannot create staging destination file.');
        }

        try {
            for ($i = 0; $i < $staged->total_chunks; $i++) {
                $part = $chunkDir . DIRECTORY_SEPARATOR . "{$i}.part";
                if (! is_file($part)) {
                    throw new InvalidArgumentException("Missing upload chunk {$i} of {$staged->total_chunks}.");
                }

                $in = fopen($part, 'rb');
                if ($in === false) {
                    throw new RuntimeException("Unable to read chunk {$i}.");
                }

                try {
                    stream_copy_to_stream($in, $out);
                } finally {
                    fclose($in);
                }
            }
        } finally {
            fclose($out);
        }
    }

    private function chunkDirectory(string $token): string
    {
        return storage_path('app/private/chunks/' . preg_replace('/[^a-zA-Z0-9\-]/', '', $token));
    }

    private function removeChunkDirectory(string $token): void
    {
        $dir = $this->chunkDirectory($token);
        if (is_dir($dir)) {
            File::deleteDirectory($dir);
        }
    }

    private function canonicalMimeForExtension(string $extension, ?string $fallback): string
    {
        return match ($extension) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => $fallback ?: 'application/octet-stream',
        };
    }
}
