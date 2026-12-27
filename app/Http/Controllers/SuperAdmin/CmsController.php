<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreDownloadableResourceRequest;
use App\Http\Requests\SuperAdmin\UpdateCmsContentRequest;
use App\Http\Requests\SuperAdmin\UpdateDownloadableResourceRequest;
use App\Models\CmsContent;
use App\Models\DownloadableResource;
use App\Models\ProtocolAuditLog;
use App\Services\ProtocolStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

class CmsController extends Controller
{
    /**
     * @var list<string>
     */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * @var list<string>
     */
    private const RESOURCE_EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'];

    private const MAX_CMS_IMAGE_BYTES = 5 * 1024 * 1024;

    /**
     * Canonical editorial section ordering in the Super Admin CMS editor.
     *
     * @var list<string>
     */
    private const SECTION_ORDER = [
        'branding',
        'homepage',
        'resources',
        'legal',
        'footer',
        'auth',
        'instructions',
    ];

    /**
     * Canonical key ordering within each CMS section so fields mirror page reading order.
     *
     * @var list<string>
     */
    private const KEY_ORDER = [
        // Branding
        'website_logo',
        'office_acronym',
        'office_name',
        'university_name',
        // Homepage
        'hero_eyebrow',
        'hero_title',
        'hero_subtitle',
        'hero_image',
        'about_title',
        'about_description',
        'core_value_text',
        'mission_text',
        'vision_text',
        'goals_text',
        'purpose_image',
        'reviews_heading',
        'reviews_lead',
        'office_image',
        'join_title',
        'join_text',
        // Resources
        'resources_title',
        'resources_intro',
        // Legal
        'terms_effective_date',
        'terms_content',
        'privacy_effective_date',
        'privacy_content',
        // Footer
        'footer_about',
        'footer_address',
        'footer_hours',
        'footer_email',
        'footer_phone',
        'footer_facebook',
        // Auth
        'login_image',
    ];

    public function __construct(
        private readonly ProtocolStorageService $storage,
    ) {}

    public function index(): View
    {
        $keyRank = array_flip(self::KEY_ORDER);

        $cmsEntries = CmsContent::query()
            ->get()
            ->sortBy(static function (CmsContent $entry) use ($keyRank): array {
                $rank = $keyRank[$entry->key] ?? 9999;

                return [$entry->section, $rank, $entry->key];
            })
            ->values();

        $sections = $cmsEntries->groupBy('section');
        $contents = $cmsEntries->pluck('value', 'key');

        $orderedAllowedSections = collect(self::SECTION_ORDER)
            ->filter(static fn (string $sec): bool => in_array($sec, UpdateCmsContentRequest::ALLOWED_SECTIONS, true))
            ->values()
            ->all();

        $resources = DownloadableResource::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('super_admin.cms', [
            'cmsEntries' => $cmsEntries,
            'sections' => $sections,
            'contents' => $contents,
            'resources' => $resources,
            'allowedSections' => $orderedAllowedSections,
        ]);
    }

