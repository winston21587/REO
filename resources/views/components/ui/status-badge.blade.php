@props([
    'status' => null,
    'label' => null,
])

@php
    use App\Enums\OrStatus;
    use App\Enums\ProtocolStatus;
    use App\Enums\ReviewType;
    use App\Enums\RevisionStatus;

    $rawValue = '';
    $resolvedLabel = $label;

    if ($status instanceof ProtocolStatus) {
        $rawValue = $status->value;
        $resolvedLabel ??= $status->label();
    } elseif ($status instanceof OrStatus) {
        $rawValue = $status->value;
        $resolvedLabel ??= $status->label();
    } elseif ($status instanceof ReviewType) {
        $rawValue = $status->value;
        $resolvedLabel ??= $status->label();
    } elseif ($status instanceof RevisionStatus) {
        $rawValue = $status->value;
        $resolvedLabel ??= $status->label();
    } else {
        $rawValue = strtolower(trim((string) $status));
        if ($resolvedLabel === null) {
            $enumMatch = ProtocolStatus::tryFrom($rawValue)
                ?? OrStatus::tryFrom($rawValue)
                ?? ReviewType::tryFrom($rawValue)
                ?? RevisionStatus::tryFrom($rawValue);

            $resolvedLabel = $enumMatch
                ? $enumMatch->label()
                : ($rawValue !== '' ? ucwords(str_replace(['_', '-'], ' ', $rawValue)) : 'Unknown');
        }
    }

    $toneClass = match ($rawValue) {
        'pending_intake',
        'awaiting_hardcopy',
        'awaiting_classification',
        'pending',
        'triage',
        'waiting' => 'reo-status-triage',

        'needs_reviewer',
        'assigned',
        'in_progress',
        'screened',
        'expedited' => 'reo-status-assigned',

        'under_review',
        'reviewing_revisions',
        'revision_submitted',
        'incomplete_resubmitted',
        'ready_for_chair_decision',
        'full_board',
        'submitted' => 'reo-status-review',

        'approved',
        'verified',
        'completed',
        'valid',
        'active',
        'exempt' => 'reo-status-approved',

        'incomplete',
        'waiting_for_revision',
        'disapproved',
        'rejected',
        'invalid',
        'action_required',
        'minor_modifications',
        'major_modifications',
        'inactive' => 'reo-status-action',

        default => 'reo-status-neutral',
    };
@endphp

<span {{ $attributes->merge(['class' => "reo-status {$toneClass}"]) }}>
    {{ $resolvedLabel }}
</span>
