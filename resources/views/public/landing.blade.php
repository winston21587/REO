@php
    use App\Models\CmsContent;

    $logoPath = CmsContent::resolveImageUrl($cms['website_logo'] ?? null, 'images/reoc-nobg.png');
    $wmsuSealPath = CmsContent::resolveImageUrl('images/wmsu-logo-hd.png', 'images/reoc-nobg.png');
    $heroImage = CmsContent::resolveImageUrl($cms['hero_image'] ?? $cms['hero_image_1'] ?? null, 'images/wmsu1.jpg');
    $purposeImage = CmsContent::resolveImageUrl($cms['purpose_image'] ?? null, 'images/purpose_img_1.png');
    $officeImage = CmsContent::resolveImageUrl($cms['office_image'] ?? $cms['hero_image_3'] ?? null, 'images/wmsu3.jpg');

    $officeAcronym = $cms['office_acronym'] ?? 'WMSU REO';
    $officeName = $cms['office_name'] ?? 'Research Ethics Office';
    $universityName = $cms['university_name'] ?? 'Western Mindanao State University';

    $heroEyebrow = $cms['hero_eyebrow'] ?? 'PHREB-Accredited Ethics Board / ISO 9001:2015 QMS / Office of RESEL';
    $heroTitle = $cms['hero_title'] ?? $cms['hero_title_1'] ?? 'Western Mindanao State University Research Ethics Office';
    $heroSubtitle = $cms['hero_subtitle'] ?? $cms['hero_text_1'] ?? 'Safeguarding the dignity, rights, and welfare of human participants and animal subjects through PHREB-accredited ethical review.';

    $aboutTitle = $cms['about_title'] ?? $cms['purpose_title'] ?? 'Upholding Ethical Standards';
    $aboutDescription = $cms['about_description'] ?? 'Operating under the Office of Research Extension Services and External Linkages (RESEL), the WMSU Research Ethics Office provides independent, PHREB-aligned ethical oversight for academic and institutional studies involving human participants and animal subjects, guided by NEGRIHP 2022 and ISO 9001:2015 QMS standards.';
    $coreValueText = $cms['core_value_text'] ?? $cms['purpose_text'] ?? 'Safeguarding the welfare of participants.';
    $missionText = $cms['mission_text'] ?? 'WMSU-REO safeguards the general welfare of human participants and animal subjects in the conduct of research.';
    $visionText = $cms['vision_text'] ?? 'To be an accredited board instituted to conduct ethics review in various fields of research involving human and animal subjects.';
    $goalsText = $cms['goals_text'] ?? 'Conduct a quality and standard ethical review process for all research involving human participants and animal subjects across WMSU and partner institutions.';

    $reviewsHeading = $cms['reviews_heading'] ?? 'What REO Reviews';
    $reviewsLead = $cms['reviews_lead'] ?? 'Protocols involving human participants or animal subjects are classified by the REO Chair into 3 review pathways based on risk profile and participant vulnerability.';

    $joinTitle = $cms['join_title'] ?? 'Partner with the Research Ethics Office';
    $joinText = $cms['join_text'] ?? 'Faculty, students, and external researchers conducting human-participant or animal-subject studies may access the WMSU REO Portal to submit protocols, monitor review milestones, and obtain official Ethics Clearance.';
    $resourcesTitle = $cms['resources_title'] ?? 'Official REO Forms & Reference';
    $resourcesIntro = $cms['resources_intro'] ?? 'Download official WMSU REO application forms, review fee schedules, and answers to common ethics review questions.';

    $footerAbout = $cms['footer_about'] ?? $cms['footer_description'] ?? 'Safeguarding the rights and welfare of human participants and animal subjects in research through ethical review and compliance at Western Mindanao State University.';
    $footerAddress = $cms['footer_address'] ?? "2nd Floor, Research Center Building (Campus A), Western Mindanao State University\nNormal Road, Baliwasan, Zamboanga City 7000, Philippines";
    $footerEmail = $cms['footer_email'] ?? 'reo@wmsu.edu.ph';
    $footerPhone = $cms['footer_phone'] ?? '0997 632 3622 / (062) 991-1771';
    $footerHours = $cms['footer_hours'] ?? 'Monday to Friday: 8:00 AM to 6:00 PM (Lunch: 12:00 PM to 1:00 PM) | Saturday: 10:00 AM to 3:00 PM';
    $footerFacebook = $cms['footer_facebook'] ?? 'https://www.facebook.com/profile.php?id=100066732383288';

    $weeklySchedules = $officeSchedules ?? collect();

    $principles = [
        [
            'title' => 'Respect for Autonomy',
            'summary' => 'Protecting voluntary informed consent, personal privacy, and the self-determination of every participant throughout a study.',
        ],
        [
            'title' => 'Beneficence & Welfare',
            'summary' => 'Ensuring research designs minimize physical, psychological, and social harm while upholding clear scholarly value.',
        ],
        [
            'title' => 'Justice & Integrity',
            'summary' => 'Maintaining fair participant selection, independent double-blind peer evaluation, and transparent institutional accountability.',
        ],
    ];

    $reviewPathways = [
        [
            'code' => 'EX',
            'name' => 'Exempt Review',
            'summary' => 'Minimal-risk studies using anonymized existing datasets, public observations, or routine educational assessments.',
            'detail' => 'Verified by the Research Ethics Office Chair for formal Certificate of Exemption issuance.',
        ],
        [
            'code' => 'ER',
            'name' => 'Expedited Review',
            'summary' => 'Studies posing no more than minimal risk to non-vulnerable adult participants with standard informed consent procedures.',
            'detail' => 'Evaluated independently by assigned ethics reviewers under double-blind SOP 4.3 prior to Chair determination.',
        ],
        [
            'code' => 'FR',
            'name' => 'Full Board Review',
            'summary' => 'Studies involving vulnerable populations, sensitive inquiries, clinical interventions, or greater than minimal risk.',
            'detail' => 'Reviewed by primary evaluators and deliberated in formal Research Ethics Office board meetings.',
        ],
    ];

    $faqs = [
        [
            'question' => 'What is the purpose of an ethics review?',
            'answer' => 'Research ethics review ensures that studies involving human participants or animal subjects adhere to national and international ethical standards, protect participant rights and welfare, and uphold academic integrity.',
        ],
        [
            'question' => 'Who is eligible to submit a research proposal to WMSU REO?',
            'answer' => 'WMSU faculty members, undergraduate and graduate students, university staff, and authorized external researchers conducting studies with or within the university may apply for ethics clearance.',
        ],
        [
            'question' => 'How long does the ethics review process typically take?',
            'answer' => 'Review timelines generally span 2 to 4 weeks depending on the assigned review pathway (Exempt, Expedited, or Full Board) and the completeness of submitted documents.',
        ],
        [
            'question' => 'How do researchers track status and receive clearance?',
            'answer' => 'Registered investigators track every review milestone through the WMSU REO Portal, receive email and in-portal notices, and claim official signed clearance certificates at the Research Ethics Office once approved.',
        ],
    ];