    public function update(UpdateCmsContentRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $existingEntries = CmsContent::query()->get()->keyBy('key');
        $updatedKeys = [];
        $newlyStoredPaths = [];
        $activeSection = $request->input('section');

        try {
            // Collect text/html values from nested `entries[key]` and allowlisted top-level fields
            $incomingText = [];
            foreach ((array) $request->input('entries', []) as $key => $val) {
                if (is_string($key) && $existingEntries->has($key) && ! $request->hasFile("images.{$key}")) {
                    $incomingText[$key] = is_scalar($val) ? (string) $val : '';
                }
            }

            foreach ($existingEntries as $key => $entry) {
                if ($entry->type === 'image') {
                    continue;
                }
                if (! array_key_exists($key, $incomingText) && $request->has($key) && ! $request->hasFile($key)) {
                    $val = $request->input($key);
                    $incomingText[$key] = is_scalar($val) ? (string) $val : '';
                }
            }

            // Collect image files from nested `images[key]` or allowlisted top-level file inputs
            /** @var array<string, UploadedFile> $incomingImages */
            $incomingImages = [];
            foreach ((array) $request->file('images', []) as $key => $file) {
                if (is_string($key) && $file instanceof UploadedFile && $existingEntries->has($key) && $existingEntries->get($key)->type === 'image') {
                    $incomingImages[$key] = $file;
                }
            }

            foreach ($existingEntries as $key => $entry) {
                if ($entry->type !== 'image' || array_key_exists($key, $incomingImages)) {
                    continue;
                }
                if ($request->hasFile($key) && $request->file($key) instanceof UploadedFile) {
                    $incomingImages[$key] = $request->file($key);
                }
            }

            // Validate & upload replacement CMS images before entering DB transaction
            $uploadedImagePaths = [];
            foreach ($incomingImages as $key => $file) {
                $path = $this->storeCmsImage($file);
                $uploadedImagePaths[$key] = $path;
                $newlyStoredPaths[] = $path;
            }

            DB::transaction(function () use ($request, $actor, $existingEntries, $incomingText, $uploadedImagePaths, &$updatedKeys): void {
                foreach ($incomingText as $key => $rawValue) {
                    /** @var CmsContent $entry */
                    $entry = $existingEntries->get($key);
                    $cleanValue = $entry->type === 'html'
                        ? $this->sanitizeRichHtml($rawValue)
                        : trim($rawValue);

                    if ($entry->value !== $cleanValue) {
                        $entry->update(['value' => $cleanValue]);
                        $updatedKeys[] = $key;
                    }
                }

                foreach ($uploadedImagePaths as $key => $newPath) {
                    /** @var CmsContent $entry */
                    $entry = $existingEntries->get($key);
                    $oldPath = (string) ($entry->value ?? '');

                    $entry->update(['value' => $newPath]);
                    $updatedKeys[] = $key;

                    $cleanOld = ltrim(str_replace('\\', '/', trim($oldPath)), '/');
                    if (str_starts_with($cleanOld, 'storage/cms/')) {
                        $relative = substr($cleanOld, strlen('storage/'));
                        $this->storage->deleteAfterCommit('public', $relative);
                    } elseif (str_starts_with($cleanOld, 'cms/')) {
                        $this->storage->deleteAfterCommit('public', $cleanOld);
                    }
                }

                if (! empty($updatedKeys)) {
                    ProtocolAuditLog::create([
                        'protocol_id' => null,
                        'user_id' => $actor?->id,
                        'action' => 'cms_updated',
                        'from_status' => null,
                        'to_status' => $request->input('section', 'all'),
                        'description' => sprintf('Updated %d CMS content item(s).', count($updatedKeys)),
                        'metadata' => ['updated_keys' => array_values(array_unique($updatedKeys))],
                        'ip_address' => $request->ip(),
                    ]);
                }

                DB::afterCommit(static function (): void {
                    Cache::forget('reo.cms.all');
                });
            });

            Cache::forget('reo.cms.all');
        } catch (InvalidArgumentException $e) {
            foreach ($newlyStoredPaths as $storedPath) {
                $relative = str_starts_with($storedPath, 'storage/') ? substr($storedPath, strlen('storage/')) : $storedPath;
                $this->storage->deleteNow('public', $relative);
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->back()->withInput()->with('cms_section', $activeSection)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            foreach ($newlyStoredPaths as $storedPath) {
                $relative = str_starts_with($storedPath, 'storage/') ? substr($storedPath, strlen('storage/')) : $storedPath;
                $this->storage->deleteNow('public', $relative);
            }

            throw $e;
        }

        $message = empty($updatedKeys)
            ? 'No CMS content changes were detected.'
            : sprintf('Updated %d CMS content item(s) successfully.', count(array_unique($updatedKeys)));

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'updated_keys' => array_values(array_unique($updatedKeys))]);
        }

        return redirect()
            ->route('super_admin.cms.index')
            ->with('cms_section', $activeSection)
            ->with('success', $message);
    }

    public function storeResource(StoreDownloadableResourceRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $stored = null;

        try {
            $stored = $this->storeResourceFile($file);

            $resource = DB::transaction(function () use ($request, $validated, $actor, $stored): DownloadableResource {
                $nextSort = array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                    ? (int) $validated['sort_order']
                    : ((int) DownloadableResource::query()->max('sort_order') + 1);

                $created = DownloadableResource::create([
                    'code' => $validated['code'] ?? null,
                    'title' => $validated['title'],
                    'description' => $validated['description'] ?? null,
                    'disk' => $stored['disk'],
                    'file_path' => $stored['file_path'],
                    'file_size' => $stored['file_size'],
                    'file_extension' => $stored['file_extension'],
                    'is_mandatory' => $request->boolean('is_mandatory', false),
                    'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                    'sort_order' => $nextSort,
                ]);

                ProtocolAuditLog::create([
                    'protocol_id' => null,
                    'user_id' => $actor?->id,
                    'action' => 'downloadable_resource_created',
                    'description' => sprintf('Uploaded downloadable resource "%s" (%s).', $created->title, $created->file_extension),
                    'metadata' => [
                        'resource_id' => $created->id,
                        'code' => $created->code,
                        'file_extension' => $created->file_extension,
                        'file_size' => $created->file_size,
                    ],
                    'ip_address' => $request->ip(),
                ]);

                return $created;
            });
        } catch (InvalidArgumentException $e) {
            if ($stored !== null) {
                $this->storage->deleteNow($stored['disk'], $stored['file_path']);
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($stored !== null) {
                $this->storage->deleteNow($stored['disk'], $stored['file_path']);
            }

            throw $e;
        }

        $message = "Downloadable resource \"{$resource->title}\" uploaded successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'resource' => $resource], 201);
        }

        return redirect()->route('super_admin.cms.index')->with('success', $message);
    }

    public function updateResource(UpdateDownloadableResourceRequest $request, DownloadableResource $resource): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();
        $stored = null;

        try {
            if ($request->hasFile('file') && $request->file('file') instanceof UploadedFile) {
                $stored = $this->storeResourceFile($request->file('file'));
            }

            DB::transaction(function () use ($request, $validated, $actor, $resource, $stored): void {
                $oldDisk = $resource->disk ?: 'public';
                $oldPath = $resource->file_path;

                $payload = [
                    'code' => array_key_exists('code', $validated) ? $validated['code'] : $resource->code,
                    'title' => $validated['title'],
                    'description' => array_key_exists('description', $validated)
                        ? $validated['description']
                        : $resource->description,
                    'is_mandatory' => $request->has('is_mandatory')
                        ? $request->boolean('is_mandatory')
                        : $resource->is_mandatory,
                    'is_active' => $request->has('is_active')
                        ? $request->boolean('is_active')
                        : $resource->is_active,
                    'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                        ? (int) $validated['sort_order']
                        : $resource->sort_order,
                ];

                if ($stored !== null) {
                    $payload['disk'] = $stored['disk'];
                    $payload['file_path'] = $stored['file_path'];
                    $payload['file_size'] = $stored['file_size'];
                    $payload['file_extension'] = $stored['file_extension'];
                }

                $resource->update($payload);

                if ($stored !== null && $oldPath && ! str_contains($oldPath, '..')) {
                    $this->storage->deleteAfterCommit($oldDisk, $oldPath);
                }

                ProtocolAuditLog::create([
                    'protocol_id' => null,
                    'user_id' => $actor?->id,
                    'action' => 'downloadable_resource_updated',
                    'description' => sprintf('Updated downloadable resource "%s".', $resource->title),
                    'metadata' => [
                        'resource_id' => $resource->id,
                        'file_replaced' => $stored !== null,
                    ],
                    'ip_address' => $request->ip(),
                ]);
            });
        } catch (InvalidArgumentException $e) {
            if ($stored !== null) {
                $this->storage->deleteNow($stored['disk'], $stored['file_path']);
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($stored !== null) {
                $this->storage->deleteNow($stored['disk'], $stored['file_path']);
            }

            throw $e;
        }

        $message = "Downloadable resource \"{$resource->title}\" updated successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'resource' => $resource->fresh()]);
        }

        return redirect()->route('super_admin.cms.index')->with('success', $message);
    }

    public function destroyResource(Request $request, DownloadableResource $resource): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $title = $resource->title;

        DB::transaction(function () use ($request, $actor, $resource): void {
            $disk = $resource->disk ?: 'public';
            $path = $resource->file_path;

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'downloadable_resource_deleted',
                'description' => sprintf('Deleted downloadable resource "%s".', $resource->title),
                'metadata' => [
                    'resource_id' => $resource->id,
                    'code' => $resource->code,
                ],
                'ip_address' => $request->ip(),
            ]);

            $resource->delete();

            if ($path && ! str_contains($path, '..')) {
                $this->storage->deleteAfterCommit($disk, $path);
            }
        });

        $message = "Downloadable resource \"{$title}\" deleted successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('super_admin.cms.index')->with('success', $message);
    }

    private function storeCmsImage(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $meta = $this->storage->validateLocalFile($file->getRealPath(), $ext, self::IMAGE_EXTENSIONS);

        if ($meta['size_bytes'] > self::MAX_CMS_IMAGE_BYTES) {
            throw new InvalidArgumentException('CMS image exceeds the 5 MB size limit.');
        }

        $filename = sprintf('%s.%s', (string) Str::uuid(), $meta['extension']);
        $storedPath = Storage::disk('public')->putFileAs('cms', $file, $filename, [
            'visibility' => 'public',
            'ContentType' => $meta['mime_type'],
        ]);

        if (! is_string($storedPath) || $storedPath === '') {
            throw new InvalidArgumentException('Unable to save uploaded CMS image to public storage.');
        }

        // Store with clean `storage/` prefix so both CmsContent::resolveImageUrl() and asset() render reliably
        return 'storage/' . ltrim(str_replace('\\', '/', $storedPath), '/');
    }

    /**
     * @return array{disk: string, file_path: string, file_size: string, file_extension: string}
     */
    private function storeResourceFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $meta = $this->storage->validateLocalFile($file->getRealPath(), $ext, self::RESOURCE_EXTENSIONS);

        $disk = 'public';
        $relativePath = sprintf('downloads/%s.%s', (string) Str::uuid(), $meta['extension']);

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw new InvalidArgumentException('Unable to read uploaded resource file.');
        }

        try {
            Storage::disk($disk)->put($relativePath, $stream, [
                'visibility' => 'public',
                'ContentType' => $meta['mime_type'],
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $bytes = $meta['size_bytes'];
        $formattedSize = $bytes >= 1048576
            ? number_format($bytes / 1048576, 2) . ' MB'
            : max(1, (int) round($bytes / 1024)) . ' KB';

        return [
            'disk' => $disk,
            'file_path' => $relativePath,
            'file_size' => $formattedSize,
            'file_extension' => strtoupper($meta['extension']),
        ];
    }

    private function sanitizeRichHtml(string $html): string
    {
        return CmsContent::sanitizeHtml($html);
    }
}
