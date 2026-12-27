<?php

namespace App\Providers;

use App\Enums\ProtocolStatus;
use App\Enums\UserRole;
use App\Models\CmsContent;
use App\Models\ErrorReport;
use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\ProtocolReviewerAssignment;
use App\Models\User;
use App\Models\UserNotification;
use App\Policies\MeetingPolicy;
use App\Policies\ProtocolDocumentPolicy;
use App\Policies\ProtocolPolicy;
use App\Policies\UserManagementPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Harden SQLite against concurrent read/write lock contention (e.g. parallel document previews)
        if (config('database.default') === 'sqlite') {
            try {
                DB::connection('sqlite')->statement('PRAGMA busy_timeout = 5000;');
                DB::connection('sqlite')->statement('PRAGMA journal_mode = WAL;');
                DB::connection('sqlite')->statement('PRAGMA synchronous = NORMAL;');
            } catch (\Throwable) {
                // Ignore if SQLite database file is unavailable during bootstrap or maintenance
            }
        }

        // Register explicit authorization policies
        Gate::policy(Protocol::class, ProtocolPolicy::class);
        Gate::policy(ProtocolDocument::class, ProtocolDocumentPolicy::class);
        Gate::policy(Meeting::class, MeetingPolicy::class);
        Gate::policy(User::class, UserManagementPolicy::class);

        // Safe global view composer (never crashes error views if DB is unreachable;
        // request-scoped memoization avoids stale data across requests in tests/workers)
        View::composer('*', function ($view): void {
            $requestKey = app()->bound('request') ? spl_object_id(request()) : 0;

            // 1. Cached CMS contents (memoized per HTTP request)
            static $cmsByRequest = [];
            if (! array_key_exists($requestKey, $cmsByRequest)) {
                $cmsByRequest = [];
                try {
                    $cmsByRequest[$requestKey] = Cache::remember('reo.cms.all', 300, function () {
                        if (! Schema::hasTable('cms_contents')) {
                            return collect();
                        }

                        return CmsContent::query()->pluck('value', 'key');
                    });
                } catch (\Throwable) {
                    $cmsByRequest[$requestKey] = collect();
                }
            }
            $view->with('cms', $cmsByRequest[$requestKey]);

            if (! Auth::check()) {
                return;
            }

            $user = Auth::user();
            $userId = (int) $user->id;
            $userMemoKey = $requestKey . ':' . $userId;

            // 2. Per-request authenticated user notifications
            static $notificationsMemo = [];
            if (! array_key_exists($userMemoKey, $notificationsMemo)) {
                $notificationsMemo = [];
                try {
                    $items = UserNotification::query()
                        ->where('user_id', $userId)
                        ->latest('created_at')
                        ->limit(10)
                        ->get();

                    $unread = UserNotification::query()
                        ->where('user_id', $userId)
                        ->where('is_read', false)
                        ->count();

                    $notificationsMemo[$userMemoKey] = [
                        'items' => $items,
                        'unread' => $unread,
                    ];
                } catch (\Throwable) {
                    $notificationsMemo[$userMemoKey] = [
                        'items' => collect(),
                        'unread' => 0,
                    ];
                }
            }

            $view->with('headerNotifications', $notificationsMemo[$userMemoKey]['items'])
                ->with('unreadCount', $notificationsMemo[$userMemoKey]['unread']);

            // 3. Role-specific sidebar badge counts (mutually exclusive canonical states, zero double-counting)
            static $sidebarMemo = [];
            if ($user->hasRole(UserRole::Admin, UserRole::Chair, UserRole::SuperAdmin)) {
                $staffKey = $requestKey . ':staff:' . ($user->hasRole(UserRole::SuperAdmin) ? 'super_admin' : 'staff');
                if (! array_key_exists($staffKey, $sidebarMemo)) {
                    $sidebarMemo = [];
                    $openErrorReports = 0;

                    if ($user->hasRole(UserRole::SuperAdmin)) {
                        try {
                            if (Schema::hasTable('error_reports')) {
                                $openErrorReports = ErrorReport::query()
                                    ->where('status', ErrorReport::STATUS_OPEN)
                                    ->count();
                            }
                        } catch (\Throwable) {
                            $openErrorReports = 0;
                        }
                    }

                    try {
                        $statusCounts = Protocol::query()
                            ->selectRaw('status, COUNT(*) as total')
                            ->groupBy('status')
                            ->pluck('total', 'status');

                        $get = static fn (ProtocolStatus $s): int => (int) ($statusCounts[$s->value] ?? 0);

                        $intakePending = $get(ProtocolStatus::PendingIntake)
                            + $get(ProtocolStatus::Incomplete)
                            + $get(ProtocolStatus::IncompleteResubmitted);

                        $awaitingHardcopy = $get(ProtocolStatus::AwaitingHardcopy);
                        $chairClassify = $get(ProtocolStatus::AwaitingClassification);
                        $needsReviewer = $get(ProtocolStatus::NeedsReviewer);
                        $underReview = $get(ProtocolStatus::UnderReview);
                        $revisionPrecheck = $get(ProtocolStatus::RevisionSubmitted);
                        $reviewingRevisions = $get(ProtocolStatus::ReviewingRevisions);
                        $waitingForRevision = $get(ProtocolStatus::WaitingForRevision);
                        $chairDecide = $get(ProtocolStatus::ReadyForChairDecision);

                        // Mutually exclusive active pipeline (excludes intakePending and terminal states)
                        $pipelineActive = $awaitingHardcopy
                            + $chairClassify
                            + $needsReviewer
                            + $underReview
                            + $revisionPrecheck
                            + $reviewingRevisions
                            + $waitingForRevision
                            + $chairDecide;

                        $sidebarMemo[$staffKey] = [
                            // Canonical required sidebar badge keys
                            'intakePending' => $intakePending,
                            'pipelineActive' => $pipelineActive,
                            'revisionPrecheck' => $revisionPrecheck,
                            'chairClassify' => $chairClassify,
                            'chairDecide' => $chairDecide,
                            'reviewerPending' => 0,
                            'openErrorReports' => $openErrorReports,

                            // Detailed non-overlapping stage breakdowns
                            'awaitingHardcopy' => $awaitingHardcopy,
                            'awaitingClassification' => $chairClassify,
                            'needsReviewer' => $needsReviewer,
                            'underReview' => $underReview,
                            'reviewingRevisions' => $reviewingRevisions,
                            'waitingForRevision' => $waitingForRevision,
                            'readyForChair' => $chairDecide,
                            'chairDeskTotal' => $chairClassify + $chairDecide,
                            'approved' => $get(ProtocolStatus::Approved),
                            'disapproved' => $get(ProtocolStatus::Disapproved),

                            // Legacy-key aliases for convenience
                            'intakeQueue' => $intakePending,
                            'revisionPreCheck' => $revisionPrecheck,
                        ];
                    } catch (\Throwable) {
                        $sidebarMemo[$staffKey] = [
                            'intakePending' => 0,
                            'pipelineActive' => 0,
                            'revisionPrecheck' => 0,
                            'chairClassify' => 0,
                            'chairDecide' => 0,
                            'reviewerPending' => 0,
                            'chairDeskTotal' => 0,
                            'openErrorReports' => $openErrorReports,
                        ];
                    }
                }

                $view->with('sidebarCounts', $sidebarMemo[$staffKey]);
            } elseif ($user->hasRole(UserRole::Reviewer)) {
                $reviewerKey = $requestKey . ':reviewer:' . $userId;
                if (! array_key_exists($reviewerKey, $sidebarMemo)) {
                    $sidebarMemo = [];
                    try {
                        $reviewerPending = ProtocolReviewerAssignment::query()
                            ->where('reviewer_id', $userId)
                            ->whereIn('status', ['assigned', 'in_progress'])
                            ->whereHas('protocol', static function ($q): void {
                                $q->whereIn('status', [
                                    ProtocolStatus::UnderReview->value,
                                    ProtocolStatus::ReviewingRevisions->value,
                                ]);
                            })
                            ->count();

                        $sidebarMemo[$reviewerKey] = [
                            'intakePending' => 0,
                            'pipelineActive' => 0,
                            'revisionPrecheck' => 0,
                            'chairClassify' => 0,
                            'chairDecide' => 0,
                            'reviewerPending' => $reviewerPending,
                        ];
                    } catch (\Throwable) {
                        $sidebarMemo[$reviewerKey] = [
                            'intakePending' => 0,
                            'pipelineActive' => 0,
                            'revisionPrecheck' => 0,
                            'chairClassify' => 0,
                            'chairDecide' => 0,
                            'reviewerPending' => 0,
                        ];
                    }
                }

                $view->with('sidebarCounts', $sidebarMemo[$reviewerKey]);
            }
        });
    }
}
