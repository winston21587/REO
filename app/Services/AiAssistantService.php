<?php

namespace App\Services;

use App\Enums\ReviewType;
use App\Enums\UserRole;
use App\Models\Protocol;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiAssistantService
{
    /**
     * Recommend WMSU REO review type (Exempt / Expedited / Full Board).
     * Fallback chain: OpenRouter -> Groq -> Deterministic NEGRIHP 2022 Rules.
     *
     * @return array{
     *     review_type: ReviewType,
     *     review_type_value: string,
     *     label: string,
     *     confidence: float,
     *     reasoning: string,
     *     provider: string,
     *     model: string
     * }
     */
    public function recommendReviewType(string $studyTitle, ?Protocol $protocol = null): array
    {
        $title = trim($studyTitle) ?: ($protocol?->study_title ?? '');
        $contextLines = [];
        $hasConsentForm = false;

        if ($protocol) {
            $protocol->loadMissing('currentDocuments');

            if ($protocol->category_name_snapshot) {
                $contextLines[] = "- Research Category: {$protocol->category_name_snapshot}";
            }
            if ($protocol->project_type) {
                $contextLines[] = "- Project Type: {$protocol->project_type}";
            }
            if ($protocol->research_type) {
                $contextLines[] = "- Methodology / Type: {$protocol->research_type}";
            }

            $docLabels = $protocol->currentDocuments
                ->pluck('slot_label_snapshot')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (! empty($docLabels)) {
                $contextLines[] = '- Attached Documents: ' . implode(', ', $docLabels);
                $hasConsentForm = collect($docLabels)->contains(
                    static fn (string $label): bool => stripos($label, 'consent') !== false || stripos($label, 'icf') !== false
                );
                $contextLines[] = '- Informed Consent Form Present: ' . ($hasConsentForm ? 'YES' : 'NO');
            }
        }

        $systemPrompt = 'You are the Ethics Review Specialist for the Western Mindanao State University Research Ethics Office (WMSU REO). Classify research protocols into EXACTLY ONE category (EXEMPT, EXPEDITED, or FULL BOARD) pursuant to NEGRIHP 2022 and WMSU REO SOPs 04, 05, and 06. Always respond in the exact format: CATEGORY: concise ethical justification.';

        $userPrompt = "Evaluate the following protocol:\nResearch Title: \"{$title}\"\n"
            . (! empty($contextLines) ? "Metadata:\n" . implode("\n", $contextLines) . "\n" : '')
            . "\nCriteria:\n"
            . "- EXEMPT (SOP 04): No human participants, anonymized public/secondary data, educational evaluation, or minimal-risk anonymous public surveys with no vulnerable groups.\n"
            . "- EXPEDITED (SOP 05): Human participants with no more than minimal risk, non-vulnerable populations, non-invasive standard surveys/interviews/physiological measurements.\n"
            . "- FULL BOARD (SOP 06): More than minimal risk, vulnerable groups (minors, pregnant women with fetal risk, prisoners, indigenous peoples, persons with cognitive/mental disability), clinical trials, invasive procedures, or highly sensitive topics.\n\n"
            . 'Respond with ONLY: CATEGORY: concise rationale.';

        [$rawOutput, $provider, $model] = $this->callChatCompletion($systemPrompt, $userPrompt, 350);

        if ($rawOutput !== null && $rawOutput !== '') {
            $reviewType = $this->parseReviewType($rawOutput);
            $reasoning = $this->extractReasoning($rawOutput);

            return [
                'review_type' => $reviewType,
                'review_type_value' => $reviewType->value,
                'label' => $reviewType->label(),
                'confidence' => 0.85,
                'reasoning' => $reasoning !== '' ? $reasoning : 'Classified pursuant to WMSU REO SOPs and NEGRIHP 2022 risk criteria.',
                'provider' => $provider,
                'model' => $model,
            ];
        }

        // Deterministic NEGRIHP 2022 heuristic fallback
        [$fallbackType, $fallbackReason] = $this->heuristicReviewType($title, $hasConsentForm);

        return [
            'review_type' => $fallbackType,
            'review_type_value' => $fallbackType->value,
            'label' => $fallbackType->label(),
            'confidence' => 0.65,
            'reasoning' => $fallbackReason,
            'provider' => 'Rule-Based Engine',
            'model' => 'NEGRIHP-2022-Heuristic',
        ];
    }

    /**
     * Recommend best-fit ethics reviewers based on actual DB expertise with COI exclusion.
     * Fallback chain: OpenRouter -> Groq -> Deterministic expertise scoring.
     *
     * @return array{
     *     recommended: ?array{id: int, name: string, expertise: string, affiliation: ?string},
     *     candidates: list<array{id: int, name: string, expertise: string, affiliation: ?string, score: int}>,
     *     provider: string,
     *     model: string
     * }
     */
    public function suggestReviewers(string $studyTitle, ?Protocol $protocol = null, int $limit = 3): array
    {
        $title = trim($studyTitle) ?: ($protocol?->study_title ?? '');
        $excludeUserId = $protocol?->researcher?->user_id;

        $reviewers = User::query()
            ->where('role', UserRole::Reviewer->value)
            ->where('is_active', true)
            ->when($excludeUserId !== null, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->with('reviewer')
            ->get()
            ->filter(static fn (User $u): bool => $u->reviewer === null || $u->reviewer->is_available)
            ->values();

        if ($reviewers->isEmpty()) {
            return [
                'recommended' => null,
                'candidates' => [],
                'provider' => 'None',
                'model' => 'None',
            ];
        }

        $roster = $reviewers->map(static fn (User $u): array => [
            'id' => $u->id,
            'name' => $u->full_name,
            'first_name' => $u->first_name,
            'last_name' => $u->last_name,
            'expertise' => trim((string) ($u->reviewer?->expertise ?: 'General Research Ethics')),
            'affiliation' => $u->reviewer?->affiliation,
        ])->all();

        $ranked = $this->scoreReviewersByExpertise($title, $roster);

        $optionsText = '';
        foreach ($roster as $i => $rev) {
            $optionsText .= ($i + 1) . ". {$rev['name']}\n   Expertise: {$rev['expertise']}\n";
        }

        $systemPrompt = "You are the WMSU REO Reviewer Assignment Coordinator (SOP 05 / SOP 06). Select the single best reviewer whose expertise matches the study protocol.\n\nAvailable Reviewers:\n{$optionsText}\nRespond with ONLY the exact full name of the best reviewer from the list above.";
        $userPrompt = "Research Title: \"{$title}\"\nBest Reviewer Name:";

        [$rawOutput, $provider, $model] = $this->callChatCompletion($systemPrompt, $userPrompt, 80);

        $matched = null;
        if ($rawOutput !== null && $rawOutput !== '') {
            $matched = $this->matchReviewerByName($rawOutput, $roster);
        }

        if ($matched !== null) {
            // Place AI-selected reviewer first while preserving ranked backup candidates
            $top = [
                'id' => $matched['id'],
                'name' => $matched['name'],
                'expertise' => $matched['expertise'],
                'affiliation' => $matched['affiliation'],
            ];

            $candidates = collect($ranked)
                ->reject(static fn (array $r) => $r['id'] === $matched['id'])
                ->prepend(array_merge($top, ['score' => 100]))
                ->take($limit)
                ->values()
                ->all();

            return [
                'recommended' => $top,
                'candidates' => $candidates,
                'provider' => $provider,
                'model' => $model,
            ];
        }

        $fallbackTop = $ranked[0] ?? null;

        return [
            'recommended' => $fallbackTop ? [
                'id' => $fallbackTop['id'],
                'name' => $fallbackTop['name'],
                'expertise' => $fallbackTop['expertise'],
                'affiliation' => $fallbackTop['affiliation'],
            ] : null,
            'candidates' => array_slice($ranked, 0, $limit),
            'provider' => 'Rule-Based Engine',
            'model' => 'Expertise-Keyword-Matcher',
        ];
    }

    /**
     * Execute OpenRouter -> Groq HTTP fallback strictly via config('services.ai.*').
     *
     * @return array{0: ?string, 1: string, 2: string}
     */
    private function callChatCompletion(string $systemPrompt, string $userPrompt, int $maxTokens): array
    {
        $timeout = (int) config('services.ai.timeout', 25);

        // 1. OpenRouter
        $orKey = config('services.ai.openrouter.api_key');
        if (filled($orKey)) {
            $orUrl = (string) config('services.ai.openrouter.url');
            $orModel = (string) config('services.ai.openrouter.model');

            try {
                /** @var Response $response */
                $response = Http::timeout($timeout)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $orKey,
                        'Content-Type' => 'application/json',
                        'HTTP-Referer' => (string) config('app.url'),
                        'X-Title' => (string) config('app.name'),
                    ])
                    ->post($orUrl, [
                        'model' => $orModel,
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userPrompt],
                        ],
                        'temperature' => 0.1,
                        'max_tokens' => $maxTokens,
                    ]);

                if ($response->successful()) {
                    $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
                    if ($content !== '') {
                        return [$content, 'OpenRouter', $orModel];
                    }
                } else {
                    Log::warning('OpenRouter AI request failed', ['status' => $response->status()]);
                }
            } catch (\Throwable $e) {
                Log::warning('OpenRouter AI request exception', ['error' => $e->getMessage()]);
            }
        }

        // 2. Groq (native Laravel HTTP — zero third-party SDK)
        $groqKey = config('services.ai.groq.api_key');
        if (filled($groqKey)) {
            $groqUrl = (string) config('services.ai.groq.url');
            $groqModel = (string) config('services.ai.groq.model');

            try {
                /** @var Response $response */
                $response = Http::timeout($timeout)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $groqKey,
                        'Content-Type' => 'application/json',
                    ])
                    ->post($groqUrl, [
                        'model' => $groqModel,
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userPrompt],
                        ],
                        'temperature' => 0.1,
                        'max_tokens' => $maxTokens,
                    ]);

                if ($response->successful()) {
                    $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
                    if ($content !== '') {
                        return [$content, 'Groq', $groqModel];
                    }
                } else {
                    Log::warning('Groq AI request failed', ['status' => $response->status()]);
                }
            } catch (\Throwable $e) {
                Log::warning('Groq AI request exception', ['error' => $e->getMessage()]);
            }
        }

        return [null, 'Rule-Based Engine', 'Local-Fallback'];
    }

    private function parseReviewType(string $rawOutput): ReviewType
    {
        if (preg_match('/\b(FULL\s+BOARD|EXPEDITED|EXEMPT)\b/i', $rawOutput, $matches)) {
            $token = strtoupper(preg_replace('/\s+/', ' ', $matches[1]));

            return match ($token) {
                'FULL BOARD' => ReviewType::FullBoard,
                'EXEMPT' => ReviewType::Exempt,
                default => ReviewType::Expedited,
            };
        }

        return ReviewType::Expedited;
    }

    private function extractReasoning(string $rawOutput): string
    {
        $clean = trim($rawOutput);
        if (preg_match('/(?:\*\*|#)*(?:EXEMPT|EXPEDITED|FULL\s+BOARD)(?:\*\*|#)*\s*[:\-]\s*(.+)/is', $clean, $matches)) {
            return trim(preg_replace('/\s+/', ' ', $matches[1]));
        }

        return trim(preg_replace('/\s+/', ' ', $clean));
    }

    /**
     * @return array{0: ReviewType, 1: string}
     */
    private function heuristicReviewType(string $title, bool $hasConsentForm): array
    {
        $lower = strtolower($title);

        if (preg_match('/\b(child|children|pediatric|minor|minors|infant|prisoner|inmate|indigenous|pregnant|fetal|mental health|psychiatric|cognitive|disability|hiv|aids|trauma|abuse|violence|suicide|clinical trial|experimental drug|surgery|surgical|biopsy|invasive)\b/i', $lower)) {
            return [
                ReviewType::FullBoard,
                'Title indicates potentially vulnerable participants, sensitive topics, or greater-than-minimal risk procedures (NEGRIHP 2022 / SOP 06).',
            ];
        }

        if ($hasConsentForm || preg_match('/\b(patient|patients|nurses|teachers|students|employees|farmers|respondents|participants|survey|interview|questionnaire|focus group|lived experience|perception|attitude|satisfaction|blood pressure|saliva|exercise|fitness)\b/i', $lower)) {
            return [
                ReviewType::Expedited,
                'Protocol involves direct human participant interaction with minimal-risk procedures (NEGRIHP 2022 / SOP 05).',
            ];
        }

        return [
            ReviewType::Exempt,
            'No vulnerable populations or invasive human interventions detected; likely eligible for Exempt Review evaluation (NEGRIHP 2022 / SOP 04).',
        ];
    }

    /**
     * @param  list<array{id: int, name: string, first_name: string, last_name: string, expertise: string, affiliation: ?string}>  $roster
     * @return ?array{id: int, name: string, first_name: string, last_name: string, expertise: string, affiliation: ?string}
     */
    private function matchReviewerByName(string $predicted, array $roster): ?array
    {
        $needle = strtolower(trim(preg_replace('/[^\w\s.\-]/u', '', $predicted) ?: ''));
        if ($needle === '') {
            return null;
        }

        foreach ($roster as $rev) {
            if (strtolower($rev['name']) === $needle) {
                return $rev;
            }
        }

        foreach ($roster as $rev) {
            if (stripos($rev['name'], $needle) !== false || stripos($needle, $rev['name']) !== false) {
                return $rev;
            }
        }

        foreach ($roster as $rev) {
            if (strtolower($rev['last_name']) === $needle || stripos($needle, strtolower($rev['last_name'])) !== false) {
                return $rev;
            }
        }

        return null;
    }

    /**
     * @param  list<array{id: int, name: string, first_name: string, last_name: string, expertise: string, affiliation: ?string}>  $roster
     * @return list<array{id: int, name: string, expertise: string, affiliation: ?string, score: int}>
     */
    private function scoreReviewersByExpertise(string $title, array $roster): array
    {
        $lowerTitle = strtolower($title);
        $stopWords = ['the', 'and', 'for', 'with', 'this', 'that', 'from', 'are', 'was', 'were', 'has', 'have', 'been', 'will', 'into', 'among', 'study', 'analysis', 'research'];
        $titleWords = array_values(array_filter(
            preg_split('/[^a-z0-9]+/', $lowerTitle) ?: [],
            static fn (string $w): bool => strlen($w) > 3 && ! in_array($w, $stopWords, true)
        ));

        $domains = [
            'medical' => ['clinical', 'health', 'nursing', 'patient', 'hospital', 'disease', 'treatment', 'therapy', 'biomedical', 'nutrition', 'maternal'],
            'social' => ['psychology', 'sociology', 'community', 'behavior', 'lived', 'qualitative', 'perception', 'cultural', 'indigenous', 'social'],
            'education' => ['student', 'teacher', 'school', 'curriculum', 'learning', 'pedagogy', 'academic', 'university', 'classroom'],
            'computing' => ['software', 'algorithm', 'ai', 'machine', 'data', 'privacy', 'digital', 'system', 'technology', 'computing', 'cyber'],
            'agriculture' => ['farm', 'crop', 'soil', 'fisheries', 'forestry', 'environmental', 'agriculture', 'biodiversity'],
        ];

        $scored = [];
        foreach ($roster as $rev) {
            $score = 0;
            $expertiseLower = strtolower($rev['expertise'] . ' ' . ($rev['affiliation'] ?? ''));

            foreach (preg_split('/[,;]+/', $expertiseLower) ?: [] as $term) {
                $term = trim($term);
                if ($term === '') {
                    continue;
                }
                if (str_contains($lowerTitle, $term)) {
                    $score += 6;
                }
                foreach ($titleWords as $word) {
                    if (str_contains($term, $word) || str_contains($word, $term)) {
                        $score += 3;
                    }
                }
            }

            foreach ($domains as $domainKey => $keywords) {
                if (str_contains($expertiseLower, $domainKey) || collect($keywords)->contains(fn ($k) => str_contains($expertiseLower, $k))) {
                    foreach ($keywords as $kw) {
                        if (str_contains($lowerTitle, $kw)) {
                            $score += 2;
                        }
                    }
                }
            }

            $scored[] = [
                'id' => $rev['id'],
                'name' => $rev['name'],
                'expertise' => $rev['expertise'],
                'affiliation' => $rev['affiliation'],
                'score' => $score,
            ];
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $scored;
    }
}
