@php
    $logoPath = ($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png');
    $initialAffiliation = old('affiliation_type', 'internal');
    $initialCollegeId = (string) old('college_id', '');
    $initialDepartmentId = (string) old('department_id', '');
    $initialProgramId = (string) old('program_id', '');
@endphp

<x-layouts.guest title="Researcher Registration | WMSU REO Portal">
    <header class="sticky top-0 z-30 reo-safe-top bg-surface-card/95 backdrop-blur-md shadow-[0_1px_0_rgba(28,25,23,0.06)]">
        <div class="max-w-3xl mx-auto h-16 px-4 sm:px-6 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 min-w-0">
                <img src="{{ $logoPath }}" alt="WMSU Research Ethics Office Seal" width="32" height="32" class="w-8 h-8 object-contain shrink-0">
                <span class="font-heading text-sm font-extrabold text-ink truncate">WMSU REO Portal</span>
            </a>
            <a href="{{ route('login') }}" class="reo-btn reo-btn-secondary reo-btn-sm shrink-0">Sign In</a>
        </div>
    </header>

    <main class="reo-page-enter reo-safe-bottom flex-1 max-w-3xl w-full mx-auto px-4 sm:px-6 py-8 sm:py-10">
        <div
            class="reo-card overflow-hidden"
            x-data="{
                academicStructure: @js($academicStructure),
                affiliationType: @js($initialAffiliation),
                collegeId: @js($initialCollegeId),
                departmentId: @js($initialDepartmentId),
                programId: @js($initialProgramId),
                submitting: false,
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
        >
            <div class="px-6 py-5 sm:px-8 border-b border-hairline-subtle bg-surface-50">
                <h1 class="font-heading text-2xl font-bold text-ink">Create Researcher Account</h1>
                <p class="mt-1 text-sm text-ink-muted leading-relaxed">
                    Register to submit research ethics protocols to WMSU REO and track clearance progress. Email verification via a 6-digit OTP is required.
                </p>
            </div>

            <form
                method="POST"
                action="{{ route('register.store') }}"
                @submit="submitting = true"
                class="p-6 sm:p-8 space-y-7"
            >
                @csrf

                {{-- Investigator Identity --}}
                <fieldset class="space-y-4">
                    <legend class="font-heading text-sm font-bold text-ink pb-2 border-b border-hairline-subtle w-full">
                        1. Principal Investigator Details
                    </legend>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="first_name" class="reo-label">First Name *</label>
                            <input
                                id="first_name"
                                name="first_name"
                                type="text"
                                value="{{ old('first_name') }}"
                                required
                                autocomplete="given-name"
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
                                value="{{ old('middle_name') }}"
                                autocomplete="additional-name"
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
                                value="{{ old('last_name') }}"
                                required
                                autocomplete="family-name"
                                @class(['reo-input', 'reo-input-error' => $errors->has('last_name')])
                                @error('last_name') aria-invalid="true" @enderror
                            >
                            @error('last_name')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="email" class="reo-label">Email Address *</label>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                value="{{ old('email') }}"
                                required
                                autocomplete="email"
                                placeholder="researcher@wmsu.edu.ph"
                                @class(['reo-input', 'reo-input-error' => $errors->has('email')])
                                @error('email') aria-invalid="true" @enderror
                            >
                            @error('email')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="contact_number" class="reo-label">Contact Number</label>
                            <input
                                id="contact_number"
                                name="contact_number"
                                type="tel"
                                value="{{ old('contact_number') }}"
                                autocomplete="tel"
                                placeholder="09XX-XXX-XXXX"
                                @class(['reo-input', 'reo-input-error' => $errors->has('contact_number')])
                            >
                            @error('contact_number')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </fieldset>

                {{-- Institutional Affiliation --}}
                <fieldset class="space-y-4 pt-2 border-t border-hairline-subtle">
                    <legend class="font-heading text-sm font-bold text-ink pt-2">
                        2. Institutional Affiliation
                    </legend>

                    <input type="hidden" name="affiliation_type" :value="affiliationType">

                    <div class="reo-segmented grid-cols-2">
                        <button
                            type="button"
                            @click="affiliationType = 'internal'"
                            class="reo-segmented-btn"
                            :class="affiliationType === 'internal' ? 'reo-segmented-btn-active' : ''"
                        >
                            WMSU Internal
                        </button>
                        <button
                            type="button"
                            @click="affiliationType = 'external'"
                            class="reo-segmented-btn"
                            :class="affiliationType === 'external' ? 'reo-segmented-btn-active' : ''"
                        >
                            External Researcher
                        </button>
                    </div>

                    {{-- Internal WMSU Cascading College -> Department -> Program --}}
                    <div
                        x-show="affiliationType === 'internal'"
                        x-transition:enter="transition-[opacity,transform] duration-180 reo-ease-out"
                        x-transition:enter-start="opacity-0 translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        class="grid grid-cols-1 sm:grid-cols-3 gap-4"
                    >
                        <div>
                            <label for="college_id" class="reo-label">WMSU College *</label>
                            <select
                                id="college_id"
                                name="college_id"
                                x-model="collegeId"
                                @change="onCollegeChange()"
                                :required="affiliationType === 'internal'"
                                :disabled="affiliationType !== 'internal'"
                                @class(['reo-select', 'reo-input-error' => $errors->has('college_id')])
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

                        <div>
                            <label for="department_id" class="reo-label">Department</label>
                            <select
                                id="department_id"
                                name="department_id"
                                x-model="departmentId"
                                @change="onDepartmentChange()"
                                :disabled="affiliationType !== 'internal' || departments.length === 0"
                                @class(['reo-select', 'reo-input-error' => $errors->has('department_id')])
                            >
                                <option value="" x-text="collegeId ? (departments.length ? 'Select department' : 'No departments listed') : 'Select college first'"></option>
                                <template x-for="dept in departments" :key="dept.id">
                                    <option :value="String(dept.id)" x-text="dept.name"></option>
                                </template>
                            </select>
                            @error('department_id')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="program_id" class="reo-label">Academic Program</label>
                            <select
                                id="program_id"
                                name="program_id"
                                x-model="programId"
                                :disabled="affiliationType !== 'internal' || programs.length === 0"
                                @class(['reo-select', 'reo-input-error' => $errors->has('program_id')])
                            >
                                <option value="" x-text="departmentId ? (programs.length ? 'Select program' : 'No programs listed') : 'Select department first'"></option>
                                <template x-for="prog in programs" :key="prog.id">
                                    <option :value="String(prog.id)" x-text="prog.name"></option>
                                </template>
                            </select>
                            @error('program_id')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- External Institution Fields --}}
                    <div
                        x-show="affiliationType === 'external'"
                        x-cloak
                        x-transition:enter="transition-[opacity,transform] duration-180 reo-ease-out"
                        x-transition:enter-start="opacity-0 translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                    >
                        <div class="sm:col-span-2">
                            <label for="institution" class="reo-label">Institution or Organization *</label>
                            <input
                                id="institution"
                                name="institution"
                                type="text"
                                value="{{ old('institution', old('college_name')) }}"
                                :required="affiliationType === 'external'"
                                :disabled="affiliationType !== 'external'"
                                placeholder="University, hospital, agency, or research institute"
                                @class(['reo-input', 'reo-input-error' => $errors->has('institution') || $errors->has('college_name')])
                            >
                            @error('institution')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="department_name" class="reo-label">Unit or Department</label>
                            <input
                                id="department_name"
                                name="department_name"
                                type="text"
                                value="{{ old('department_name') }}"
                                :disabled="affiliationType !== 'external'"
                                placeholder="Optional unit or division"
                                class="reo-input"
                            >
                        </div>

                        <div>
                            <label for="program_name" class="reo-label">Degree Program or Role</label>
                            <input
                                id="program_name"
                                name="program_name"
                                type="text"
                                value="{{ old('program_name') }}"
                                :disabled="affiliationType !== 'external'"
                                placeholder="Optional program or title"
                                class="reo-input"
                            >
                        </div>
                    </div>
                </fieldset>

                {{-- Password --}}
                <fieldset class="space-y-4 pt-2 border-t border-hairline-subtle">
                    <legend class="font-heading text-sm font-bold text-ink pt-2">
                        3. Account Security
                    </legend>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="password" class="reo-label">Password *</label>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="At least 8 characters"
                                @class(['reo-input', 'reo-input-error' => $errors->has('password')])
                                @error('password') aria-invalid="true" @enderror
                            >
                            @error('password')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="password_confirmation" class="reo-label">Confirm Password *</label>
                            <input
                                id="password_confirmation"
                                name="password_confirmation"
                                type="password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Re-enter password"
                                class="reo-input"
                            >
                        </div>
                    </div>
                </fieldset>

                <div class="pt-4 border-t border-hairline-subtle flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <p class="text-xs text-ink-muted max-w-md leading-relaxed">
                        By registering, you agree to the
                        <a href="{{ route('legal.terms') }}" class="font-semibold text-crimson hover:underline">Terms of Service</a>
                        and
                        <a href="{{ route('legal.privacy') }}" class="font-semibold text-crimson hover:underline">Privacy Policy</a>.
                    </p>

                    <button type="submit" :disabled="submitting" class="reo-btn reo-btn-primary w-full sm:w-auto shrink-0">
                        <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                        <span x-text="submitting ? 'Creating account...' : 'Create Researcher Account'">Create Researcher Account</span>
                    </button>
                </div>
            </form>
        </div>
    </main>
</x-layouts.guest>
