@props([
    'title' => 'WMSU REO Portal',
    'subtitle' => null,
])

@php
    use App\Enums\UserRole;
    use Illuminate\Support\Facades\Route;

    $user = auth()->user();
    $role = $user?->role instanceof UserRole
        ? $user->role
        : UserRole::tryFrom((string) ($user?->role ?? ''));

    $counts = is_array($sidebarCounts ?? null) ? $sidebarCounts : [];
    $unread = (int) ($unreadCount ?? 0);

    $intakePending = (int) ($counts['intakePending'] ?? 0);
    $pipelineActive = (int) ($counts['pipelineActive'] ?? 0);
    $revisionPrecheck = (int) ($counts['revisionPrecheck'] ?? 0);
    $chairClassify = (int) ($counts['chairClassify'] ?? 0);
    $chairDecide = (int) ($counts['chairDecide'] ?? 0);
    $chairDeskTotal = (int) ($counts['chairDeskTotal'] ?? ($chairClassify + $chairDecide));
    $reviewerPending = (int) ($counts['reviewerPending'] ?? 0);
    $openErrorReports = (int) ($counts['openErrorReports'] ?? 0);

    $currentTab = (string) request()->query('tab', '');
    $logoPath = method_exists(\App\Models\CmsContent::class, 'resolveImageUrl')
        ? (\App\Models\CmsContent::resolveImageUrl($cms['website_logo'] ?? null, 'images/reoc-nobg.png') ?? asset('images/reoc-nobg.png'))
        : (($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png'));

    $roleLabel = match ($role) {
        UserRole::Admin => 'REO Secretariat',
        UserRole::Chair => 'Committee Chair',
        UserRole::Reviewer => 'Ethics Reviewer',
        UserRole::SuperAdmin => 'Super Administrator',
        UserRole::Researcher => 'Researcher',
        default => 'Research Ethics Office',
    };

    $navItems = match ($role) {
        UserRole::Researcher => [
            [
                'label' => 'My Protocols',
                'short' => 'Protocols',
                'route' => 'researcher.dashboard',
                'href' => Route::has('researcher.dashboard') ? route('researcher.dashboard') : '/researcher/dashboard',
                'active' => request()->routeIs('researcher.dashboard', 'researcher.protocols.show'),
                'badge' => 0,
                'icon' => 'ledger',
            ],
            [
                'label' => 'Submit Protocol',
                'short' => 'Submit',
                'route' => 'researcher.protocols.create',
                'href' => Route::has('researcher.protocols.create') ? route('researcher.protocols.create') : '/researcher/protocols/create',
                'active' => request()->routeIs('researcher.protocols.create'),
                'badge' => 0,
                'icon' => 'plus',
            ],
            [
                'label' => 'Notifications',
                'short' => 'Alerts',
                'route' => 'notifications.index',
                'href' => Route::has('notifications.index') ? route('notifications.index') : '/notifications',
                'active' => request()->routeIs('notifications.*'),
                'badge' => $unread,
                'icon' => 'bell',
            ],
            [
                'label' => 'Account Settings',
                'short' => 'Account',
                'route' => 'account.settings',
                'href' => Route::has('account.settings') ? route('account.settings') : '/account/settings',
                'active' => request()->routeIs('account.*'),
                'badge' => 0,
                'icon' => 'settings',
            ],
        ],
        UserRole::Reviewer => [
            [
                'label' => 'Review Queue',
                'short' => 'Queue',
                'route' => 'reviewer.dashboard',
                'href' => Route::has('reviewer.dashboard') ? route('reviewer.dashboard') : '/reviewer/dashboard',
                'active' => request()->routeIs('reviewer.dashboard', 'reviewer.protocols.*'),
                'badge' => $reviewerPending,
                'icon' => 'clipboard',
            ],
            [
                'label' => 'Committee Meetings',
                'short' => 'Meetings',
                'route' => 'reviewer.meetings.index',
                'href' => Route::has('reviewer.meetings.index') ? route('reviewer.meetings.index') : '/reviewer/meetings',
                'active' => request()->routeIs('reviewer.meetings.*'),
                'badge' => 0,
                'icon' => 'calendar',
            ],
            [
                'label' => 'Notifications',
                'short' => 'Alerts',
                'route' => 'notifications.index',
                'href' => Route::has('notifications.index') ? route('notifications.index') : '/notifications',
                'active' => request()->routeIs('notifications.*'),
                'badge' => $unread,
                'icon' => 'bell',
            ],
            [
                'label' => 'Account Settings',
                'short' => 'Account',
                'route' => 'account.settings',
                'href' => Route::has('account.settings') ? route('account.settings') : '/account/settings',
                'active' => request()->routeIs('account.*'),
                'badge' => 0,
                'icon' => 'settings',
            ],
        ],
        UserRole::Admin => [
            [
                'label' => 'Intake Ledger',
                'short' => 'Intake',
                'route' => 'secretariat.intake',
                'href' => Route::has('secretariat.intake') ? route('secretariat.intake') : '/secretariat/intake',
                'active' => request()->routeIs('secretariat.intake*'),
                'badge' => $intakePending,
                'icon' => 'inbox',
            ],
            [
                'label' => 'Protocol Pipeline',
                'short' => 'Pipeline',
                'route' => 'secretariat.pipeline',
                'href' => Route::has('secretariat.pipeline') ? route('secretariat.pipeline') : '/secretariat/pipeline',
                'active' => request()->routeIs('secretariat.pipeline', 'secretariat.protocols.*') && $currentTab !== 'revision_submitted',
                'badge' => $pipelineActive,
                'icon' => 'ledger',
            ],
            [
                'label' => 'Revision Pre-Check',
                'short' => 'Revisions',
                'route' => 'secretariat.pipeline',
                'href' => Route::has('secretariat.pipeline') ? route('secretariat.pipeline', ['tab' => 'revision_submitted']) : '/secretariat/pipeline?tab=revision_submitted',
                'active' => request()->routeIs('secretariat.pipeline') && $currentTab === 'revision_submitted',
                'badge' => $revisionPrecheck,
                'icon' => 'revision',
            ],
            [
                'label' => 'Meetings & Agenda',
                'short' => 'Meetings',
                'route' => 'secretariat.meetings.index',
                'href' => Route::has('secretariat.meetings.index') ? route('secretariat.meetings.index') : '/secretariat/meetings',
                'active' => request()->routeIs('secretariat.meetings.*'),
                'badge' => 0,
                'icon' => 'calendar',
            ],
            [
                'label' => 'Weekly Schedule',
                'short' => 'Schedule',
                'route' => 'secretariat.schedule.index',
                'href' => Route::has('secretariat.schedule.index') ? route('secretariat.schedule.index') : '#',
                'active' => request()->routeIs('secretariat.schedule.*'),
                'badge' => 0,
                'icon' => 'calendar',
            ],
            [
                'label' => 'Analytics & Exports',
                'short' => 'Analytics',
                'route' => 'secretariat.analytics',
                'href' => Route::has('secretariat.analytics') ? route('secretariat.analytics') : '/secretariat/analytics',
                'active' => request()->routeIs('secretariat.analytics*'),
                'badge' => 0,
                'icon' => 'chart',
            ],
            [
                'label' => 'Researcher Directory',
                'short' => 'Directory',
                'route' => 'secretariat.directory.index',
                'href' => Route::has('secretariat.directory.index') ? route('secretariat.directory.index') : '/secretariat/researchers',
                'active' => request()->routeIs('secretariat.directory.*'),
                'badge' => 0,
                'icon' => 'users',
            ],
            [
                'label' => 'Account Settings',
                'short' => 'Account',
                'route' => 'account.settings',
                'href' => Route::has('account.settings') ? route('account.settings') : '/account/settings',
                'active' => request()->routeIs('account.*'),
                'badge' => 0,
                'icon' => 'settings',
            ],
        ],
        UserRole::Chair => [
            [
                'label' => 'Signatory Desk',
                'short' => 'Desk',
                'route' => 'chair.desk',
                'href' => Route::has('chair.desk') ? route('chair.desk') : '/chair/desk',
                'active' => request()->routeIs('chair.desk', 'chair.protocols.*') && ! in_array($currentTab, ['awaiting_classification', 'ready_for_chair_decision'], true),
                'badge' => $chairDeskTotal,
                'icon' => 'stamp',
            ],
            [
                'label' => 'Classification Queue',
                'short' => 'Classify',
                'route' => 'chair.desk',
                'href' => Route::has('chair.desk') ? route('chair.desk', ['tab' => 'awaiting_classification']) : '/chair/desk?tab=awaiting_classification',
                'active' => request()->routeIs('chair.desk') && $currentTab === 'awaiting_classification',
                'badge' => $chairClassify,
                'icon' => 'clipboard',
            ],
            [
                'label' => 'Ready for Verdict',
                'short' => 'Verdict',
                'route' => 'chair.desk',
                'href' => Route::has('chair.desk') ? route('chair.desk', ['tab' => 'ready_for_chair_decision']) : '/chair/desk?tab=ready_for_chair_decision',
                'active' => request()->routeIs('chair.desk') && $currentTab === 'ready_for_chair_decision',
                'badge' => $chairDecide,
                'icon' => 'gavel',
            ],
            [
                'label' => 'Board Meetings',
                'short' => 'Meetings',
                'route' => 'chair.meetings.index',
                'href' => Route::has('chair.meetings.index') ? route('chair.meetings.index') : '/chair/meetings',
                'active' => request()->routeIs('chair.meetings.*'),
                'badge' => 0,
                'icon' => 'calendar',
            ],
            [
                'label' => 'Account Settings',
                'short' => 'Account',
                'route' => 'account.settings',
                'href' => Route::has('account.settings') ? route('account.settings') : '/account/settings',
                'active' => request()->routeIs('account.*'),
                'badge' => 0,
                'icon' => 'settings',
            ],
        ],
        UserRole::SuperAdmin => [
            [
                'label' => 'Accounts & Roles',
                'short' => 'Accounts',
                'route' => 'super_admin.accounts.index',
                'href' => Route::has('super_admin.accounts.index') ? route('super_admin.accounts.index') : '/super-admin/accounts',
                'active' => request()->routeIs('super_admin.accounts*'),
                'badge' => 0,
                'icon' => 'users',
            ],
            [
                'label' => 'Category Fees',
                'short' => 'Fees',
                'route' => 'super_admin.fees.index',
                'href' => Route::has('super_admin.fees.index') ? route('super_admin.fees.index') : '/super-admin/fees',
                'active' => request()->routeIs('super_admin.fees.*'),
                'badge' => 0,
                'icon' => 'currency',
            ],
            [
                'label' => 'Requirements Matrix',
                'short' => 'Matrix',
                'route' => 'super_admin.requirements.index',
                'href' => Route::has('super_admin.requirements.index') ? route('super_admin.requirements.index') : '/super-admin/requirements',
                'active' => request()->routeIs('super_admin.requirements.*'),
                'badge' => 0,
                'icon' => 'clipboard',
            ],
            [
                'label' => 'Academic Structure',
                'short' => 'Academics',
                'route' => 'super_admin.academics.index',
                'href' => Route::has('super_admin.academics.index') ? route('super_admin.academics.index') : '/super-admin/academics',
                'active' => request()->routeIs('super_admin.academics.*'),
                'badge' => 0,
                'icon' => 'building',
            ],
            [
                'label' => 'CMS & Resources',
                'short' => 'CMS',
                'route' => 'super_admin.cms.index',
                'href' => Route::has('super_admin.cms.index') ? route('super_admin.cms.index') : '/super-admin/cms',
                'active' => request()->routeIs('super_admin.cms.*'),
                'badge' => 0,
                'icon' => 'document',
            ],
            [
                'label' => 'Weekly Schedule',
                'short' => 'Schedule',
                'route' => 'secretariat.schedule.index',
                'href' => Route::has('secretariat.schedule.index') ? route('secretariat.schedule.index') : '#',
                'active' => request()->routeIs('secretariat.schedule.*'),
                'badge' => 0,
                'icon' => 'calendar',
            ],
            [
                'label' => 'Crash Reports',
                'short' => 'Crashes',
                'route' => 'super_admin.error_reports.index',
                'href' => Route::has('super_admin.error_reports.index') ? route('super_admin.error_reports.index') : '#',
                'active' => request()->routeIs('super_admin.error_reports.*'),
                'badge' => $openErrorReports,
                'icon' => 'bug',
            ],
            [
                'label' => 'Audit Logs & KPIs',
                'short' => 'Audit',
                'route' => 'super_admin.audit_logs.index',
                'href' => Route::has('super_admin.audit_logs.index') ? route('super_admin.audit_logs.index') : '/super-admin/audit-logs',
                'active' => request()->routeIs('super_admin.audit_logs.*'),
                'badge' => 0,
                'icon' => 'audit',
            ],
            [
                'label' => 'Account Settings',
                'short' => 'Account',
                'route' => 'account.settings',
                'href' => Route::has('account.settings') ? route('account.settings') : '/account/settings',
                'active' => request()->routeIs('account.*'),
                'badge' => 0,
                'icon' => 'settings',
            ],
        ],
        default => [
            [
                'label' => 'Dashboard',
                'short' => 'Home',
                'route' => 'dashboard',
                'href' => Route::has('dashboard') ? route('dashboard') : '/dashboard',
                'active' => request()->routeIs('dashboard'),
                'badge' => 0,
                'icon' => 'ledger',
            ],
            [
                'label' => 'Account Settings',
                'short' => 'Account',
                'route' => 'account.settings',
                'href' => Route::has('account.settings') ? route('account.settings') : '/account/settings',
                'active' => request()->routeIs('account.*'),
                'badge' => 0,
                'icon' => 'settings',
            ],
        ],
    };

    // 4 primary destinations for the APK-ready mobile bottom bar (plus Menu drawer trigger)
    $bottomNavItems = match ($role) {
        UserRole::SuperAdmin => [
            $navItems[0], // Accounts
            $navItems[1], // Fees
            $navItems[6], // Crash Reports
            $navItems[7], // Audit
        ],
        default => array_slice($navItems, 0, 4),
    };

    $initials = $user
        ? strtoupper(mb_substr((string) $user->first_name, 0, 1) . mb_substr((string) $user->last_name, 0, 1))
        : 'RE';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#8B0000">
    <meta name="color-scheme" content="light">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="reo-error-report-url" content="{{ Route::has('error_reports.store') ? route('error_reports.store') : url('/error-reports') }}">
    <title>{{ $title }} | WMSU REO Portal</title>
    <link rel="icon" type="image/png" href="{{ $logoPath }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <script>
        try {
            if (localStorage.getItem('reo_sidebar_collapsed') === '1') {
                document.documentElement.classList.add('reo-sidebar-is-collapsed');
            }
        } catch (e) {}
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
</head>
<body class="bg-parchment text-ink antialiased">
    <div x-data="reoShell()" class="reo-shell">
        {{-- Mobile Navigation Scrim --}}
        <div
            x-show="mobileSidebarOpen"
            x-cloak
            x-transition:enter="transition-opacity duration-200 reo-ease-out"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-150 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="closeMobileSidebar()"
            class="reo-sidebar-scrim lg:hidden"
            aria-hidden="true"
        ></div>

        {{-- Unified Obsidian Crimson Sidebar --}}
        <aside
            class="reo-sidebar reo-safe-top reo-safe-bottom fixed inset-y-0 left-0 z-40 flex flex-col max-w-[85vw] shrink-0 -translate-x-full lg:sticky lg:top-0 lg:z-30 lg:h-dvh lg:max-w-none lg:translate-x-0"
            :class="mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            aria-label="Primary portal navigation"
        >
            {{-- Institutional Brand Header --}}
            <div class="reo-sidebar-brand flex items-center justify-between gap-2 h-[60px] px-4 border-b border-obsidian-border shrink-0">
                <a
                    href="{{ Route::has('dashboard') ? route('dashboard') : '/' }}"
                    class="flex items-center gap-3 min-w-0"
                >
                    <img
                        src="{{ $logoPath }}"
                        alt="WMSU Research Ethics Office Seal"
                        width="36"
                        height="36"
                        class="w-9 h-9 object-contain shrink-0 rounded-full bg-white/5 ring-1 ring-white/10 p-0.5"
                    >
                    <div class="reo-sidebar-label min-w-0">
                        <div class="font-heading text-sm font-bold tracking-tight text-white truncate">
                            WMSU REO
                        </div>
                        <div class="text-[11px] font-medium text-obsidian-muted truncate">
                            {{ $roleLabel }}
                        </div>
                    </div>
                </a>

                <button
                    type="button"
                    @click="closeMobileSidebar()"
                    class="reo-touch-target inline-flex items-center justify-center rounded-lg text-obsidian-muted hover:text-white hover:bg-obsidian-hover lg:hidden transition-colors duration-150"
                    aria-label="Close navigation menu"
                >
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Role-Adaptive Navigation Links --}}
            <nav class="reo-sidebar-nav flex-1 overflow-y-auto overscroll-contain px-3 py-4 space-y-1 no-scrollbar" aria-label="Portal sections">
                @foreach ($navItems as $item)
                    <a
                        href="{{ $item['href'] }}"
                        @click="closeMobileSidebar()"
                        title="{{ $item['label'] }}"
                        @class([
                            'reo-nav-item relative',
                            'reo-nav-item-active' => $item['active'],
                        ])
                    >
                        <span class="shrink-0" aria-hidden="true">
                            @switch($item['icon'])
                                @case('inbox')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z" />
                                    </svg>
                                    @break
                                @case('plus')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                    </svg>
                                    @break
                                @case('bell')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                                    </svg>
                                    @break
                                @case('clipboard')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" />
                                    </svg>
                                    @break
                                @case('revision')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                    </svg>
                                    @break
                                @case('calendar')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                    </svg>
                                    @break
                                @case('chart')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                    </svg>
                                    @break
                                @case('users')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                    </svg>
                                    @break
                                @case('stamp')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0 1 18 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3 1.5 1.5 3-3.75" />
                                    </svg>
                                    @break
                                @case('gavel')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0 0 12 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 0 1-2.031.352 5.988 5.988 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971Zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 0 1-2.031.352 5.989 5.989 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971Z" />
                                    </svg>
                                    @break
                                @case('currency')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" />
                                    </svg>
                                    @break
                                @case('building')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0 0 12 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75Z" />
                                    </svg>
                                    @break
                                @case('document')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                    @break
                                @case('bug')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                    </svg>
                                    @break
                                @case('audit')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                    </svg>
                                    @break
                                @case('settings')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                                    </svg>
                                    @break
                                @default
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                                    </svg>
                            @endswitch
                        </span>

                        <span class="reo-sidebar-label flex-1 truncate">
                            {{ $item['label'] }}
                        </span>

                        @if ($item['badge'] > 0)
                            <span
                                @class([
                                    'reo-nav-badge inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full text-[11px] font-bold reo-tabular shrink-0',
                                    'bg-white text-crimson' => $item['active'],
                                    'bg-crimson text-white' => ! $item['active'],
                                ])
                            >
                                {{ $item['badge'] > 99 ? '99+' : $item['badge'] }}
                            </span>
                        @endif
                    </a>
                @endforeach
            </nav>

            {{-- Sidebar Footer: Authenticated User Summary, Issue Report, Mobile Sign-Out & Desktop Collapse Toggle --}}
            <div class="reo-sidebar-footer border-t border-obsidian-border p-3 space-y-2 shrink-0">
                @if ($user)
                    <div class="reo-sidebar-user flex items-center gap-2.5 px-2 py-1.5 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-crimson text-white text-xs font-bold flex items-center justify-center shrink-0">
                            {{ $initials }}
                        </div>
                        <div class="reo-sidebar-label min-w-0 flex-1">
                            <p class="text-xs font-semibold text-white truncate" title="{{ $user->full_name }}">
                                {{ $user->full_name }}
                            </p>
                            <p class="text-[11px] text-obsidian-muted truncate" title="{{ $user->email }}">
                                {{ $user->email }}
                            </p>
                        </div>
                    </div>
                @endif

                <button
                    type="button"
                    @click="closeMobileSidebar(); window.reoReportIssue({ source: 'portal-sidebar' })"
                    title="Report an issue to Super Admin"
                    aria-label="Report an issue to Super Admin"
                    class="reo-sidebar-footer-btn flex w-full items-center justify-center lg:justify-start gap-2 min-h-[40px] lg:min-h-[38px] px-2.5 rounded-lg text-xs font-medium text-obsidian-muted hover:text-white hover:bg-obsidian-hover transition-colors duration-150"
                >
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                    <span class="reo-sidebar-label truncate">Report Issue</span>
                </button>

                @if (Route::has('logout'))
                    <form method="POST" action="{{ route('logout') }}" class="lg:hidden">
                        @csrf
                        <button
                            type="submit"
                            class="flex w-full items-center justify-center gap-2 min-h-[44px] px-3 rounded-lg bg-obsidian-hover text-white text-sm font-semibold hover:bg-crimson transition-colors duration-150"
                        >
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                            </svg>
                            <span>Sign Out</span>
                        </button>
                    </form>
                @endif

                <button
                    type="button"
                    @click="toggleDesktopSidebar()"
                    class="reo-sidebar-footer-btn hidden lg:flex w-full items-center justify-center gap-2 min-h-[38px] px-2.5 rounded-lg text-xs font-medium text-obsidian-muted hover:text-white hover:bg-obsidian-hover transition-colors duration-150"
                    :title="sidebarCollapsed ? 'Expand navigation sidebar' : 'Collapse navigation sidebar'"
                    :aria-label="sidebarCollapsed ? 'Expand navigation sidebar' : 'Collapse navigation sidebar'"
                >
                    <svg
                        class="reo-sidebar-collapse-icon w-4 h-4 shrink-0 transition-transform duration-200 reo-ease-out"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.75"
                        aria-hidden="true"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5" />
                    </svg>
                    <span class="reo-sidebar-label">Collapse Sidebar</span>
                </button>
            </div>
        </aside>

        {{-- Primary Content Stage --}}
        <div class="flex-1 min-w-0 flex flex-col">
            {{-- Slim Sticky Utility Topbar (< 80px, APK Safe-Area Aware) --}}
            <header class="reo-topbar px-3 sm:px-6 lg:px-8 gap-2 sm:gap-3">
                <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                    <button
                        type="button"
                        @click="toggleMobileSidebar()"
                        class="reo-btn-icon lg:hidden shrink-0"
                        aria-label="Open navigation menu"
                    >
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>

                    <div class="min-w-0 flex-1">
                        <h1 class="font-heading text-sm sm:text-lg font-bold text-ink truncate leading-tight" title="{{ $title }}">
                            {{ $title }}
                        </h1>
                        @if ($subtitle)
                            <p class="text-xs text-ink-muted truncate hidden sm:block mt-0.5" title="{{ $subtitle }}">
                                {{ $subtitle }}
                            </p>
                        @endif
                    </div>
                </div>

                <div class="flex items-center gap-1 sm:gap-2 shrink-0">
                    @isset($actions)
                        <div class="flex items-center gap-1.5 sm:gap-2">
                            {{ $actions }}
                        </div>
                    @endisset

                    <x-ui.notification-bell />

                    @if (Route::has('account.settings'))
                        <a
                            href="{{ route('account.settings') }}"
                            class="reo-btn-icon hidden sm:inline-flex"
                            title="Account Settings"
                            aria-label="Account Settings"
                        >
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>
                        </a>
                    @endif

                    @if (Route::has('logout'))
                        <form method="POST" action="{{ route('logout') }}" class="hidden lg:inline-flex">
                            @csrf
                            <button
                                type="submit"
                                class="reo-btn reo-btn-ghost reo-btn-sm text-ink-secondary hover:text-crimson"
                                title="Sign Out"
                            >
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                                </svg>
                                <span>Sign Out</span>
                            </button>
                        </form>
                    @endif
                </div>
            </header>

            {{-- Workspace Content Container (Bottom Clearance for Mobile Bottom Bar) --}}
            <main class="reo-page-enter flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6 pb-24 lg:pb-8 min-w-0">
                {{ $slot }}
            </main>

            <footer class="hidden lg:flex border-t border-hairline/70 bg-surface-card/70 px-6 lg:px-8 py-3 text-xs text-ink-muted items-center justify-between gap-2">
                <span>Western Mindanao State University Research Ethics Office</span>
                <div class="flex items-center gap-4">
                    <button
                        type="button"
                        @click="window.reoReportIssue({ source: 'portal-footer' })"
                        class="text-ink-muted hover:text-crimson transition-colors duration-150"
                    >
                        Report Issue
                    </button>
                    <span class="reo-tabular text-ink-subtle">WMSU REO Portal</span>
                </div>
            </footer>
        </div>

        {{-- APK-Ready Mobile Bottom Navigation Bar (< lg) --}}
        <nav
            class="reo-bottom-nav lg:hidden"
            aria-label="Mobile quick navigation"
        >
            <div class="grid grid-cols-5 items-stretch max-w-lg mx-auto px-1">
                @foreach ($bottomNavItems as $item)
                    <a
                        href="{{ $item['href'] }}"
                        @class([
                            'reo-bottom-nav-item',
                            'reo-bottom-nav-item-active' => $item['active'],
                        ])
                        aria-current="{{ $item['active'] ? 'page' : 'false' }}"
                    >
                        <span class="reo-bottom-nav-pill relative" aria-hidden="true">
                            @switch($item['icon'])
                                @case('inbox')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z" />
                                    </svg>
                                    @break
                                @case('plus')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                    </svg>
                                    @break
                                @case('bell')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                                    </svg>
                                    @break
                                @case('clipboard')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" />
                                    </svg>
                                    @break
                                @case('revision')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                    </svg>
                                    @break
                                @case('calendar')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                    </svg>
                                    @break
                                @case('stamp')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0 1 18 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3 1.5 1.5 3-3.75" />
                                    </svg>
                                    @break
                                @case('gavel')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0 0 12 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 0 1-2.031.352 5.988 5.988 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971Zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 0 1-2.031.352 5.989 5.989 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971Z" />
                                    </svg>
                                    @break
                                @case('users')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                    </svg>
                                    @break
                                @case('currency')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" />
                                    </svg>
                                    @break
                                @case('bug')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                    </svg>
                                    @break
                                @case('audit')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                    </svg>
                                    @break
                                @case('settings')
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                                    </svg>
                                    @break
                                @default
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                                    </svg>
                            @endswitch

                            @if ($item['badge'] > 0)
                                <span class="absolute -top-0.5 right-0.5 inline-flex items-center justify-center min-w-[16px] h-4 px-1 rounded-full bg-crimson text-white text-[10px] font-bold leading-none reo-tabular">
                                    {{ $item['badge'] > 99 ? '99+' : $item['badge'] }}
                                </span>
                            @endif
                        </span>
                        <span class="truncate max-w-full px-0.5">{{ $item['short'] ?? $item['label'] }}</span>
                    </a>
                @endforeach

                {{-- 5th Slot: Full Menu Drawer Trigger --}}
                <button
                    type="button"
                    @click="toggleMobileSidebar()"
                    class="reo-bottom-nav-item"
                    :class="mobileSidebarOpen ? 'reo-bottom-nav-item-active' : ''"
                    :aria-expanded="mobileSidebarOpen.toString()"
                    aria-label="Open full navigation menu"
                >
                    <span class="reo-bottom-nav-pill" aria-hidden="true">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </span>
                    <span>Menu</span>
                </button>
            </div>
        </nav>
    </div>

    {{-- Global Report Issue Modal (Submits to POST /error-reports for Super Admin triage) --}}
    <div
        x-data
        x-show="$store.errorReport.open"
        x-cloak
        class="fixed inset-0 z-[80] flex items-center justify-center p-4 sm:p-6"
        role="dialog"
        aria-modal="true"
        aria-labelledby="reo-error-report-title"
    >
        <div
            x-show="$store.errorReport.open"
            x-transition:enter="transition-opacity duration-200 reo-ease-out"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-150 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="$store.errorReport.close()"
            class="reo-modal-backdrop"
            aria-hidden="true"
        ></div>

        <div
            x-show="$store.errorReport.open"
            x-transition:enter="transition-[opacity,transform] duration-200 reo-ease-out"
            x-transition:enter-start="opacity-0 scale-[0.97] translate-y-1"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition-[opacity,transform] duration-150 ease-in"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-[0.97] translate-y-1"
            class="reo-modal p-6"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="reo-error-report-title" class="font-heading text-lg font-bold text-ink">
                        Report an Issue
                    </h2>
                    <p class="mt-0.5 text-xs text-ink-muted">
                        Send technical diagnostics and details directly to the Super Admin team.
                    </p>
                </div>
                <button
                    type="button"
                    @click="$store.errorReport.close()"
                    class="reo-btn-icon !min-w-[36px] !min-h-[36px] -mr-1 -mt-1 shrink-0"
                    aria-label="Close issue report modal"
                >
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <template x-if="$store.errorReport.submitted">
                <div class="mt-5 space-y-4">
                    <div class="reo-callout reo-callout-emerald space-y-1.5">
                        <p class="text-sm font-semibold text-status-approved">Report sent to Super Admin</p>
                        <p class="text-xs text-ink-secondary leading-relaxed">
                            Your issue has been logged with the current page context for investigation.
                        </p>
                        <p x-show="$store.errorReport.referenceCode" class="pt-1">
                            <span class="text-xs text-ink-muted mr-1.5">Reference:</span>
                            <span class="reo-code" x-text="$store.errorReport.referenceCode"></span>
                        </p>
                    </div>
                    <div class="flex justify-end">
                        <button type="button" @click="$store.errorReport.close()" class="reo-btn reo-btn-primary">
                            Done
                        </button>
                    </div>
                </div>
            </template>

            <template x-if="!$store.errorReport.submitted">
                <form @submit.prevent="$store.errorReport.submit()" class="mt-4 space-y-4">
                    <div class="reo-panel-muted !py-2.5 !px-3 space-y-0.5">
                        <span class="block text-[11px] font-bold uppercase tracking-wider text-ink-muted">Captured Page URL</span>
                        <p class="text-xs font-mono text-ink-secondary truncate" :title="$store.errorReport.url" x-text="$store.errorReport.url"></p>
                    </div>

                    <div>
                        <label for="reo-error-report-message" class="reo-label">Error / Issue Summary</label>
                        <input
                            id="reo-error-report-message"
                            type="text"
                            x-model="$store.errorReport.errorMessage"
                            placeholder="e.g. PDF preview failed to load or button did not respond"
                            class="reo-input"
                            maxlength="500"
                        >
                    </div>

                    <div>
                        <label for="reo-error-report-notes" class="reo-label">What were you trying to do? (Optional)</label>
                        <textarea
                            id="reo-error-report-notes"
                            x-model="$store.errorReport.userNotes"
                            rows="3"
                            placeholder="Share steps to reproduce or any error text you saw..."
                            class="reo-textarea"
                            maxlength="2000"
                        ></textarea>
                    </div>

                    <p x-show="$store.errorReport.submitError" x-cloak class="reo-error-text" x-text="$store.errorReport.submitError"></p>

                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-1">
                        <button
                            type="button"
                            @click="$store.errorReport.close()"
                            :disabled="$store.errorReport.submitting"
                            class="reo-btn reo-btn-secondary w-full sm:w-auto"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="$store.errorReport.submitting"
                            class="reo-btn reo-btn-primary w-full sm:w-auto"
                        >
                            <span x-show="$store.errorReport.submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                            <span x-text="$store.errorReport.submitting ? 'Sending...' : 'Send Report'"></span>
                        </button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <x-ui.confirm-modal />
    <x-ui.toast-stack />
</body>
</html>
