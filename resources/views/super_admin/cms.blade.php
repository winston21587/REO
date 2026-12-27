@php
    use App\Models\CmsContent;

    $sectionLabels = [
        'branding' => 'Branding',
        'homepage' => 'Homepage',
        'resources' => 'Forms Section',
        'legal' => 'Legal Pages',
        'footer' => 'Footer & Contact',
        'auth' => 'Sign In Imagery',
    ];

    $fieldMeta = [
        'website_logo' => ['label' => 'Official Office Seal / Logo', 'hint' => 'Rendered in public header, footer, sidebar, and legal pages.'],
        'office_acronym' => ['label' => 'Office Acronym', 'hint' => 'Short institutional identifier shown in navigation and copyright (e.g. WMSU REO).'],
        'office_name' => ['label' => 'Official Office Name', 'hint' => 'Displayed under the brand title and on legal documents.'],
        'university_name' => ['label' => 'University Name', 'hint' => 'Institution title shown in hero caption, footer, and legal headers.'],

        'hero_eyebrow' => ['label' => 'Hero Accreditation Strip', 'hint' => 'Institutional accreditation strip displayed below the hero buttons.'],
        'hero_title' => ['label' => 'Hero Main Headline', 'hint' => 'Primary H1 headline on the public homepage.'],
        'hero_subtitle' => ['label' => 'Hero Lead Summary', 'hint' => 'Concise overview displayed beneath the hero headline.'],
        'hero_image' => ['label' => 'Hero Campus Photograph', 'hint' => 'Featured 4:3 photograph on the right side of the homepage hero.'],

        'about_title' => ['label' => 'About Section Heading', 'hint' => 'Main heading for the About & Institutional Mandate section.'],
        'about_description' => ['label' => 'About Institutional Narrative', 'hint' => 'Primary descriptive paragraph under the About heading.'],
        'core_value_text' => ['label' => 'Core Value Quote', 'hint' => 'Featured blockquote beneath the About heritage photograph.'],
        'mission_text' => ['label' => 'Mission Statement', 'hint' => 'Displayed in the Institutional Mandate section.'],
        'vision_text' => ['label' => 'Vision Statement', 'hint' => 'Displayed in the Institutional Mandate section.'],
        'goals_text' => ['label' => 'Institutional Goal', 'hint' => 'Displayed in the Institutional Mandate section.'],
        'purpose_image' => ['label' => 'About / Heritage Photograph', 'hint' => 'Portrait image displayed on the left column of the About section.'],

        'reviews_heading' => ['label' => 'Reviews Section Heading', 'hint' => 'Heading for the What REO Reviews pathways section.'],
        'reviews_lead' => ['label' => 'Reviews Section Lead', 'hint' => 'Introductory summary above Exempt, Expedited, and Full Board tracks.'],
        'office_image' => ['label' => 'Office / Campus Grounds Image', 'hint' => '16:9 image inside the Contact & Portal Access card on the homepage.'],
        'join_title' => ['label' => 'Portal Access Callout Heading', 'hint' => 'Card heading inside the homepage Contact & Portal Access panel.'],
        'join_text' => ['label' => 'Portal Access Callout Text', 'hint' => 'Short guidance text encouraging researchers to access the portal.'],

        'resources_title' => ['label' => 'Forms & Reference Heading', 'hint' => 'Section heading above downloadable REO forms, fees, and FAQs.'],
        'resources_intro' => ['label' => 'Forms & Reference Intro', 'hint' => 'Lead copy beneath the Official Forms & Reference heading.'],

        'terms_effective_date' => ['label' => 'Terms Effective Date', 'hint' => 'Date label shown in the header of /terms.'],
        'terms_content' => ['label' => 'Terms of Service Body (HTML)', 'hint' => 'Full document body rendered on /terms (100% CMS-managed).'],
        'privacy_effective_date' => ['label' => 'Privacy Policy Effective Date', 'hint' => 'Date and compliance label shown in the header of /privacy.'],
        'privacy_content' => ['label' => 'Privacy Policy Body (HTML)', 'hint' => 'Full document body rendered on /privacy (100% CMS-managed).'],

        'footer_about' => ['label' => 'Footer Institutional Summary', 'hint' => 'Short mandate note displayed in the Obsidian footer.'],
        'footer_address' => ['label' => 'Physical Office Address', 'hint' => 'Displayed in the Contact section and site footer (supports line breaks).'],
        'footer_hours' => ['label' => 'Regular Office Hours', 'hint' => 'Displayed in the Contact directory on the homepage.'],
        'footer_email' => ['label' => 'Official Email Address', 'hint' => 'Displayed in Contact directory, footer, and legal fallback notices.'],
        'footer_phone' => ['label' => 'Telephone & Mobile Numbers', 'hint' => 'Displayed in the homepage Contact directory and footer.'],
        'footer_facebook' => ['label' => 'Official Facebook Page URL', 'hint' => 'External link rendered in the homepage footer when populated.'],

        'login_image' => ['label' => 'Sign In Backdrop Photograph', 'hint' => 'Background photograph on the left anchor panel of /login.'],
    ];

    $availableSections = collect($allowedSections)
        ->filter(fn (string $sec) => $sections->has($sec) && $sections->get($sec)->isNotEmpty())
        ->values()
        ->all();

    if (empty($availableSections)) {
        $availableSections = $allowedSections;
    }

    $initialSection = old('section', session('cms_section', $availableSections[0] ?? 'branding'));
    if (! in_array($initialSection, $availableSections, true)) {
        $initialSection = $availableSections[0] ?? 'branding';
    }

    $cmsConfig = [
        'initialSection' => $initialSection,
        'resourceStoreUrl' => route('super_admin.cms.resources.store'),
        'resourceUpdateUrl' => route('super_admin.cms.resources.update', ['resource' => '__ID__']),
    ];

    $formatKeyLabel = static fn (string $key): string => $fieldMeta[$key]['label'] ?? ucwords(str_replace('_', ' ', $key));
