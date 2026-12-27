@php
    $initialAffiliation = old('affiliation_type', $researcher?->affiliation_type ?? 'internal');
    $initialCollegeId = (string) old('college_id', $researcher?->college_id ?? '');
    $initialDepartmentId = (string) old('department_id', $researcher?->department_id ?? '');
    $initialProgramId = (string) old('program_id', $researcher?->program_id ?? '');
@endphp

<x-layouts.app
    title="Account Settings"
    subtitle="Manage your institutional profile, email notification preferences, and account password"
>
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left / Primary Column: Profile & Email Notification Preferences --}}
        <div class="lg:col-span-7 space-y-6 min-w-0">
            <form
                method="POST"
                action="{{ route('account.settings.update') }}"
                x-data="{
                    academicStructure: @js($academicStructure ?? []),
                    affiliationType: @js($initialAffiliation),
                    collegeId: @js($initialCollegeId),
                    departmentId: @js($initialDepartmentId),
                    programId: @js($initialProgramId),
                    saving: false,
                    get departments() {
                        const college = this.academicStructure.find((c) => String(c.id) === String(this.collegeId));
                        return college ? college.departments : [];
                    },
                    get programs() {
                        const dept = this.departments.find((d) => String(d.id) === String(this.departmentId));
                        return dept ? dept.programs : [];
                    },
                    onCollegeChange() {
                        if (!this.departments.some((d) => String(d.id) === String(this.departmentId))) {
                            this.departmentId = '';
                            this.programId = '';
                        }
                    },
                    onDepartmentChange() {
                        if (!this.programs.some((p) => String(p.id) === String(this.programId))) {
                            this.programId = '';
                        }
                    }
                }"
                @submit="saving = true"
                class="reo-card overflow-hidden"
            >
                @csrf
                @method('PATCH')
                <input type="hidden" name="update_email_preferences" value="1">

                <div class="reo-card-header bg-surface-50">
                    <div class="min-w-0">
                        <h2 class="font-heading text-base font-bold text-ink">Profile &amp; Institutional Details</h2>
                        <p class="text-xs text-ink-muted mt-0.5">
                            Role: <strong class="font-semibold text-ink">{{ $user->role->label() }}</strong>
                        </p>
                    </div>
                    <x-ui.status-badge :status="$user->is_active ? 'active' : 'inactive'" />
                </div>

                <div class="reo-card-body space-y-6">
                    {{-- Core Identity --}}
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="first_name" class="reo-label">First Name *</label>
                            <input
                                id="first_name"
                                name="first_name"
                                type="text"
                                value="{{ old('first_name', $user->first_name) }}"
                                required
                                @class(['reo-input', 'reo-input-error' => $errors->has('first_name')])
                                @error('first_name') aria-invalid="true" @enderror
                            >
                            @error('first_name')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="middle_name" class="reo-label">Middle Name</label>
                            <input
                                id="middle_name"
                                name="middle_name"
                                type="text"
                                value="{{ old('middle_name', $user->middle_name) }}"
                                @class(['reo-input', 'reo-input-error' => $errors->has('middle_name')])
                            >
                            @error('middle_name')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="last_name" class="reo-label">Last Name *</label>
                            <input
                                id="last_name"
                                name="last_name"
                                type="text"
                                value="{{ old('last_name', $user->last_name) }}"
                                required
                                @class(['reo-input', 'reo-input-error' => $errors->has('last_name')])
                                @error('last_name') aria-invalid="true" @enderror
                            >
                            @error('last_name')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="account_email" class="reo-label">Registered Email Address</label>
                        <input
                            id="account_email"
                            type="email"
                            value="{{ $user->email }}"
                            disabled
                            class="reo-input"
                        >
                        <p class="reo-help-text">
                            Email addresses are bound to your institutional audit record. Contact the REO Super Administrator to update your email.
                        </p>
                    </div>

                    {{-- Researcher Affiliation --}}
                    @if ($user->isResearcher() && $researcher)
                        <div class="pt-5 border-t border-hairline-subtle space-y-4">
                            <h3 class="font-heading text-sm font-bold text-ink">Researcher Affiliation</h3>

                            <input type="hidden" name="affiliation_type" :value="affiliationType">

                            <div class="reo-segmented w-full sm:w-auto sm:inline-grid sm:grid-cols-2">
                                <button
                                    type="button"
                                    @click="affiliationType = 'internal'"
                                    class="reo-segmented-btn !min-h-[40px] !px-4 !text-xs whitespace-nowrap"
                                    :class="affiliationType === 'internal' ? 'reo-segmented-btn-active' : ''"
                                >
                                    WMSU Internal
                                </button>
                                <button
                                    type="button"
                                    @click="affiliationType = 'external'"
                                    class="reo-segmented-btn !min-h-[40px] !px-4 !text-xs whitespace-nowrap"
                                    :class="affiliationType === 'external' ? 'reo-segmented-btn-active' : ''"
                                >
                                    External Researcher
                                </button>
                            </div>

                            <div
                                x-show="affiliationType === 'internal'"
                                x-transition:enter="transition-[opacity,transform] duration-180 reo-ease-out"
                                x-transition:enter-start="opacity-0 translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                class="grid grid-cols-1 gap-4"
                            >
                                <div class="min-w-0">
                                    <label for="college_id" class="reo-label">WMSU College</label>
                                    <select
                                        id="college_id"
                                        name="college_id"
                                        x-model="collegeId"
                                        @change="onCollegeChange()"
                                        :disabled="affiliationType !== 'internal'"
                                        class="reo-select pr-9"
                                    >
                                        <option value="">Select college</option>
                                        <template x-for="college in academicStructure" :key="college.id">
                                            <option :value="String(college.id)" x-text="college.name"></option>
                                        </template>
                                    </select>
                                    @error('college_id')
                                        <p class="reo-error-text">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="min-w-0">
                                    <label for="department_id" class="reo-label">Department</label>
                                    <select
                                        id="department_id"
                                        name="department_id"
                                        x-model="departmentId"
                                        @change="onDepartmentChange()"
                                        :disabled="affiliationType !== 'internal' || departments.length === 0"
                                        class="reo-select pr-9"
                                    >
                                        <option value="">Select department</option>
                                        <template x-for="dept in departments" :key="dept.id">
                                            <option :value="String(dept.id)" x-text="dept.name"></option>
                                        </template>
                                    </select>
                                </div>

                                <div class="min-w-0">
                                    <label for="program_id" class="reo-label">Program</label>
                                    <select
                                        id="program_id"
                                        name="program_id"
                                        x-model="programId"
                                        :disabled="affiliationType !== 'internal' || programs.length === 0"
                                        class="reo-select pr-9"
                                    >
                                        <option value="">Select program</option>
                                        <template x-for="prog in programs" :key="prog.id">
                                            <option :value="String(prog.id)" x-text="prog.name"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>

                            <div
                                x-show="affiliationType === 'external'"
                                x-cloak
                                x-transition:enter="transition-[opacity,transform] duration-180 reo-ease-out"
                                x-transition:enter-start="opacity-0 translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                            >
                                <div class="sm:col-span-2 min-w-0">
                                    <label for="institution" class="reo-label">Institution or Organization</label>
                                    <input
                                        id="institution"
                                        name="institution"
                                        type="text"
                                        value="{{ old('institution', $researcher->college_name) }}"
                                        :disabled="affiliationType !== 'external'"
                                        class="reo-input"
                                    >
                                </div>
                                <div class="min-w-0">
                                    <label for="department_name" class="reo-label">Unit or Department</label>
                                    <input
                                        id="department_name"
                                        name="department_name"
                                        type="text"
                                        value="{{ old('department_name', $researcher->department_name) }}"
                                        :disabled="affiliationType !== 'external'"
                                        class="reo-input"
                                    >
                                </div>
                                <div class="min-w-0">
                                    <label for="program_name" class="reo-label">Program or Role</label>
                                    <input
                                        id="program_name"
                                        name="program_name"
                                        type="text"
                                        value="{{ old('program_name', $researcher->program_name) }}"
                                        :disabled="affiliationType !== 'external'"
                                        class="reo-input"
                                    >
                                </div>
                            </div>

                            <div class="min-w-0">
                                <label for="contact_number" class="reo-label">Contact Number</label>
                                <input
                                    id="contact_number"
                                    name="contact_number"
                                    type="tel"
                                    value="{{ old('contact_number', $researcher->contact_number) }}"
                                    class="reo-input"
                                >
                                @error('contact_number')
                                    <p class="reo-error-text">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    @endif

                    {{-- Reviewer Profile Fields --}}
                    @if ($user->isReviewer() && $reviewer)
                        <div class="pt-5 border-t border-hairline-subtle space-y-4">
                            <h3 class="font-heading text-sm font-bold text-ink">Ethics Reviewer Profile</h3>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="affiliation" class="reo-label">Institutional Affiliation</label>
                                    <input
                                        id="affiliation"
                                        name="affiliation"
                                        type="text"
                                        value="{{ old('affiliation', $reviewer->affiliation) }}"
                                        class="reo-input"
                                    >
                                </div>

                                <div class="flex items-end pb-2">
                                    <input type="hidden" name="is_available" value="0">
                                    <label class="inline-flex items-center gap-2.5 text-sm text-ink-secondary cursor-pointer min-h-[44px]">
                                        <input
                                            type="checkbox"
                                            name="is_available"
                                            value="1"
                                            @checked(old('is_available', $reviewer->is_available))
                                            class="w-4 h-4 rounded border-hairline-strong accent-crimson"
                                        >
                                        <span>Available for new protocol review assignments</span>
                                    </label>
                                </div>
                            </div>

                            <div>
                                <label for="expertise" class="reo-label">Areas of Expertise</label>
                                <textarea
                                    id="expertise"
                                    name="expertise"
                                    rows="3"
                                    class="reo-textarea"
                                    placeholder="Public health, qualitative education research, bioethics, clinical trials"
                                >{{ old('expertise', $reviewer->expertise) }}</textarea>
                            </div>

                            <p class="reo-panel-muted text-xs text-ink-secondary leading-relaxed">
                                Blind Evaluation Policy:
                                <strong class="font-semibold text-ink">
                                    {{ $reviewer->show_researcher_identity ? 'Researcher Identity Visible' : 'Strict Double-Blind Active (SOP 4.3)' }}
                                </strong>.
                                Blind visibility permissions are managed exclusively by the REO Super Administrator.
                            </p>
                        </div>
                    @endif

                    {{-- Committee Officer (Secretariat / Chair / Super Admin) Profile --}}
                    @if (($user->isSecretariat() || $user->isChair() || $user->isSuperAdmin()) && $committeeMember)
                        <div class="pt-5 border-t border-hairline-subtle space-y-4">
                            <h3 class="font-heading text-sm font-bold text-ink">REO Officer Designation</h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="title" class="reo-label">Academic or Honorary Title</label>
                                    <input
                                        id="title"
                                        name="title"
                                        type="text"
                                        value="{{ old('title', $committeeMember->title) }}"
                                        placeholder="Dr., Prof., Atty."
                                        class="reo-input"
                                    >
                                </div>
                                <div>
                                    <label for="position_label" class="reo-label">Position Label</label>
                                    <input
                                        id="position_label"
                                        name="position_label"
                                        type="text"
                                        value="{{ old('position_label', $committeeMember->position_label) }}"
                                        placeholder="Chair, Research Ethics Office"
                                        class="reo-input"
                                    >
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Email Notification Preferences (Quiet Borderless Tonal List) --}}
                    <div class="pt-5 border-t border-hairline-subtle space-y-3">
                        <div>
                            <h3 class="font-heading text-sm font-bold text-ink">Email Notification Preferences</h3>
                            <p class="text-xs text-ink-muted mt-0.5">
                                Choose which institutional workflow updates are sent to your email address in addition to in-portal notifications.
                            </p>
                        </div>

                        <div class="reo-panel-muted !p-1.5 divide-y divide-hairline-subtle/80">
                            <label class="flex items-start gap-3 p-3 rounded-lg hover:bg-surface-card/70 transition-colors duration-150 cursor-pointer">
                                <input
                                    type="checkbox"
                                    name="email_preferences[enabled]"
                                    value="1"
                                    @checked(old('email_preferences.enabled', $emailPreferences['enabled'] ?? true))
                                    class="mt-0.5 w-4 h-4 rounded border-hairline-strong accent-crimson shrink-0"
                                >
                                <span class="text-sm">
                                    <span class="font-semibold text-ink block">Enable portal email notifications</span>
                                    <span class="text-xs text-ink-muted">Master toggle for non-security automated emails.</span>
                                </span>
                            </label>

                            <label class="flex items-start gap-3 p-3 rounded-lg hover:bg-surface-card/70 transition-colors duration-150 cursor-pointer">
                                <input
                                    type="checkbox"
                                    name="email_preferences[workflow_updates]"
                                    value="1"
                                    @checked(old('email_preferences.workflow_updates', $emailPreferences['workflow_updates'] ?? true))
                                    class="mt-0.5 w-4 h-4 rounded border-hairline-strong accent-crimson shrink-0"
                                >
                                <span class="text-sm">
                                    <span class="font-semibold text-ink block">Protocol status &amp; review directives</span>
                                    <span class="text-xs text-ink-muted">Intake triage outcomes, revision requests, OR/CV verifications, and ethics clearance issuance.</span>
                                </span>
                            </label>

                            <label class="flex items-start gap-3 p-3 rounded-lg hover:bg-surface-card/70 transition-colors duration-150 cursor-pointer">
                                <input
                                    type="checkbox"
                                    name="email_preferences[appointments]"
                                    value="1"
                                    @checked(old('email_preferences.appointments', $emailPreferences['appointments'] ?? true))
                                    class="mt-0.5 w-4 h-4 rounded border-hairline-strong accent-crimson shrink-0"
                                >
                                <span class="text-sm">
                                    <span class="font-semibold text-ink block">Hardcopy &amp; pickup appointments</span>
                                    <span class="text-xs text-ink-muted">Scheduled physical drop-off dates and certificate collection notices.</span>
                                </span>
                            </label>

                            <label class="flex items-start gap-3 p-3 rounded-lg hover:bg-surface-card/70 transition-colors duration-150 cursor-pointer">
                                <input
                                    type="checkbox"
                                    name="email_preferences[meetings]"
                                    value="1"
                                    @checked(old('email_preferences.meetings', $emailPreferences['meetings'] ?? true))
                                    class="mt-0.5 w-4 h-4 rounded border-hairline-strong accent-crimson shrink-0"
                                >
                                <span class="text-sm">
                                    <span class="font-semibold text-ink block">Board meetings &amp; agendas</span>
                                    <span class="text-xs text-ink-muted">Meeting schedules, agenda updates, and RSVP reminders.</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="reo-card-footer justify-end">
                    <button type="submit" :disabled="saving" class="reo-btn reo-btn-primary w-full sm:w-auto">
                        <span x-show="saving" x-cloak class="reo-spinner" aria-hidden="true"></span>
                        <span x-text="saving ? 'Saving changes...' : 'Save Account Settings'">Save Account Settings</span>
                    </button>
                </div>
            </form>
        </div>

        {{-- Right Column: Change Password --}}
        <div class="lg:col-span-5 min-w-0">
            <form
                method="POST"
                action="{{ route('account.password.update') }}"
                x-data="{ updating: false }"
                @submit="updating = true"
                class="reo-card overflow-hidden"
            >
                @csrf
                @method('PUT')

                <div class="reo-card-header bg-surface-50">
                    <div>
                        <h2 class="font-heading text-base font-bold text-ink">Update Password</h2>
                        <p class="text-xs text-ink-muted mt-0.5">Use at least 8 characters.</p>
                    </div>
                </div>

                <div class="reo-card-body space-y-4">
                    <div>
                        <label for="current_password" class="reo-label">Current Password *</label>
                        <input
                            id="current_password"
                            name="current_password"
                            type="password"
                            required
                            autocomplete="current-password"
                            @class(['reo-input', 'reo-input-error' => $errors->has('current_password')])
                            @error('current_password') aria-invalid="true" @enderror
                        >
                        @error('current_password')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="new_password" class="reo-label">New Password *</label>
                        <input
                            id="new_password"
                            name="password"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            @class(['reo-input', 'reo-input-error' => $errors->has('password')])
                            @error('password') aria-invalid="true" @enderror
                        >
                        @error('password')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="new_password_confirmation" class="reo-label">Confirm New Password *</label>
                        <input
                            id="new_password_confirmation"
                            name="password_confirmation"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            class="reo-input"
                        >
                    </div>
                </div>

                <div class="reo-card-footer justify-end">
                    <button type="submit" :disabled="updating" class="reo-btn reo-btn-secondary w-full sm:w-auto">
                        <span x-show="updating" x-cloak class="reo-spinner" aria-hidden="true"></span>
                        <span x-text="updating ? 'Updating...' : 'Change Password'">Change Password</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app>
