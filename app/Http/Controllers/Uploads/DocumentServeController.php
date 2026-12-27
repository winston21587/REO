<?php

namespace App\Http\Controllers\Uploads;

use App\Http\Controllers\Controller;
use App\Models\ProtocolDocument;
use App\Services\ProtocolStorageService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentServeController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ProtocolStorageService $storage,
    ) {}

    public function serve(Request $request, ProtocolDocument $document): StreamedResponse|RedirectResponse|JsonResponse|Response
    {
        $document->loadMissing(['protocol', 'requirement']);

        $forceDownload = $request->boolean('download');
        $wantsMeta = $request->boolean('meta');

        if ($forceDownload) {
            $this->authorize('download', $document);
        } else {
            $this->authorize('view', $document);
        }

        $canDownload = $request->user()->can('download', $document);

        if ($this->storage->isR2Disk($document->disk)) {
            $presignedUrl = $this->storage->createPresignedGetUrl($document, $forceDownload);

            if ($presignedUrl === null) {
                abort(404, 'Unable to generate secure document link.');
            }

            $isWord = $document->isWord();
            $officeEmbedUrl = ($isWord && ! $forceDownload)
                ? 'https://view.officeapps.live.com/op/embed.aspx?src=' . urlencode($presignedUrl)
                : null;

            $previewMode = $isWord
                ? 'office_online'
                : ($document->isPdf() ? 'pdf' : ($document->isImage() ? 'image' : 'download_only'));

            if ($wantsMeta || $request->expectsJson()) {
                return response()->json([
                    'url' => $presignedUrl,
                    'office_embed_url' => $officeEmbedUrl,
                    'preview_mode' => $previewMode,
                    'is_signed_public_url' => true,
                    'can_download' => $canDownload,
                ], 200, [
                    'Cache-Control' => 'no-store, private',
                ]);
            }

            return redirect()
                ->away($presignedUrl)
                ->header('Cache-Control', 'no-store, private');
        }

        $previewMode = $document->isPdf()
            ? 'pdf'
            : ($document->isImage() ? 'image' : 'download_only');

        if ($wantsMeta || $request->expectsJson()) {
            return response()->json([
                'url' => route('documents.serve', $document),
                'office_embed_url' => null,
                'preview_mode' => $previewMode,
                'is_signed_public_url' => false,
                'can_download' => $canDownload,
            ], 200, [
                'Cache-Control' => 'no-store, private',
            ]);
        }

        $etag = '"' . ($document->sha256 ?: md5($document->storage_key . $document->size_bytes)) . '"';
        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));

        if ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag)) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=300',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return $this->storage->streamDocument($document, $forceDownload);
    }
}