@endphp

<x-layouts.app
    title="CMS & Downloadable Resources"
    subtitle="Manage public portal copy, institutional imagery, legal policies, and official downloadable ethics forms."
>
    <x-slot:actions>
        <button
            type="button"
            onclick="window.dispatchEvent(new CustomEvent('reo:open-resource-drawer'))"
            class="reo-btn reo-btn-primary min-h-[44px] px-2.5 transition-colors duration-150 sm:px-4"
            aria-label="Upload Resource"
            title="Upload Resource"
        >
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
            </svg>
            <span class="hidden sm:inline">Upload Resource</span>
        </button>
    </x-slot:actions>

    <div
        x-data="reoCmsManager(@js($cmsConfig))"
        @reo:open-resource-drawer.window="openCreateResource()"
        class="space-y-6"
    >
        @if($errors->any())
            <div role="alert" class="rounded-xl bg-rose-50/80 p-4">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-status-action" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-status-action">Please correct the following errors:</p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-ink-secondary break-words">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        {{-- Section 1: Tabbed Public Portal Content Editor --}}
        <section class="reo-card overflow-hidden">
            <div class="border-b border-hairline px-4 pt-3 sm:px-5">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-2">
                    <h2 class="text-base font-bold text-ink">Public Portal Content</h2>
                    <span class="reo-tabular text-xs text-ink-muted">{{ $cmsEntries->count() }} active managed item(s)</span>
                </div>

                <div class="reo-tabs border-b-0" role="tablist" aria-label="CMS content sections">
                    @foreach($availableSections as $sec)
                        @php $count = $sections->get($sec, collect())->count(); @endphp
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeSection === '{{ $sec }}'"
                            @click="activeSection = '{{ $sec }}'"
                            class="reo-tab transition-colors duration-150"
                            :class="activeSection === '{{ $sec }}' ? 'reo-tab-active' : ''"
                        >
                            <span>{{ $sectionLabels[$sec] ?? ucfirst($sec) }}</span>
                            <span
                                class="reo-tabular rounded bg-surface-muted px-1.5 py-0.5 text-xs font-bold"
                                :class="activeSection === '{{ $sec }}' ? 'text-crimson' : 'text-ink-muted'"
                            >{{ $count }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            @foreach($availableSections as $sec)
                @php $entries = $sections->get($sec, collect()); @endphp
                <div
                    x-show="activeSection === '{{ $sec }}'"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                >
                    @if($entries->isEmpty())
                        <div class="p-6 text-sm text-ink-muted">No CMS entries are registered under this section.</div>
                    @else
                        <form
                            method="POST"
                            action="{{ route('super_admin.cms.update') }}"
                            enctype="multipart/form-data"
                        >
                            @csrf
                            <input type="hidden" name="section" value="{{ $sec }}">

                            <div class="divide-y divide-hairline-subtle">
                                @foreach($entries as $entry)
                                    @php
                                        $isLongText = $entry->type === 'html'
                                            || strlen((string) $entry->value) > 100
                                            || preg_match('/(text|intro|description|content|mission|vision|goals|about|subtitle|lead|address)/i', $entry->key);
                                        $resolvedImageUrl = $entry->type === 'image'
                                            ? CmsContent::resolveImageUrl($entry->value)
                                            : null;
                                        $fieldHint = $fieldMeta[$entry->key]['hint'] ?? null;
                                    @endphp
                                    <div class="grid grid-cols-1 gap-4 px-4 py-4 sm:px-5 lg:grid-cols-12 lg:items-start">
                                        <div class="min-w-0 lg:col-span-4 space-y-1">
                                            <label for="cms-{{ $entry->key }}" class="block text-sm font-semibold text-ink break-words">
                                                {{ $formatKeyLabel($entry->key) }}
                                            </label>
                                            @if($fieldHint)
                                                <p class="text-xs text-ink-muted leading-relaxed">
                                                    {{ $fieldHint }}
                                                </p>
                                            @endif
                                            <div class="pt-0.5 flex flex-wrap items-center gap-2">
                                                <span class="reo-code max-w-full whitespace-normal break-all text-[11px]">{{ $entry->key }}</span>
                                                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ $entry->type }}</span>
                                            </div>
                                        </div>

                                        <div class="min-w-0 lg:col-span-8">
                                            @if($entry->type === 'image')
                                                <div
                                                    x-data="{
                                                        previewUrl: @js($resolvedImageUrl),
                                                        isLocalPreview: false,
                                                        onFilePicked(event) {
                                                            const file = event.target.files && event.target.files[0];
                                                            if (!file) return;
                                                            if (this.isLocalPreview && this.previewUrl) {
                                                                URL.revokeObjectURL(this.previewUrl);
                                                            }
                                                            this.previewUrl = URL.createObjectURL(file);
                                                            this.isLocalPreview = true;
                                                        }
                                                    }"
                                                    class="flex flex-col gap-3 sm:flex-row sm:items-center"
                                                >
                                                    <div class="h-24 w-36 shrink-0 overflow-hidden rounded-lg bg-surface-muted border border-hairline flex items-center justify-center">
                                                        <template x-if="previewUrl">
                                                            <img
                                                                :src="previewUrl"
                                                                alt="{{ $formatKeyLabel($entry->key) }}"
                                                                width="144"
                                                                height="96"
                                                                class="block h-full w-full {{ $entry->key === 'website_logo' ? 'object-contain p-2' : 'object-cover' }}"
                                                            >
                                                        </template>
                                                        <template x-if="!previewUrl">
                                                            <span class="px-2 text-center text-[11px] font-medium text-ink-muted">No preview available</span>
                                                        </template>
                                                    </div>

                                                    <div class="min-w-0 flex-1 space-y-1.5">
                                                        <input
                                                            id="cms-{{ $entry->key }}"
                                                            type="file"
                                                            name="images[{{ $entry->key }}]"
                                                            accept=".jpg,.jpeg,.png,.webp"
                                                            @change="onFilePicked($event)"
                                                            class="block w-full text-sm text-ink-secondary file:mr-3 file:min-h-[44px] file:cursor-pointer file:rounded-lg file:border file:border-hairline file:bg-surface-card file:px-3 file:text-xs file:font-semibold file:text-ink file:transition-colors file:duration-150 hover:file:bg-surface-muted"
                                                        >
                                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
                                                            <span class="break-all" title="{{ $entry->value }}">
                                                                Stored path: {{ $entry->value ?: 'None' }}
                                                            </span>
                                                            @if($resolvedImageUrl)
                                                                <a
                                                                    href="{{ $resolvedImageUrl }}"
                                                                    target="_blank"
                                                                    rel="noopener"
                                                                    class="font-semibold text-crimson hover:text-crimson-hover hover:underline shrink-0"
                                                                >
                                                                    Open current image
                                                                </a>
                                                            @endif
                                                        </div>
                                                        <p class="text-[11px] text-ink-muted">
                                                            JPG, PNG, or WEBP up to 5 MB.
                                                            <span x-show="isLocalPreview" x-cloak class="font-semibold text-crimson">New image selected, click Save below to publish.</span>
                                                        </p>
                                                    </div>
                                                </div>
                                            @elseif($isLongText)
                                                <textarea
                                                    id="cms-{{ $entry->key }}"
                                                    name="entries[{{ $entry->key }}]"
                                                    rows="{{ $entry->type === 'html' ? 14 : 3 }}"
                                                    class="reo-textarea {{ $entry->type === 'html' ? 'font-mono text-xs leading-relaxed' : '' }}"
                                                >{{ old('entries.' . $entry->key, $entry->value) }}</textarea>
                                                @if($entry->type === 'html')
                                                    <p class="reo-help-text">
                                                        Allowed HTML tags: h2, h3, h4, p, ul, ol, li, strong, em, a, br, hr. Scripts, styles, event attributes, and unsafe URLs are stripped automatically.
                                                    </p>
                                                @endif
                                            @else
                                                <input
                                                    id="cms-{{ $entry->key }}"
                                                    type="text"
                                                    name="entries[{{ $entry->key }}]"
                                                    value="{{ old('entries.' . $entry->key, $entry->value) }}"
                                                    class="reo-input"
                                                >
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="reo-card-footer flex-col items-stretch sm:flex-row sm:items-center">
                                <p class="text-xs text-ink-muted">Saving immediately updates the live portal and clears the CMS cache.</p>
                                <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150">
                                    Save {{ $sectionLabels[$sec] ?? ucfirst($sec) }}
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            @endforeach
        </section>

        {{-- Section 2: Downloadable Forms & Resources Ledger --}}
        <section class="reo-ledger-wrap">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-hairline px-4 py-3.5 sm:px-5">
                <div class="min-w-0">
                    <h2 class="text-base font-bold text-ink">Downloadable Forms &amp; Templates</h2>
                    <p class="text-xs text-ink-muted">Official FR templates and guidelines published on the public landing page.</p>
                </div>
                <button type="button" @click="openCreateResource()" class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">
                    Upload New Resource
                </button>
            </div>

            @if($resources->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No downloadable resources uploaded"
                        description="Upload WMSU REO forms, consent templates, and SOP references for researchers."
                    >
                        <button type="button" @click="openCreateResource()" class="reo-btn reo-btn-primary transition-colors duration-150">
                            Upload First Resource
                        </button>
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Desktop Table --}}
                <div class="reo-ledger-scroll hidden lg:block">
                    <table class="reo-ledger-table">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th w-16">Order</th>
                                <th scope="col" class="reo-ledger-th">Resource Title &amp; Code</th>
                                <th scope="col" class="reo-ledger-th">File</th>
                                <th scope="col" class="reo-ledger-th">Classification</th>
                                <th scope="col" class="reo-ledger-th">Status</th>
                                <th scope="col" class="reo-ledger-th text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($resources as $res)
                                @php
                                    $ext = strtoupper((string) ($res->file_extension ?: 'FILE'));
                                    $badgeClass = match ($ext) {
                                        'PDF' => 'reo-doc-pdf',
                                        'DOC', 'DOCX' => 'reo-doc-word',
                                        default => 'reo-doc-img',
                                    };
                                    $resPayload = [
                                        'id' => $res->id,
                                        'code' => $res->code ?? '',
                                        'title' => $res->title,
                                        'description' => $res->description ?? '',
                                        'is_mandatory' => (bool) $res->is_mandatory,
                                        'is_active' => (bool) $res->is_active,
                                        'sort_order' => (int) $res->sort_order,
                                        'file_extension' => $ext,
                                        'file_size' => $res->file_size,
                                    ];
                                    $publicUrl = $res->file_path ? CmsContent::resolveImageUrl($res->file_path) : null;
                                @endphp
                                <tr class="reo-ledger-row transition-colors duration-150">
                                    <td class="reo-ledger-td reo-tabular font-semibold text-ink-muted">#{{ $res->sort_order }}</td>
                                    <td class="reo-ledger-td max-w-md">
                                        <div class="flex flex-wrap items-center gap-2">
                                            @if($res->code)
                                                <span class="reo-code text-[11px]">{{ $res->code }}</span>
                                            @endif
                                            <span class="font-semibold text-ink">{{ $res->title }}</span>
                                        </div>
                                        @if($res->description)
                                            <p class="mt-0.5 line-clamp-2 text-xs text-ink-muted" title="{{ $res->description }}">
                                                {{ $res->description }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <div class="flex items-center gap-2">
                                            <span class="reo-doc-badge {{ $badgeClass }}">{{ $ext }}</span>
                                            <span class="reo-tabular text-xs text-ink-muted">{{ $res->file_size }}</span>
                                            @if($publicUrl)
                                                <a href="{{ $publicUrl }}" target="_blank" rel="noopener" class="text-xs font-semibold text-crimson transition-colors duration-150 hover:text-crimson-hover hover:underline">
                                                    Open
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <span class="reo-status {{ $res->is_mandatory ? 'reo-status-action' : 'reo-status-neutral' }}">
                                            {{ $res->is_mandatory ? 'Mandatory Form' : 'Reference' }}
                                        </span>
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <span class="reo-status {{ $res->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                            {{ $res->is_active ? 'Published' : 'Hidden' }}
                                        </span>
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" @click='openEditResource(@json($resPayload))' class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">
                                                Edit
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('super_admin.cms.resources.destroy', $res) }}"
                                                @submit.prevent="confirmDeleteResource($event, @js($res->title))"
                                                class="inline"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="reo-btn-icon text-ink-muted transition-colors duration-150 hover:text-status-action"
                                                    aria-label="Delete {{ $res->title }}"
                                                    title="Delete resource"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Cards (< lg) --}}
                <div class="divide-y divide-hairline-subtle lg:hidden">
                    @foreach($resources as $res)
                        @php
                            $ext = strtoupper((string) ($res->file_extension ?: 'FILE'));
                            $badgeClass = match ($ext) {
                                'PDF' => 'reo-doc-pdf',
                                'DOC', 'DOCX' => 'reo-doc-word',
                                default => 'reo-doc-img',
                            };
                            $resPayload = [
                                'id' => $res->id,
                                'code' => $res->code ?? '',
                                'title' => $res->title,
                                'description' => $res->description ?? '',
                                'is_mandatory' => (bool) $res->is_mandatory,
                                'is_active' => (bool) $res->is_active,
                                'sort_order' => (int) $res->sort_order,
                                'file_extension' => $ext,
                                'file_size' => $res->file_size,
                            ];
                            $publicUrl = $res->file_path ? CmsContent::resolveImageUrl($res->file_path) : null;
                        @endphp
                        <div class="reo-ledger-mobile-card space-y-2.5 transition-colors duration-150">
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                <span class="reo-status {{ $res->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                    {{ $res->is_active ? 'Published' : 'Hidden' }}
                                </span>
                                <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                <span class="reo-status {{ $res->is_mandatory ? 'reo-status-action' : 'reo-status-neutral' }}">
                                    {{ $res->is_mandatory ? 'Mandatory Form' : 'Reference' }}
                                </span>
                                <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                <span class="reo-tabular text-xs font-semibold text-ink-muted">#{{ $res->sort_order }}</span>
                            </div>

                            <div class="min-w-0">
                                <div class="font-semibold leading-snug text-ink break-words">{{ $res->title }}</div>
                                @if($res->description)
                                    <p class="mt-0.5 text-xs text-ink-muted break-words">{{ $res->description }}</p>
                                @endif
                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                    @if($res->code)
                                        <span class="reo-code text-[11px]">{{ $res->code }}</span>
                                    @endif
                                    <span class="reo-doc-badge {{ $badgeClass }}">{{ $ext }}</span>
                                    <span class="reo-tabular text-xs text-ink-muted">{{ $res->file_size }}</span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-hairline-subtle pt-2.5">
                                @if($publicUrl)
                                    <a href="{{ $publicUrl }}" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center text-xs font-semibold text-crimson transition-colors duration-150 hover:text-crimson-hover hover:underline">
                                        Download File
                                    </a>
                                @endif
                                <div class="ml-auto flex items-center gap-2">
                                    <button type="button" @click='openEditResource(@json($resPayload))' class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">Edit</button>
                                    <form
                                        method="POST"
                                        action="{{ route('super_admin.cms.resources.destroy', $res) }}"
                                        @submit.prevent="confirmDeleteResource($event, @js($res->title))"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm text-status-action transition-colors duration-150">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Upload / Edit Downloadable Resource Drawer --}}
        <div
            x-show="resourceOpen"
            x-cloak
            x-transition:enter="transition-opacity ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 isolate"
            role="dialog"
            aria-modal="true"
            aria-labelledby="resource-drawer-title"
            @keydown.escape.window="if (resourceOpen && !window.Alpine?.store('confirm')?.open) closeResource()"
        >
            <div
                x-show="resourceOpen"
                x-transition:enter="transition-opacity ease-out duration-180"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="closeResource()"
                class="reo-scrim"
            ></div>

            <div
                x-show="resourceOpen"
                x-transition:enter="transform transition ease-out duration-200"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transform transition ease-in duration-150"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="reo-drawer w-full max-w-full sm:max-w-lg"
            >
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-hairline bg-surface-card px-5 py-4">
                    <div class="min-w-0 flex-1">
                        <h2 id="resource-drawer-title" class="text-base font-bold text-ink" x-text="resourceMode === 'edit' ? 'Edit Downloadable Resource' : 'Upload Downloadable Resource'"></h2>
                        <p class="mt-0.5 text-xs text-ink-muted">Max 25 MB. Accepted: PDF, DOC, DOCX, JPG, PNG, WEBP.</p>
                    </div>
                    <button type="button" @click="closeResource()" class="reo-btn-icon shrink-0 transition-colors duration-150" aria-label="Close drawer">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form method="POST" :action="resourceAction" enctype="multipart/form-data" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    <template x-if="resourceMode === 'edit'">
                        <input type="hidden" name="_method" value="PATCH">
                    </template>

                    <div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-8">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-1">
                                <label for="res-code" class="reo-label">Form Code</label>
                                <input id="res-code" type="text" name="code" x-model="resourceForm.code" maxlength="50" placeholder="FR.002" class="reo-input">
                            </div>
                            <div class="sm:col-span-2">
                                <label for="res-sort" class="reo-label">Sort Order</label>
                                <input id="res-sort" type="number" name="sort_order" x-model="resourceForm.sort_order" min="0" max="65535" class="reo-input reo-tabular">
                            </div>
                        </div>

                        <div>
                            <label for="res-title" class="reo-label">Resource Title</label>
                            <input id="res-title" type="text" name="title" x-model="resourceForm.title" required maxlength="255" placeholder="WMSU REO Application Form" class="reo-input">
                        </div>

                        <div>
                            <label for="res-desc" class="reo-label">Description (Optional)</label>
                            <textarea id="res-desc" name="description" x-model="resourceForm.description" rows="3" maxlength="2000" class="reo-textarea"></textarea>
                        </div>

                        <div>
                            <label for="res-file" class="reo-label" x-text="resourceMode === 'edit' ? 'Replace File (Optional)' : 'Upload File (Required)'"></label>
                            <input
                                id="res-file"
                                type="file"
                                name="file"
                                :required="resourceMode === 'create'"
                                accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp"
                                class="block w-full text-sm text-ink-secondary file:mr-3 file:min-h-[44px] file:cursor-pointer file:rounded-lg file:border file:border-hairline file:bg-surface-card file:px-3 file:text-xs file:font-semibold file:text-ink file:transition-colors file:duration-150 hover:file:bg-surface-muted"
                            >
                            <p
                                x-show="resourceMode === 'edit' && resourceForm.file_extension"
                                x-cloak
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0"
                                x-transition:enter-end="opacity-100"
                                x-transition:leave="transition ease-in duration-150"
                                x-transition:leave-start="opacity-100"
                                x-transition:leave-end="opacity-0"
                                class="reo-help-text"
                                x-text="'Current file: ' + resourceForm.file_extension + ' (' + resourceForm.file_size + ')'"
                            ></p>
                        </div>

                        <div class="space-y-2 rounded-lg bg-surface-muted/70 p-3.5">
                            <input type="hidden" name="is_mandatory" value="0">
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                <input type="checkbox" name="is_mandatory" value="1" x-model="resourceForm.is_mandatory" class="h-4 w-4 shrink-0 accent-crimson">
                                <span>Mark as Mandatory Submission Form</span>
                            </label>

                            <input type="hidden" name="is_active" value="0">
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                <input type="checkbox" name="is_active" value="1" x-model="resourceForm.is_active" class="h-4 w-4 shrink-0 accent-crimson">
                                <span>Published (visible on public landing page)</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                        <button type="button" @click="closeResource()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                        <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150" x-text="resourceMode === 'edit' ? 'Save Resource' : 'Upload Resource'"></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoCmsManager', (cfg) => ({
                activeSection: cfg.initialSection || 'branding',
                resourceOpen: false,
                resourceMode: 'create',
                resourceForm: {
                    id: null,
                    code: '',
                    title: '',
                    description: '',
                    is_mandatory: false,
                    is_active: true,
                    sort_order: '',
                    file_extension: '',
                    file_size: '',
                },

                get resourceAction() {
                    return this.resourceMode === 'edit' && this.resourceForm.id
                        ? cfg.resourceUpdateUrl.replace('__ID__', encodeURIComponent(this.resourceForm.id))
                        : cfg.resourceStoreUrl;
                },

                openCreateResource() {
                    this.resourceMode = 'create';
                    this.resourceForm = {
                        id: null,
                        code: '',
                        title: '',
                        description: '',
                        is_mandatory: false,
                        is_active: true,
                        sort_order: '',
                        file_extension: '',
                        file_size: '',
                    };
                    this.resourceOpen = true;
                },

                openEditResource(payload) {
                    this.resourceMode = 'edit';
                    this.resourceForm = Object.assign({
                        id: null,
                        code: '',
                        title: '',
                        description: '',
                        is_mandatory: false,
                        is_active: true,
                        sort_order: 0,
                        file_extension: '',
                        file_size: '',
                    }, payload || {});
                    this.resourceOpen = true;
                },

                closeResource() {
                    this.resourceOpen = false;
                },

                async confirmDeleteResource(event, title) {
                    const ok = await window.reoConfirm({
                        title: 'Delete Downloadable Resource',
                        message: `Delete "${title}" and remove its downloadable file from public storage?`,
                        confirmText: 'Delete Resource',
                        cancelText: 'Cancel',
                        variant: 'danger',
                    });
                    if (ok) {
                        event.target.submit();
                    }
                },
            }));
        });
    </script>
</x-layouts.app>
