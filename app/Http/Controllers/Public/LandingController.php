<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\DocumentRequirement;
use App\Models\DownloadableResource;
use App\Models\ResearchCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LandingController extends Controller
{
    public function index(): View
    {
        $downloadables = DownloadableResource::active()->get();
        $requirements = DocumentRequirement::active()->get();
        $categoriesByClassification = ResearchCategory::active()
            ->get()
            ->groupBy('classification');
        $officeSchedules = $this->resolveWeeklySchedules();

        return view('public.landing', [
            'downloadables' => $downloadables,
            'requirements' => $requirements,
            'categoriesByClassification' => $categoriesByClassification,
            'officeSchedules' => $officeSchedules,
        ]);
    }

    public function mobileApp(): View
    {
        return view('public.mobile_app');
    }

    public function downloadResource(DownloadableResource $resource): StreamedResponse
    {
        abort_unless($resource->is_active, 404, 'Resource is no longer available.');

        $rawPath = (string) $resource->file_path;
        if ($rawPath === '' || str_contains($rawPath, '..') || str_contains($rawPath, "\0")) {
            abort(403, 'Invalid resource path.');
        }

        $diskName = in_array($resource->disk, ['public', 'private', 'local'], true)
            ? $resource->disk
            : 'public';

        $normalizedPath = ltrim(str_replace('\\', '/', $rawPath), '/');
        $disk = Storage::disk($diskName);

        if (! $disk->exists($normalizedPath)) {
            abort(404, 'Requested resource file could not be found.');
        }

        $ext = strtolower($resource->file_extension ?: pathinfo($normalizedPath, PATHINFO_EXTENSION) ?: 'bin');
        $baseTitle = Str::slug($resource->code ? "{$resource->code}-{$resource->title}" : $resource->title);
        $downloadName = ($baseTitle !== '' ? $baseTitle : 'reo-resource') . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);
        $safeHeaderName = trim(str_replace(['"', "\r", "\n", ';', '\\'], '', Str::ascii($downloadName))) ?: 'reo-resource.pdf';

        $mimeType = $disk->mimeType($normalizedPath) ?: 'application/octet-stream';

        return response()->stream(function () use ($disk, $normalizedPath): void {
            $stream = $disk->readStream($normalizedPath);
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
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => "attachment; filename=\"{$safeHeaderName}\"",
            'Cache-Control' => 'public, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Load active weekly submission and revision schedules from `office_schedules`
     * with a graceful default fallback if the table is not migrated yet.
     *
     * @return Collection<int, array{day_range: string, activity_title: string, activity_type: string, time_window: string, notes: string}>
     */
    private function resolveWeeklySchedules(): Collection
    {
        $scheduleModel = 'App\\Models\\OfficeSchedule';

        try {
            if (! class_exists($scheduleModel) || ! Schema::hasTable('office_schedules')) {
                return collect($this->defaultWeeklySchedules());
            }

            $rows = Cache::remember('reo.office_schedules.active', 300, static function () use ($scheduleModel): array {
                return $scheduleModel::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->map(static fn ($row): array => [
                        'day_range' => (string) $row->day_range,
                        'activity_title' => (string) $row->activity_title,
                        'activity_type' => (string) ($row->activity_type ?? 'other'),
                        'time_window' => (string) $row->time_window,
                        'notes' => (string) ($row->notes ?? ''),
                    ])
                    ->values()
                    ->all();
            });

            if (empty($rows)) {
                return collect($this->defaultWeeklySchedules());
            }

            return collect($rows);
        } catch (\Throwable) {
            return collect($this->defaultWeeklySchedules());
        }
    }

    /**
     * @return list<array{day_range: string, activity_title: string, activity_type: string, time_window: string, notes: string}>
     */
    private function defaultWeeklySchedules(): array
    {
        return [
            [
                'day_range' => 'Monday to Wednesday',
                'activity_title' => 'Application Submission',
                'activity_type' => 'submission',
                'time_window' => '8:00 AM to 5:00 PM',
                'notes' => 'New research protocol intake, document screening, and hardcopy submission.',
            ],
            [
                'day_range' => 'Thursday to Friday',
                'activity_title' => 'Revision Submission',
                'activity_type' => 'revision',
                'time_window' => '8:00 AM to 5:00 PM',
                'notes' => 'Submission of revised protocols, modification follow-ups, and compliance re-checks.',
            ],
            [
                'day_range' => 'Saturday',
                'activity_title' => 'Inquiries & Clearance Claiming',
                'activity_type' => 'claiming',
                'time_window' => '10:00 AM to 3:00 PM',
                'notes' => 'Office release of Ethics Clearance Certificates and general researcher inquiries.',
            ],
        ];
    }
}