@endphp

<x-layouts.guest
    :title="$officeAcronym . ' | ' . $officeName"
    :description="$heroSubtitle"
>
    {{-- Institutional Navigation Bar (< 80px, Responsive Mobile Drawer) --}}
    <header
        x-data="{ mobileMenuOpen: false }"
        @keydown.escape.window="mobileMenuOpen = false"
        class="sticky top-0 z-30 reo-safe-top bg-surface-card/95 backdrop-blur-md shadow-[0_1px_0_rgba(28,25,23,0.06)]"
    >
        <div class="max-w-7xl mx-auto h-16 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-3 min-w-0">
                <img
                    src="{{ $logoPath }}"
                    alt="{{ $universityName }} {{ $officeName }} Seal"
                    width="38"
                    height="38"
                    class="w-9 h-9 object-contain shrink-0"
                >
                <div class="min-w-0">
                    <div class="font-heading text-sm sm:text-base font-extrabold tracking-tight text-ink truncate">
                        {{ $officeAcronym }}
                    </div>
                    <div class="text-[11px] font-medium text-ink-muted truncate hidden sm:block">
                        {{ $officeName }}
                    </div>
                </div>
            </a>

            <nav class="hidden lg:flex items-center gap-5 xl:gap-6 text-sm font-medium text-ink-secondary" aria-label="Primary navigation">
                <a href="#about" class="hover:text-crimson transition-colors duration-150">About</a>
                <a href="#reviews" class="hover:text-crimson transition-colors duration-150">Reviews</a>
                <a href="#workflow" class="hover:text-crimson transition-colors duration-150">Process</a>
                <a href="#schedule" class="hover:text-crimson transition-colors duration-150">Schedule</a>
                <a href="#forms" class="hover:text-crimson transition-colors duration-150">Forms</a>
                <a href="{{ route('public.mobile_app') }}" class="hover:text-crimson transition-colors duration-150">Mobile App</a>
                <a href="#contact" class="hover:text-crimson transition-colors duration-150">Contact</a>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                @auth
                    <a href="{{ route('dashboard') }}" class="reo-btn reo-btn-primary reo-btn-sm sm:min-h-[40px]">
                        Open Portal
                    </a>
                @else
                    <a href="{{ route('login') }}" class="hidden sm:inline-flex reo-btn reo-btn-ghost reo-btn-sm">
                        Sign In
                    </a>
                    <a href="{{ route('register') }}" class="hidden sm:inline-flex reo-btn reo-btn-primary reo-btn-sm">
                        Create Account
                    </a>
                    <a href="{{ route('login') }}" class="sm:hidden reo-btn reo-btn-primary reo-btn-sm">
                        Sign In
                    </a>
                @endauth

                <button
                    type="button"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                    class="reo-btn-icon lg:hidden"
                    :aria-expanded="mobileMenuOpen.toString()"
                    aria-label="Toggle site navigation"
                >
                    <svg x-show="!mobileMenuOpen" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                    <svg x-show="mobileMenuOpen" x-cloak class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Responsive Mobile Navigation Drawer --}}
        <div
            x-show="mobileMenuOpen"
            x-cloak
            x-transition:enter="transition-[opacity,transform] duration-200 reo-ease-out"
            x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition-[opacity,transform] duration-150 ease-in"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-2"
            class="lg:hidden bg-surface-card text-ink shadow-ledger-overlay border-t border-hairline-subtle"
        >
            <div class="max-w-7xl mx-auto px-4 py-4 space-y-1">
                <a href="#about" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">About the Office</a>
                <a href="#mandate" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">Mandate &amp; Principles</a>
                <a href="#reviews" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">What REO Reviews</a>
                <a href="#workflow" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">Assessment Process</a>
                <a href="#schedule" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">Weekly Schedule</a>
                <a href="#forms" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">Official Forms &amp; Fees</a>
                <a href="{{ route('public.mobile_app') }}" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">Mobile App</a>
                <a href="#contact" @click="mobileMenuOpen = false" class="flex items-center min-h-[44px] px-3 rounded-lg text-sm font-semibold text-ink hover:bg-surface-muted hover:text-crimson transition-colors duration-150">Office Location &amp; Contact</a>

                <div class="pt-3 mt-2 border-t border-hairline-subtle grid grid-cols-2 gap-2">
                    @auth
                        <a href="{{ route('dashboard') }}" class="col-span-2 reo-btn reo-btn-primary w-full">
                            Open Portal
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="reo-btn reo-btn-secondary w-full">
                            Sign In
                        </a>
                        <a href="{{ route('register') }}" class="reo-btn reo-btn-primary w-full">
                            Create Account
                        </a>
                    @endauth
                </div>
            </div>
        </div>
    </header>

    <main class="flex-1 reo-page-enter">
        {{-- 1. Authoritative Editorial Hero --}}
        <section class="bg-surface-card">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-12 sm:pt-8 sm:pb-16 lg:pt-10 lg:pb-20">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
                    <div class="lg:col-span-6 space-y-6 min-w-0">
                        <h1 class="font-heading text-3xl sm:text-4xl lg:text-[2.75rem] font-extrabold text-ink leading-[1.12] tracking-[-0.025em]">
                            {{ $heroTitle }}
                        </h1>

                        <p class="text-base sm:text-[1.0625rem] text-ink-secondary max-w-[54ch] leading-relaxed">
                            {{ $heroSubtitle }}
                        </p>

                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            @auth
                                <a href="{{ route('dashboard') }}" class="reo-btn reo-btn-primary">
                                    Access Researcher Portal
                                </a>
                            @else
                                <a href="{{ route('login') }}" class="reo-btn reo-btn-primary">
                                    Access Researcher Portal
                                </a>
                            @endauth
                            <a href="#about" class="reo-btn reo-btn-secondary">
                                Learn About REO
                            </a>
                        </div>

                        @if (filled($heroEyebrow))
                            <div class="pt-6 border-t border-hairline-subtle text-xs font-semibold text-ink-muted leading-relaxed">
                                {{ $heroEyebrow }}
                            </div>
                        @endif
                    </div>

                    <div class="lg:col-span-6 min-w-0">
                        <figure class="relative overflow-hidden rounded-2xl bg-obsidian aspect-[4/3] shadow-[0_20px_48px_-24px_rgba(26,5,5,0.28)]">
                            <img
                                src="{{ $heroImage }}"
                                alt="{{ $universityName }} campus building in Zamboanga City"
                                width="1000"
                                height="750"
                                class="w-full h-full object-cover block"
                            >
                            <figcaption
                                class="absolute inset-x-0 bottom-0 p-5 sm:p-6 flex items-end justify-between gap-4"
                                style="background: linear-gradient(to top, rgba(26, 5, 5, 0.88) 0%, rgba(26, 5, 5, 0.45) 58%, transparent 100%);"
                            >
                                <div class="min-w-0">
                                    <p class="font-heading text-sm font-bold text-white leading-snug">
                                        {{ $universityName }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-obsidian-muted leading-relaxed">
                                        Research Extension Services and External Linkages (RESEL) &middot; Zamboanga City
                                    </p>
                                </div>
                                <img
                                    src="{{ $wmsuSealPath }}"
                                    alt="{{ $universityName }} Seal"
                                    width="40"
                                    height="40"
                                    class="w-10 h-10 object-contain rounded-full bg-white p-0.5 shrink-0 hidden sm:block"
                                >
                            </figcaption>
                        </figure>
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. About the Office & Institutional Mandate --}}
        <section id="about" class="py-16 sm:py-20 lg:py-24">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-16">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-start">
                    {{-- Left Heritage Visual + Core Value Quote --}}
                    <div class="lg:col-span-5 space-y-4 min-w-0">
                        <div class="overflow-hidden rounded-2xl bg-obsidian aspect-[4/3] lg:aspect-[4/5]">
                            <img
                                src="{{ $purposeImage }}"
                                alt="Historic stone tower at {{ $universityName }} Campus A"
                                width="800"
                                height="1000"
                                class="w-full h-full object-cover object-center block"
                            >
                        </div>

                        <blockquote class="reo-panel-muted p-5 sm:p-6">
                            <p class="font-heading text-base sm:text-lg font-bold text-ink leading-snug">
                                &ldquo;{{ $coreValueText }}&rdquo;
                            </p>
                            <footer class="mt-2 text-xs font-semibold text-crimson">
                                {{ $officeAcronym }} Core Value
                            </footer>
                        </blockquote>
                    </div>

                    {{-- Right Mandate Narrative + Mission / Vision / Goals --}}
                    <div id="mandate" class="lg:col-span-7 space-y-8 min-w-0">
                        <div class="space-y-4">
                            <h2 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink leading-tight">
                                {{ $aboutTitle }}
                            </h2>
                            <p class="text-base text-ink-secondary max-w-[65ch] leading-relaxed">
                                {{ $aboutDescription }}
                            </p>
                        </div>

                        {{-- Clean Borderless Hairline Statements --}}
                        <div class="space-y-6 pt-2">
                            <div class="pt-5 border-t border-hairline">
                                <h3 class="font-heading text-xs font-bold uppercase tracking-wider text-crimson">Mission</h3>
                                <p class="mt-2 text-sm sm:text-base text-ink leading-relaxed max-w-[65ch]">
                                    {{ $missionText }}
                                </p>
                            </div>

                            <div class="pt-5 border-t border-hairline">
                                <h3 class="font-heading text-xs font-bold uppercase tracking-wider text-crimson">Vision</h3>
                                <p class="mt-2 text-sm sm:text-base text-ink leading-relaxed max-w-[65ch]">
                                    {{ $visionText }}
                                </p>
                            </div>

                            <div class="pt-5 border-t border-hairline">
                                <h3 class="font-heading text-xs font-bold uppercase tracking-wider text-crimson">Institutional Goal</h3>
                                <p class="mt-2 text-sm sm:text-base text-ink leading-relaxed max-w-[65ch]">
                                    {{ $goalsText }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Core Ethical Principles Band --}}
                <div class="pt-10 border-t border-hairline">
                    <div class="mb-8 max-w-2xl">
                        <h2 class="font-heading text-xl sm:text-2xl font-bold text-ink">
                            Core Ethical Principles
                        </h2>
                        <p class="mt-1.5 text-sm text-ink-secondary leading-relaxed">
                            Every protocol submitted to the office is evaluated against 3 foundational bioethical commitments.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 lg:gap-8">
                        @foreach ($principles as $index => $principle)
                            <div class="space-y-2.5 min-w-0">
                                <div class="font-mono text-xs font-semibold text-crimson reo-tabular">
                                    0{{ $index + 1 }}
                                </div>
                                <h3 class="font-heading text-base font-bold text-ink">
                                    {{ $principle['title'] }}
                                </h3>
                                <p class="text-sm text-ink-secondary leading-relaxed">
                                    {{ $principle['summary'] }}
                                </p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. What REO Reviews --}}
        <section id="reviews" class="bg-surface-card py-16 sm:py-20">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
                <div class="max-w-2xl space-y-2.5">
                    <h2 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink">
                        {{ $reviewsHeading }}
                    </h2>
                    <p class="text-sm sm:text-base text-ink-secondary leading-relaxed">
                        {{ $reviewsLead }}
                    </p>
                </div>

                <div class="divide-y divide-hairline">
                    @foreach ($reviewPathways as $pathway)
                        <div class="py-6 sm:py-7 grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-8 items-start">
                            <div class="md:col-span-4 flex items-center gap-3 min-w-0">
                                <span class="reo-code shrink-0">{{ $pathway['code'] }}</span>
                                <h3 class="font-heading text-lg font-bold text-ink">
                                    {{ $pathway['name'] }}
                                </h3>
                            </div>
                            <div class="md:col-span-8 space-y-1.5 min-w-0">
                                <p class="text-sm sm:text-base text-ink leading-relaxed max-w-[65ch]">
                                    {{ $pathway['summary'] }}
                                </p>
                                <p class="text-xs sm:text-sm text-ink-muted leading-relaxed max-w-[65ch]">
                                    {{ $pathway['detail'] }}
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Who May Apply Quiet Tonal Strip --}}
                <div class="reo-panel-muted p-5 sm:p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="space-y-1 max-w-2xl">
                        <h3 class="font-heading text-sm font-bold text-ink">
                            Eligibility for Ethics Review
                        </h3>
                        <p class="text-sm text-ink-secondary leading-relaxed">
                            Open to WMSU faculty, undergraduate and graduate students, university personnel, and authorized external researchers conducting studies within or in partnership with WMSU.
                        </p>
                    </div>
                    @guest
                        <a href="{{ route('register') }}" class="reo-btn reo-btn-secondary shrink-0 self-start md:self-center">
                            Register as Researcher
                        </a>
                    @else
                        <a href="{{ route('dashboard') }}" class="reo-btn reo-btn-secondary shrink-0 self-start md:self-center">
                            Open My Workspace
                        </a>
                    @endguest
                </div>
            </div>
        </section>

        {{-- 4. Assessment Process (Unslopped Swiss Editorial SVG Flowchart) --}}
        <section id="workflow" class="py-16 sm:py-20 border-b border-hairline">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-7">
                <div class="max-w-2xl space-y-2">
                    <h2 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink">
                        Assessment Process
                    </h2>
                    <p class="text-sm sm:text-base text-ink-secondary leading-relaxed max-w-[65ch]">
                        Every research protocol moves through 5 structured stages from online submission and secretariat screening to peer evaluation, Chair deliberation, and official Ethics Clearance.
                    </p>
                </div>

                <div class="min-w-0">
                    @include('public.partials.workflow-flowchart-svg')
                </div>
            </div>
        </section>

        {{-- 5. Weekly Submission & Revision Schedule (Dynamic from office_schedules) --}}
        <section id="schedule" class="bg-surface-card py-16 sm:py-20 border-b border-hairline">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                    <div class="max-w-2xl space-y-2">
                        <h2 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink">
                            Weekly Submission &amp; Revision Schedule
                        </h2>
                        <p class="text-sm sm:text-base text-ink-secondary leading-relaxed max-w-[65ch]">
                            Designated office windows for initial protocol intake, revision compliance submissions, and certificate claiming at the Research Ethics Office.
                        </p>
                    </div>
                    <div class="text-xs font-mono font-semibold uppercase tracking-wider text-ink-muted shrink-0">
                        Campus A &middot; REO Secretariat
                    </div>
                </div>

                <div class="border-t border-b border-hairline divide-y divide-hairline">
                    @foreach ($weeklySchedules as $slot)
                        @php
                            $slotType = strtolower((string) ($slot['activity_type'] ?? 'other'));
                            $typeLabel = match ($slotType) {
                                'submission' => 'Application Intake',
                                'revision' => 'Revision Compliance',
                                'claiming' => 'Office Release',
                                default => 'Office Window',
                            };
                            $typeClass = match ($slotType) {
                                'submission' => 'text-crimson',
                                'revision' => 'text-ink-secondary',
                                default => 'text-ink-muted',
                            };
                        @endphp
                        <div class="py-5 sm:py-6 grid grid-cols-1 md:grid-cols-12 gap-3 md:gap-8 items-start">
                            <div class="md:col-span-3 space-y-1 min-w-0">
                                <div class="font-heading text-sm sm:text-base font-bold text-ink">
                                    {{ $slot['day_range'] }}
                                </div>
                                <div class="font-mono text-xs font-medium text-ink-muted reo-tabular">
                                    {{ $slot['time_window'] }}
                                </div>
                            </div>

                            <div class="md:col-span-4 space-y-1 min-w-0">
                                <div class="text-xs font-bold uppercase tracking-wider {{ $typeClass }}">
                                    {{ $typeLabel }}
                                </div>
                                <h3 class="font-heading text-base font-bold text-ink leading-snug">
                                    {{ $slot['activity_title'] }}
                                </h3>
                            </div>

                            <div class="md:col-span-5 min-w-0">
                                <p class="text-sm text-ink-secondary leading-relaxed max-w-[58ch]">
                                    {{ $slot['notes'] }}
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 6. Official Forms, Fee Schedule Reference & FAQs --}}
        <section id="forms" class="py-16 sm:py-20" x-data="{ activeTab: 'forms', openFaq: 0 }">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
                    <div class="space-y-2 max-w-2xl">
                        <h2 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink">
                            {{ $resourcesTitle }}
                        </h2>
                        <p class="text-sm sm:text-base text-ink-secondary leading-relaxed">
                            {{ $resourcesIntro }}
                        </p>
                    </div>

                    {{-- Quiet Segmented Tab Switcher --}}
                    <div class="reo-segmented grid-cols-3 w-full sm:w-auto sm:min-w-[24rem]" role="tablist" aria-label="Office resources">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="(activeTab === 'forms').toString()"
                            @click="activeTab = 'forms'"
                            class="reo-segmented-btn text-xs sm:text-sm"
                            :class="activeTab === 'forms' ? 'reo-segmented-btn-active' : ''"
                        >
                            <span>Forms</span>
                            <span class="reo-tabular text-xs opacity-75">({{ $downloadables->count() }})</span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="(activeTab === 'fees').toString()"
                            @click="activeTab = 'fees'"
                            class="reo-segmented-btn text-xs sm:text-sm"
                            :class="activeTab === 'fees' ? 'reo-segmented-btn-active' : ''"
                        >
                            Fee Schedule
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="(activeTab === 'faq').toString()"
                            @click="activeTab = 'faq'"
                            class="reo-segmented-btn text-xs sm:text-sm"
                            :class="activeTab === 'faq' ? 'reo-segmented-btn-active' : ''"
                        >
                            Questions
                        </button>
                    </div>
                </div>

                {{-- Panel A: Official Downloadable REO Forms --}}
                <div
                    x-show="activeTab === 'forms'"
                    x-transition:enter="transition-[opacity,transform] duration-200 reo-ease-out"
                    x-transition:enter-start="opacity-0 translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                >
                    @if ($downloadables->isEmpty())
                        <div class="reo-card">
                            <x-ui.empty-state
                                title="Official REO forms coming soon"
                                description="Application forms, assessment checklists, and informed consent templates published by the Research Ethics Office will appear here."
                            />
                        </div>
                    @else
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @foreach ($downloadables as $resource)
                                @php
                                    $ext = strtolower((string) ($resource->file_extension ?: pathinfo((string) $resource->file_path, PATHINFO_EXTENSION) ?: 'file'));
                                    $docBadge = match (true) {
                                        $ext === 'pdf' => 'reo-doc-pdf',
                                        in_array($ext, ['doc', 'docx'], true) => 'reo-doc-word',
                                        in_array($ext, ['xls', 'xlsx'], true) => 'reo-doc-excel',
                                        in_array($ext, ['ppt', 'pptx'], true) => 'reo-doc-ppt',
                                        default => 'reo-doc-img',
                                    };
                                @endphp
                                <div class="reo-card reo-card-interactive p-4 sm:p-5 flex items-start justify-between gap-4">
                                    <div class="flex items-start gap-3 min-w-0">
                                        <span class="reo-doc-badge {{ $docBadge }} shrink-0 mt-0.5">{{ strtoupper($ext) }}</span>
                                        <div class="min-w-0 space-y-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                @if ($resource->code)
                                                    <span class="reo-code">{{ $resource->code }}</span>
                                                @endif
                                                <h3 class="text-sm font-semibold text-ink leading-snug">
                                                    {{ $resource->title }}
                                                </h3>
                                            </div>
                                            @if ($resource->description)
                                                <p class="text-xs text-ink-muted leading-relaxed line-clamp-2">
                                                    {{ $resource->description }}
                                                </p>
                                            @endif
                                        </div>
                                    </div>

                                    <a
                                        href="{{ route('public.resources.download', $resource) }}"
                                        class="reo-btn reo-btn-secondary reo-btn-sm shrink-0"
                                        aria-label="Download {{ $resource->title }}"
                                    >
                                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                        </svg>
                                        <span class="hidden sm:inline">Download</span>
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Panel B: Quick Fee Schedule Reference --}}
                <div
                    x-show="activeTab === 'fees'"
                    x-cloak
                    x-transition:enter="transition-[opacity,transform] duration-200 reo-ease-out"
                    x-transition:enter-start="opacity-0 translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                >
                    @if ($categoriesByClassification->isEmpty())
                        <div class="reo-card">
                            <x-ui.empty-state
                                title="Fee schedule not yet published"
                                description="Contact the WMSU Research Ethics Office Secretariat for the current schedule of ethics review fees."
                            />
                        </div>
                    @else
                        <div class="reo-ledger-wrap">
                            <div class="px-5 py-3.5 bg-surface-50 border-b border-hairline-subtle flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-ink-secondary">
                                    Ethics review fees paid at the WMSU Cashier Office prior to protocol screening
                                </span>
                                <span class="text-xs font-bold uppercase tracking-wider text-ink-muted">PHP</span>
                            </div>
                            <div class="reo-ledger-scroll">
                                <table class="reo-ledger-table">
                                    <thead>
                                        <tr>
                                            <th scope="col" class="reo-ledger-th">Classification</th>
                                            <th scope="col" class="reo-ledger-th">Research Category</th>
                                            <th scope="col" class="reo-ledger-th text-right">Review Fee</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($categoriesByClassification as $classification => $items)
                                            @foreach ($items as $category)
                                                <tr class="reo-ledger-row">
                                                    <td class="reo-ledger-td font-medium text-ink-secondary whitespace-nowrap">
                                                        {{ $classification }}
                                                    </td>
                                                    <td class="reo-ledger-td font-semibold text-ink">
                                                        {{ $category->name }}
                                                    </td>
                                                    <td class="reo-ledger-td text-right font-bold text-ink reo-tabular whitespace-nowrap">
                                                        PHP {{ number_format((float) $category->fee, 2) }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Panel C: Common Institutional Questions --}}
                <div
                    x-show="activeTab === 'faq'"
                    x-cloak
                    x-transition:enter="transition-[opacity,transform] duration-200 reo-ease-out"
                    x-transition:enter-start="opacity-0 translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    class="reo-card divide-y divide-hairline-subtle overflow-hidden"
                >
                    @foreach ($faqs as $idx => $faq)
                        <div>
                            <button
                                type="button"
                                @click="openFaq = openFaq === {{ $idx }} ? null : {{ $idx }}"
                                :aria-expanded="(openFaq === {{ $idx }}).toString()"
                                class="w-full min-h-[56px] px-5 sm:px-6 py-4 text-left flex items-center justify-between gap-4 hover:bg-surface-50 transition-colors duration-150"
                            >
                                <span class="font-heading text-sm sm:text-base font-semibold text-ink leading-snug">
                                    {{ $faq['question'] }}
                                </span>
                                <span
                                    class="shrink-0 w-7 h-7 rounded-lg bg-surface-muted text-ink-secondary flex items-center justify-center transition-transform duration-200 reo-ease-out"
                                    :class="openFaq === {{ $idx }} ? 'rotate-45 text-crimson bg-crimson-50' : ''"
                                    aria-hidden="true"
                                >
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5" />
                                    </svg>
                                </span>
                            </button>
                            <div
                                x-show="openFaq === {{ $idx }}"
                                x-cloak
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                            >
                                <div class="px-5 sm:px-6 pb-5 text-sm text-ink-secondary leading-relaxed max-w-[70ch]">
                                    {{ $faq['answer'] }}
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 7. Office Information, Location & Portal Access --}}
        <section id="contact" class="bg-surface-card py-16 sm:py-20">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-stretch">
                    {{-- Left: Physical Office & Contact Directory --}}
                    <div class="lg:col-span-7 space-y-6 flex flex-col justify-between min-w-0">
                        <div class="space-y-3">
                            <h2 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink">
                                Visit the {{ $officeName }}
                            </h2>
                            <p class="text-sm sm:text-base text-ink-secondary max-w-[60ch] leading-relaxed">
                                For hardcopy protocol submissions, ethics clearance pickup, or institutional inquiries, visit the REO Secretariat during regular office hours.
                            </p>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-4 border-t border-hairline">
                            <div class="space-y-1.5">
                                <dt class="text-xs font-bold uppercase tracking-wider text-crimson">Office Location</dt>
                                <dd class="text-sm text-ink leading-relaxed">
                                    {!! nl2br(e($footerAddress)) !!}
                                </dd>
                            </div>

                            <div class="space-y-1.5">
                                <dt class="text-xs font-bold uppercase tracking-wider text-crimson">Office Hours</dt>
                                <dd class="text-sm text-ink leading-relaxed reo-tabular">
                                    {{ $footerHours }}
                                </dd>
                            </div>

                            <div class="space-y-1.5">
                                <dt class="text-xs font-bold uppercase tracking-wider text-crimson">Official Email</dt>
                                <dd class="text-sm text-ink">
                                    <a href="mailto:{{ $footerEmail }}" class="font-semibold text-ink hover:text-crimson transition-colors duration-150">
                                        {{ $footerEmail }}
                                    </a>
                                </dd>
                            </div>

                            <div class="space-y-1.5">
                                <dt class="text-xs font-bold uppercase tracking-wider text-crimson">Telephone &amp; Mobile</dt>
                                <dd class="text-sm text-ink reo-tabular">
                                    {{ $footerPhone }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Right: Researcher Portal Callout with Office / Campus Grounds Image --}}
                    <div class="lg:col-span-5 flex flex-col rounded-2xl bg-surface-muted overflow-hidden min-w-0">
                        <div class="aspect-[16/9] bg-obsidian overflow-hidden">
                            <img
                                src="{{ $officeImage }}"
                                alt="{{ $universityName }} {{ $officeName }} campus grounds"
                                width="800"
                                height="450"
                                class="w-full h-full object-cover block"
                            >
                        </div>
                        <div class="p-6 sm:p-7 flex-1 flex flex-col justify-between gap-5">
                            <div class="space-y-2">
                                <h3 class="font-heading text-lg font-bold text-ink">
                                    {{ $joinTitle }}
                                </h3>
                                <p class="text-sm text-ink-secondary leading-relaxed">
                                    {{ $joinText }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5">
                                @auth
                                    <a href="{{ route('dashboard') }}" class="reo-btn reo-btn-primary">
                                        Open My Portal
                                    </a>
                                @else
                                    <a href="{{ route('login') }}" class="reo-btn reo-btn-primary">
                                        Sign In
                                    </a>
                                    <a href="{{ route('register') }}" class="reo-btn reo-btn-secondary">
                                        Create Account
                                    </a>
                                @endauth
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    {{-- 8. Authoritative Institutional Footer (High-Contrast Obsidian Surface) --}}
    <footer class="bg-obsidian text-obsidian-muted reo-safe-bottom">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 grid grid-cols-1 md:grid-cols-12 gap-8 lg:gap-10">
            <div class="md:col-span-5 space-y-4">
                <div class="flex items-center gap-3">
                    <img
                        src="{{ $logoPath }}"
                        alt="{{ $universityName }} {{ $officeName }} Seal"
                        width="36"
                        height="36"
                        class="w-9 h-9 object-contain rounded-full bg-white/5 ring-1 ring-white/10 p-0.5 shrink-0"
                    >
                    <div>
                        <div class="font-heading text-sm font-bold text-white">
                            {{ $universityName }}
                        </div>
                        <div class="text-xs text-obsidian-muted">
                            {{ $officeName }} ({{ $officeAcronym }})
                        </div>
                    </div>
                </div>
                <p class="text-xs sm:text-sm text-obsidian-muted max-w-[46ch] leading-relaxed">
                    {{ $footerAbout }}
                </p>
                @if (filled($footerFacebook))
                    <div>
                        <a
                            href="{{ $footerFacebook }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-2 text-xs font-semibold text-white hover:text-crimson-200 transition-colors duration-150"
                        >
                            <span>Official {{ $officeAcronym }} Facebook Page</span>
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                            </svg>
                        </a>
                    </div>
                @endif
            </div>

            <div class="md:col-span-4 space-y-2.5 text-xs sm:text-sm">
                <h3 class="font-heading text-xs font-bold uppercase tracking-wider text-white">Office Directory</h3>
                <p class="text-obsidian-muted leading-relaxed">{!! nl2br(e($footerAddress)) !!}</p>
                <p class="text-obsidian-muted">
                    Email: <a href="mailto:{{ $footerEmail }}" class="text-white hover:underline">{{ $footerEmail }}</a>
                </p>
                <p class="text-obsidian-muted reo-tabular">Contact: {{ $footerPhone }}</p>
            </div>

            <div class="md:col-span-3 space-y-2.5 text-xs sm:text-sm">
                <h3 class="font-heading text-xs font-bold uppercase tracking-wider text-white">Quick Links</h3>
                <ul class="space-y-2">
                    <li><a href="#about" class="text-obsidian-muted hover:text-white transition-colors duration-150">About {{ $officeAcronym }}</a></li>
                    <li><a href="#reviews" class="text-obsidian-muted hover:text-white transition-colors duration-150">Ethics Review Pathways</a></li>
                    <li><a href="#workflow" class="text-obsidian-muted hover:text-white transition-colors duration-150">Assessment Process</a></li>
                    <li><a href="#schedule" class="text-obsidian-muted hover:text-white transition-colors duration-150">Weekly Schedule</a></li>
                    <li><a href="#forms" class="text-obsidian-muted hover:text-white transition-colors duration-150">Official Forms &amp; Fees</a></li>
                    <li><a href="{{ route('public.mobile_app') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Mobile App</a></li>
                    <li><a href="{{ route('login') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Portal Sign In</a></li>
                    <li><a href="{{ route('legal.terms') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Terms of Service</a></li>
                    <li><a href="{{ route('legal.privacy') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Privacy Policy</a></li>
                </ul>
            </div>
        </div>

        <div class="border-t border-obsidian-border py-4 px-4 sm:px-6 lg:px-8">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-obsidian-subtle">
                <span>&copy; {{ date('Y') }} {{ $universityName }} {{ $officeName }} ({{ $officeAcronym }}).</span>
                <span>Aligned with PHREB, NEGRIHP 2022 &amp; RA 10173</span>
            </div>
        </div>
    </footer>
</x-layouts.guest>
