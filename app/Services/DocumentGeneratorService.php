<?php

namespace App\Services;

use App\Enums\DocumentScope;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Enums\RevisionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Protocol;
use App\Models\ProtocolAuditLog;
use App\Models\ProtocolDocument;
use App\Models\ProtocolFeedback;
use App\Models\ProtocolRevision;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;

class DocumentGeneratorService
{
    public function __construct(
        private readonly ProtocolStorageService $storage,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * Boot TCPDF read-only precompiled font directory BEFORE instantiating Fpdi.
     * NEVER calls TCPDF_FONTS::addTTFfont() or writes into public/ at runtime.
     */
    private function ensureReadOnlyTcpdfFontPath(): string
    {
        $fontsDir = rtrim(str_replace('\\', '/', (string) config('reo.templates.tcpdf_fonts_dir', resource_path('fonts/tcpdf'))), '/') . '/';

        if (! defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', $fontsDir);
        }

        return $fontsDir;
    }

    private function resolveAvailableFont(string $preferred, string $fallback = 'helvetica'): string
    {
        $fontsDir = $this->ensureReadOnlyTcpdfFontPath();

        return is_file($fontsDir . $preferred . '.php') ? $preferred : $fallback;
    }

    /**
     * ColetteFont-Regular only contains glyphs for basic ASCII letters, digits, spaces,
     * and minimal punctuation (no hyphens, parentheses, ampersands, or accented Latin).
     */
    private function canUseColette(string $text): bool
    {
        return $text !== '' && preg_match('/^[A-Za-z0-9\s.,:;!?\'"‘’“”…]+$/u', $text) === 1;
    }

    private function requiresUnicodeFont(string $text): bool
    {
        return preg_match('/[^\x20-\x7E\xA0-\xFF\r\n\t]/u', $text) === 1;
    }

    /**
     * Locate a precompiled read-only TCPDF font PHP definition file from either
     * the application's read-only font bundle or TCPDF's bundled vendor fonts.
     */
    private function resolveTcpdfFontFile(string $family, string $style = ''): ?string
    {
        $filename = strtolower(str_replace(' ', '', $family)) . strtolower($style) . '.php';
        $customDir = $this->ensureReadOnlyTcpdfFontPath();

        if (is_file($customDir . $filename)) {
            return $customDir . $filename;
        }

        $tcpdfFile = (new \ReflectionClass(\TCPDF::class))->getFileName();
        if (is_string($tcpdfFile)) {
            $vendorDir = rtrim(str_replace('\\', '/', dirname($tcpdfFile)), '/') . '/fonts/';
            if (is_file($vendorDir . $filename)) {
                return $vendorDir . $filename;
            }
        }

        return null;
    }

    /**
     * Register a precompiled read-only TCPDF font family without writing to disk.
     *
     * @param  list<string>  $styles
     */
    private function registerTcpdfFont(Fpdi $pdf, string $family, array $styles = ['', 'B']): bool
    {
        $registeredBase = false;

        foreach ($styles as $style) {
            $fontFile = $this->resolveTcpdfFontFile($family, $style);
            if ($fontFile !== null) {
                $pdf->AddFont($family, $style, $fontFile);
                if ($style === '') {
                    $registeredBase = true;
                }
            }
        }

        return $registeredBase;
    }

    /**
     * Normalize envelope input to color-only text because Result-of-Review-Form(NEW).pdf
     * already prints "placed in a long ____________ expanded envelop."
     */
    private function normalizeEnvelopeColor(?string $raw): string
    {
        $value = trim((string) ($raw ?? ''));
        if ($value === '') {
            return 'Brown';
        }

        $cleaned = preg_replace('/\b(?:long|expanded|expanding|envelopes?|envelops?)\b/iu', '', $value) ?? $value;
        $cleaned = preg_replace('/(?:\s*,\s*)+/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = trim($cleaned, " \t\n\r\0\x0B,-/");

        return $cleaned !== '' ? $cleaned : 'Brown';
    }

    /**
     * Render UTF-8 Result of Review / Recommendation Letter PDF using TCPDF + FPDI
     * calibrated to resources/templates/pdf/Result-of-Review-Form(NEW).pdf (215.9 x 330.2 mm).
     *
     * @param  array{
     *     title?: ?string,
     *     review_type?: ?string,
     *     num_sets?: ?string,
     *     envelope_type?: ?string,
     *     extra_notes?: ?string,
     *     ethics_review_1?: list<string>,
     *     ethics_review_2?: list<string>,
     *     recommended_actions?: list<string>
     * }  $data
     */
    public function renderRecommendationLetterPdf(Protocol $protocol, array $data): string
    {
        $this->ensureReadOnlyTcpdfFontPath();

        $templatePath = (string) config('reo.templates.recommendation_letter_pdf');
        if (! is_file($templatePath)) {
            throw new RuntimeException("Recommendation Letter PDF template not found at {$templatePath}.");
        }

        $pdf = new Fpdi();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCellPadding(0);
        $pdf->setSourceFile($templatePath);
        $tplIdx = $pdf->importPage(1);
        $size = $pdf->getTemplateSize($tplIdx);

        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $pdf->useTemplate($tplIdx, 0, 0, $size['width'], $size['height']);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTextColor(0, 0, 0);

        // Result-of-Review-Form(NEW).pdf uses TimesNewRomanPSMT / TimesNewRomanPS-BoldMT (11pt, #000000).
        // Use TCPDF's built-in `times` (Times-Roman / Times-Bold) for exact visual match, and lazily
        // register `freeserif` (TrueTypeUnicode Times-metric serif) only when non-Latin-1 UTF-8 glyphs
        // (e.g., ₱, —, …, smart quotes, Greek symbols) are present.
        $hasTimes = $this->registerTcpdfFont($pdf, 'times', ['', 'B']);
        $coreSerifFont = $hasTimes ? 'times' : $this->resolveAvailableFont('helvetica');
        $unicodeSerifFont = null;

        $setMatchedFont = function (string $text, string $style = '', float $sizePt = 10.5) use ($pdf, $coreSerifFont, &$unicodeSerifFont): void {
            if ($this->requiresUnicodeFont($text)) {
                if ($unicodeSerifFont === null) {
                    $hasFreeSerif = $this->registerTcpdfFont($pdf, 'freeserif', ['', 'B']);
                    $unicodeSerifFont = $hasFreeSerif ? 'freeserif' : $this->resolveAvailableFont('montserrat', $coreSerifFont);
                }
                $pdf->SetFont($unicodeSerifFont, $style, $sizePt);

                return;
            }

            $pdf->SetFont($coreSerifFont, $style, $sizePt);
        };

        // Full UTF-8 Study Title (strictly within the entitled "___" slot Y=55.2..59.5; never overlaps line above/below)
        $title = preg_replace('/\s+/u', ' ', trim((string) ($data['title'] ?? $protocol->study_title))) ?? '';
        $extraNotesPrefix = '';
        $overflowTitleForContinuation = false;

        $setMatchedFont($title, '', 10.5);
        if ($pdf->GetStringWidth($title) <= 173.0) {
            $pdf->SetXY(28, 55.4);
            $pdf->Cell(174, 4.0, $title, 0, 0, 'L');
        } else {
            $setMatchedFont($title, '', 9.5);
            if ($pdf->GetStringWidth($title) <= 173.0) {
                $pdf->SetXY(28, 55.7);
                $pdf->Cell(174, 3.8, $title, 0, 0, 'L');
            } elseif (mb_strlen($title) <= 165) {
                // Fit long single-line academic title cleanly inside the 174mm blank with gentle scaling
                $setMatchedFont($title, '', 8.8);
                $pdf->SetXY(28, 55.9);
                $pdf->Cell(174, 3.7, $title, 0, 0, 'L', false, '', 1);
            } else {
                // Very long title (>165 chars): fit crisp opening on the blank + print full title in remarks/continuation
                $shortLine = rtrim(mb_substr($title, 0, 130)) . '... (see full title below)';
                $setMatchedFont($shortLine, '', 8.8);
                $pdf->SetXY(28, 55.9);
                $pdf->Cell(174, 3.7, $shortLine, 0, 0, 'L', false, '', 1);
                $extraNotesPrefix = "Full Study Title: {$title}\n";
                $overflowTitleForContinuation = true;
            }
        }

        // Review Type (calibrated directly onto "has been identified as _________________.")
        $reviewTypeLabel = trim((string) ($data['review_type'] ?? $protocol->review_type->label()));
        $setMatchedFont($reviewTypeLabel, '', 10.5);
        $pdf->SetXY(48, 60.4);
        $pdf->Cell(33, 4.0, $reviewTypeLabel, 0, 0, 'L', false, '', 1);

        // Hardcopy sets & envelope color (calibrated onto printed underlines without colliding with adjacent text)
        $numSets = trim((string) ($data['num_sets'] ?? ''));
        if ($numSets !== '') {
            $setMatchedFont($numSets, '', 10.5);
            $pdf->SetXY(118.0, 240.1);
            $pdf->Cell(14.5, 4.0, $numSets, 0, 0, 'C', false, '', 1);
        }

        // Default envelope color to "Brown" and strip redundant "long / expanded / envelope" words
        $envelopeColor = $this->normalizeEnvelopeColor(
            isset($data['envelope_type']) ? (string) $data['envelope_type'] : null
        );
        $setMatchedFont($envelopeColor, '', 10.5);
        $pdf->SetXY(13.0, 245.2);
        $pdf->Cell(23.5, 4.0, $envelopeColor, 0, 0, 'C', false, '', 1);

        // Extra Notes (UTF-8 MultiCell bounded cleanly above Section 2, with Page 2 continuation if lengthy)
        $extraNotes = trim($extraNotesPrefix . trim((string) ($data['extra_notes'] ?? '')));
        $needsContinuationPage = $overflowTitleForContinuation;
        if ($extraNotes !== '') {
            $setMatchedFont($extraNotes, '', 10.0);
            $notesLineCount = $pdf->getNumLines($extraNotes, 186.0);
            if ($notesLineCount <= 6) {
                $pdf->SetXY(15, 125.0);
                $pdf->MultiCell(186, 4.1, $extraNotes, 0, 'L');
            } else {
                $needsContinuationPage = true;
                $previewNote = mb_substr($extraNotes, 0, 420);
                $lastSpace = mb_strrpos($previewNote, ' ');
                if ($lastSpace !== false && $lastSpace > 250) {
                    $previewNote = mb_substr($previewNote, 0, $lastSpace);
                }
                $previewNote = rtrim($previewNote, " \t\n\r\0\x0B.,;:") . "...\n[Continued in full on Page 2 - Consolidated Review Remarks]";
                $setMatchedFont($previewNote, '', 9.5);
                $pdf->SetXY(15, 124.8);
                $pdf->MultiCell(186, 3.9, $previewNote, 0, 'L', false, 1, null, null, true, 0, false, false, 27.5, 'T', false);
            }
        }

        // Calibrated Checkbox Marks (Times Bold centered cleanly inside every template checkbox square)
        $pdf->SetFont($coreSerifFont, 'B', 11);
        $mark = static function (Fpdi $doc, float $x, float $y, float $boxW, float $boxH, string $value, array $selected): void {
            if (in_array($value, array_map('strval', $selected), true)) {
                $doc->SetXY($x, $y);
                $doc->Cell($boxW, $boxH, 'X', 0, 0, 'C');
            }
        };

        $boxX = 12.6;
        $protocolChecks = (array) ($data['ethics_review_1'] ?? []);
        foreach ([1 => 92.0, 2 => 97.0, 3 => 102.0, 4 => 107.0, 5 => 112.0, 6 => 117.0] as $val => $y) {
            $mark($pdf, $boxX, $y, 4.6, 4.6, (string) $val, $protocolChecks);
        }

        $consentChecks = (array) ($data['ethics_review_2'] ?? []);
        foreach ([
            1 => 158.0, 2 => 163.0, 3 => 168.0, 4 => 173.0, 5 => 178.0,
            6 => 183.2, 7 => 188.6, 8 => 193.8, 9 => 199.0, 10 => 204.0,
            11 => 209.0, 12 => 219.2, 13 => 224.2,
        ] as $val => $y) {
            $mark($pdf, $boxX, $y, 4.6, 4.6, (string) $val, $consentChecks);
        }

        $actions = (array) ($data['recommended_actions'] ?? []);
        $mark($pdf, 13.0, 311.2, 6.6, 5.0, '1', $actions);
        $mark($pdf, 13.0, 316.4, 6.6, 5.0, '2', $actions);

        // Append clean institutional continuation page when remarks or full title exceed Page 1 space
        if ($needsContinuationPage) {
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->SetAutoPageBreak(true, 18);
            $pdf->SetMargins(16, 18, 16);

            $pdf->SetTextColor(139, 0, 0);
            $headerTitle = 'WESTERN MINDANAO STATE UNIVERSITY — RESEARCH ETHICS OFFICE';
            $setMatchedFont($headerTitle, 'B', 11.5);
            $pdf->SetXY(16, 18);
            $pdf->Cell($size['width'] - 32, 6, $headerTitle, 0, 1, 'L');

            $pdf->SetTextColor(40, 35, 35);
            $headerSub = 'Result of Review — Consolidated Review Remarks & Instructions (Continuation)';
            $setMatchedFont($headerSub, '', 10.5);
            $pdf->SetX(16);
            $pdf->Cell($size['width'] - 32, 5, $headerSub, 0, 1, 'L');

            $pdf->SetDrawColor(139, 0, 0);
            $pdf->SetLineWidth(0.5);
            $pdf->Line(16, 30.5, $size['width'] - 16, 30.5);

            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetXY(16, 34);
            $pdf->SetFont($coreSerifFont, 'B', 10.5);
            $pdf->Cell(28, 5, 'Protocol Code:', 0, 0, 'L');
            $codeLine = $protocol->display_code . '   (' . $reviewTypeLabel . ')';
            $setMatchedFont($codeLine, '', 10.5);
            $pdf->Cell($size['width'] - 60, 5, $codeLine, 0, 1, 'L');

            $pdf->SetX(16);
            $pdf->SetFont($coreSerifFont, 'B', 10.5);
            $pdf->Cell(28, 5, 'Study Title:', 0, 0, 'L');
            $setMatchedFont($title, '', 10.5);
            $pdf->MultiCell($size['width'] - 60, 5.0, $title, 0, 'L');

            if ($extraNotes !== '') {
                $pdf->Ln(4);
                $pdf->SetX(16);
                $pdf->SetFont($coreSerifFont, 'B', 10.5);
                $pdf->Cell($size['width'] - 32, 5.5, 'Consolidated Reviewer Remarks & Required Modifications:', 0, 1, 'L');
                $pdf->Ln(1);
                $pdf->SetX(16);
                $setMatchedFont($extraNotes, '', 10.5);
                $pdf->MultiCell($size['width'] - 32, 5.2, $extraNotes, 0, 'L');
            }
        }

        return (string) $pdf->Output('Result_of_Review.pdf', 'S');
    }

    /**
     * Persist Recommendation Letter into private/R2 storage, log ProtocolFeedback,
     * and optionally transition protocol to WaitingForRevision BEFORE revisions begin.
     */
    public function saveRecommendationLetter(
        Protocol $protocol,
        User $chair,
        array $data,
        bool $moveToWaitingForRevision = true,
    ): ProtocolDocument {
        $pdfBytes = $this->renderRecommendationLetterPdf($protocol, $data);

        return DB::transaction(function () use ($protocol, $chair, $data, $pdfBytes, $moveToWaitingForRevision): ProtocolDocument {
            $locked = Protocol::with('researcher.user')->whereKey($protocol->id)->lockForUpdate()->firstOrFail();

            $stored = $this->storage->storeBinary($pdfBytes, $locked->id, 'pdf', 'application/pdf');

            $prior = ProtocolDocument::where('protocol_id', $locked->id)
                ->where('role_scope', DocumentScope::RecommendationLetter->value)
                ->where('is_current', true)
                ->latest('version')
                ->lockForUpdate()
                ->first();

            $version = 1;
            if ($prior) {
                $version = $prior->version + 1;
                $prior->forceFill(['is_current' => false])->save();
            }

            $revision = $locked->revisions()->latest('round_number')->first()
                ?? ProtocolRevision::create([
                    'protocol_id' => $locked->id,
                    'round_number' => $locked->current_revision_round,
                    'status' => RevisionStatus::Closed,
                ]);

            $document = ProtocolDocument::create([
                'protocol_id' => $locked->id,
                'revision_id' => $revision->id,
                'document_requirement_id' => null,
                'slot_label_snapshot' => 'Result of Review / Recommendation Letter',
                'role_scope' => DocumentScope::RecommendationLetter,
                'version' => $version,
                'supersedes_document_id' => $prior?->id,
                'is_current' => true,
                'disk' => $stored['disk'],
                'storage_key' => $stored['storage_key'],
                'original_filename' => sprintf('Result_of_Review_%s_v%d.pdf', $locked->display_code, $version),
                'mime_type' => $stored['mime_type'],
                'extension' => 'pdf',
                'size_bytes' => $stored['size_bytes'],
                'sha256' => $stored['sha256'],
                'uploaded_by' => $chair->id,
                'is_visible_to_researcher' => true,
            ]);

            $from = $locked->status;
            $nextStatus = $from;
            if ($moveToWaitingForRevision && in_array($from, [
                ProtocolStatus::UnderReview,
                ProtocolStatus::ReadyForChairDecision,
                ProtocolStatus::ReviewingRevisions,
            ], true)) {
                $nextStatus = ProtocolStatus::WaitingForRevision;
                $locked->forceFill([
                    'status' => $nextStatus,
                    'chair_decision' => 'modifications_required',
                ])->save();

                if ($revision->status === RevisionStatus::UnderReview) {
                    $revision->forceFill(['status' => RevisionStatus::Closed])->save();
                }
            }

            $protocolCount = count((array) ($data['ethics_review_1'] ?? []));
            $consentCount = count((array) ($data['ethics_review_2'] ?? []));
            $feedbackSegments = [
                ($protocolCount > 0 || $consentCount > 0)
                    ? "Issued Result of Review / Recommendation Letter (v{$version}) with {$protocolCount} protocol item(s) and {$consentCount} informed consent item(s) flagged for revision."
                    : "Issued official Result of Review / Recommendation Letter (v{$version}).",
            ];

            if (! empty($data['extra_notes'])) {
                $feedbackSegments[] = trim((string) $data['extra_notes']);
            }
            if (! empty($data['deadline'])) {
                $feedbackSegments[] = 'Revision Deadline: ' . Carbon::parse($data['deadline'])->format('F j, Y');
            }

            ProtocolFeedback::create([
                'protocol_id' => $locked->id,
                'revision_id' => $revision->id,
                'user_id' => $chair->id,
                'author_role' => $chair->role->value,
                'category' => 'recommendation_letter',
                'message' => implode("\n\n", $feedbackSegments),
                'is_visible_to_researcher' => true,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => $locked->id,
                'user_id' => $chair->id,
                'action' => 'Recommendation Letter Issued',
                'from_status' => $from->value,
                'to_status' => $nextStatus->value,
                'description' => "Issued Result of Review / Recommendation Letter v{$version}.",
                'metadata' => [
                    'document_id' => $document->id,
                    'deadline' => $data['deadline'] ?? null,
                    'transitioned_to_waiting_for_revision' => $nextStatus === ProtocolStatus::WaitingForRevision && $from !== $nextStatus,
                ],
                'ip_address' => request()?->ip(),
            ]);

            $issuerLabel = $chair->isChair() ? 'the REO Committee Chair' : 'the REO Secretariat';
            $deadlineLine = ! empty($data['deadline'])
                ? "\n\nRevision Deadline: " . Carbon::parse($data['deadline'])->format('F j, Y')
                : '';

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Result of Review / Recommendation Letter Available',
                message: "Your official Result of Review / Recommendation Letter for \"{$locked->study_title}\" has been issued by {$issuerLabel}. Please inspect the letter in your protocol workspace and submit the required revisions.{$deadlineLine}",
                type: 'document_upload',
            );

            return $document;
        });
    }

    /**
     * Render Cover Letter of Approval PDF using exact calibrated coordinates on
     * resources/templates/pdf/Cover Letter.pdf (A4: 210.02 x 297.01 mm).
     */
    public function renderCoverLetterPdf(Protocol $protocol, array $data): string
    {
        $this->ensureReadOnlyTcpdfFontPath();

        $templatePath = (string) config('reo.templates.cover_letter_pdf');
        if (! is_file($templatePath)) {
            throw new RuntimeException("Cover Letter template not found at {$templatePath}.");
        }

        $pdf = new Fpdi();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCellPadding(0);
        $pdf->setSourceFile($templatePath);
        $tplIdx = $pdf->importPage(1);
        $size = $pdf->getTemplateSize($tplIdx);

        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $pdf->useTemplate($tplIdx, 0, 0, $size['width'], $size['height']);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTextColor(0, 0, 0);

        $reocCode = trim((string) ($data['reoc_code'] ?? $protocol->reoc_code ?? $protocol->display_code));
        $title = trim((string) ($data['study_title'] ?? $protocol->study_title));
        $researchers = trim((string) ($data['researcher_names'] ?? $protocol->researcher?->user?->full_name ?? ''));
        $approvedFormatted = ! empty($data['approved_at']) ? Carbon::parse($data['approved_at'])->format('F j, Y') : now()->format('F j, Y');
        $expiryFormatted = ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->format('F j, Y') : now()->addYear()->format('F j, Y');
        $version = trim((string) ($data['protocol_version'] ?? ('Version ' . max(1, $protocol->current_revision_round + 1))));

        $combinedText = "{$reocCode} {$title} {$researchers} {$version}";
        if ($this->requiresUnicodeFont($combinedText)) {
            $pdf->SetFont($this->resolveAvailableFont('montserrat', 'helvetica'), '', 10.5);
        } else {
            $pdf->SetFont($this->resolveAvailableFont('helvetica'), '', 11);
        }

        // Exact calibrated WMSU REO Cover Letter overlay coordinates from original AdminController
        if ($reocCode !== '') {
            $pdf->SetXY(67, 126.6);
            $pdf->Write(0, $reocCode);
        }

        $pdf->SetXY(67, 139);
        $pdf->MultiCell(103, 4.2, $title, 0, 'L');

        $pdf->SetXY(67, 158);
        $pdf->Write(0, $approvedFormatted);

        $pdf->SetXY(67, 163);
        $pdf->Write(0, $expiryFormatted);

        // Explicitly left-aligned ('L') within 90mm so researcher names never stretch across width
        $pdf->SetXY(67, 172);
        $pdf->MultiCell(90, 4.2, $researchers, 0, 'L');

        if ($version !== '') {
            $pdf->SetXY(67, 199);
            $pdf->Write(0, $version);
        }

        return (string) $pdf->Output('Cover_Letter_of_Approval.pdf', 'S');
    }

    /**
     * Render official institutional WMSU REO Ethics Clearance Certificate PDF by review pathway:
     * - Exempt Review -> Exact calibrated overlay on 2026-Certificate of Exemption template.pdf (SOP 04)
     * - Expedited Review -> Same authentic WMSU REO template proportions & seals with Expedited Clearance title/clause (SOP 05)
     * - Full Board Review -> Same authentic WMSU REO template proportions & seals with Full Board En Banc Clearance title/clause (SOP 06)
     */
    public function renderClearanceCertificatePdf(Protocol $protocol, array $data): string
    {
        $this->ensureReadOnlyTcpdfFontPath();

        $reviewType = $data['review_type'] instanceof ReviewType
            ? $data['review_type']
            : (ReviewType::tryFrom((string) ($data['review_type'] ?? '')) ?? $protocol->review_type);

        $templatePath = (string) config('reo.templates.exemption_certificate_pdf');
        if (is_file($templatePath)) {
            return $this->renderCertificateFromOfficialTemplate($protocol, $reviewType, $data, $templatePath);
        }

        return $this->renderEthicalClearanceCertificate($protocol, $reviewType, $data);
    }

    /**
     * Atomically persist reoc_code, approved_at, expires_at, generate Cover Letter + pathway-specific Certificate,
     * store securely in private/R2 storage, schedule pickup appointment, and notify researcher + secretariat.
     *
     * @return array{protocol: Protocol, cover_letter: ProtocolDocument, certificate: ProtocolDocument}
     */
    public function issueClearancePackage(Protocol $protocol, User $chair, array $payload): array
    {
        return DB::transaction(function () use ($protocol, $chair, $payload): array {
            $locked = Protocol::with(['researcher.user', 'researcher.college', 'revisions'])
                ->whereKey($protocol->id)
                ->lockForUpdate()
                ->firstOrFail();

            $reviewType = ReviewType::tryFrom((string) ($payload['review_type'] ?? ''))
                ?? ($locked->review_type !== ReviewType::Unassigned ? $locked->review_type : ReviewType::Expedited);

            $approvedAt = ! empty($payload['approved_at'])
                ? Carbon::parse($payload['approved_at'])
                : ($locked->approved_at ?? now());

            $expiresAt = ! empty($payload['expires_at'])
                ? Carbon::parse($payload['expires_at'])
                : $approvedAt->copy()->addYears((int) config('reo.certificate.validity_years', 1));

            $reocCode = trim((string) ($payload['reoc_code'] ?? ''))
                ?: ($locked->reoc_code ?: $this->generateUniqueReocCode($locked, $reviewType));

            $from = $locked->status;

            $locked->forceFill([
                'reoc_code' => $reocCode,
                'review_type' => $reviewType,
                'status' => ProtocolStatus::Approved,
                'chair_decision' => 'approved',
                'approved_at' => $approvedAt,
                'expires_at' => $expiresAt,
            ])->save();

            $chairMember = $chair->committeeMember;
            $renderData = [
                'reoc_code' => $reocCode,
                'review_type' => $reviewType,
                'study_title' => trim((string) ($payload['study_title'] ?? $locked->study_title)),
                'researcher_names' => trim((string) ($payload['researcher_names'] ?? $locked->researcher?->user?->full_name ?? '')),
                'affiliation' => $locked->researcher?->resolved_college_name ?? 'Western Mindanao State University',
                'approved_at' => $approvedAt,
                'expires_at' => $expiresAt,
                'protocol_version' => $payload['protocol_version'] ?? ('Version ' . max(1, $locked->current_revision_round + 1)),
                'summary' => trim((string) ($payload['summary'] ?? '')),
                'signatory_name' => trim((string) ($payload['signatory_name'] ?? $chairMember?->formatted_signatory_name ?? $chair->full_name)),
                'signatory_title' => trim((string) ($payload['signatory_title'] ?? $chairMember?->position_label ?? config('reo.certificate.default_chair_title'))),
            ];

            $coverBytes = $this->renderCoverLetterPdf($locked, $renderData);
            $certBytes = $this->renderClearanceCertificatePdf($locked, $renderData);

            $revision = $locked->revisions()->latest('round_number')->first()
                ?? ProtocolRevision::create([
                    'protocol_id' => $locked->id,
                    'round_number' => $locked->current_revision_round,
                    'status' => \App\Enums\RevisionStatus::Closed,
                ]);

            $coverDoc = $this->persistOfficialPdf(
                protocol: $locked,
                revision: $revision,
                chair: $chair,
                scope: DocumentScope::CoverLetter,
                slotLabel: 'Cover Letter of Approval',
                filenamePrefix: 'Cover_Letter',
                pdfBytes: $coverBytes,
            );

            $certDoc = $this->persistOfficialPdf(
                protocol: $locked,
                revision: $revision,
                chair: $chair,
                scope: DocumentScope::ClearanceCertificate,
                slotLabel: $reviewType->certificateTitle(),
                filenamePrefix: 'Clearance_Certificate_' . $reviewType->shortCode(),
                pdfBytes: $certBytes,
            );

            $officeLocation = '2nd Floor, Research Center Building (Campus A), WMSU, Normal Road, Baliwasan, Zamboanga City';
            $officeHours = 'Mon–Fri 8:00 AM–6:00 PM · Sat 10:00 AM–3:00 PM';

            $pickupLine = '';
            if (! empty($payload['pickup_date'])) {
                $pickupDate = Carbon::parse($payload['pickup_date'])->setTime(9, 0);
                Appointment::create([
                    'protocol_id' => $locked->id,
                    'user_id' => $locked->researcher->user_id,
                    'scheduled_by' => $chair->id,
                    'stage' => 'Certificate Pickup',
                    'appointment_date' => $pickupDate,
                    'status' => 'scheduled',
                    'notes' => 'Official signed Ethics Clearance Certificate & Cover Letter claiming at WMSU REO Office.',
                ]);
                $pickupLine = "\nScheduled Pickup Date: " . $pickupDate->format('F j, Y (g:i A)');
            }

            ProtocolAuditLog::create([
                'protocol_id' => $locked->id,
                'user_id' => $chair->id,
                'action' => 'Ethics Clearance Package Issued',
                'from_status' => $from->value,
                'to_status' => ProtocolStatus::Approved->value,
                'description' => "Issued {$reviewType->certificateTitle()} & Cover Letter ({$reocCode}). Valid {$approvedAt->format('Y-m-d')} to {$expiresAt->format('Y-m-d')}.",
                'metadata' => [
                    'reoc_code' => $reocCode,
                    'review_type' => $reviewType->value,
                    'cover_document_id' => $coverDoc->id,
                    'certificate_document_id' => $certDoc->id,
                ],
                'ip_address' => request()?->ip(),
            ]);

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Ethics Clearance Ready — Claim at REO Office',
                message: "Your official {$reviewType->certificateTitle()} and Cover Letter ({$reocCode}) for \"{$locked->study_title}\" are ready to be claimed in person at the WMSU Research Ethics Office.\n\nValidity Period: {$approvedAt->format('F j, Y')} – {$expiresAt->format('F j, Y')}{$pickupLine}\nOffice Location: {$officeLocation}\nOffice Hours: {$officeHours}\n\nPlease bring a valid institutional or government-issued ID when claiming your sealed copies.",
                type: 'success',
            );

            $this->notifications->notifyRole(
                role: UserRole::Admin,
                title: "Clearance Certificate Issued ({$reocCode})",
                message: "Committee Chair issued {$reviewType->certificateTitle()} for {$locked->display_code}.",
                type: 'success',
                protocol: $locked,
                actionUrl: "/secretariat/pipeline?protocol={$locked->id}",
                sendEmail: false,
            );

            return [
                'protocol' => $locked->fresh(),
                'cover_letter' => $coverDoc,
                'certificate' => $certDoc,
            ];
        });
    }

    /**
     * Export filtered protocols into official PhpWord .docx report using real meeting dates (ZERO dd()).
     * Returns absolute path to generated temp file.
     *
     * @param  iterable<int, Protocol>  $protocols
     */
    public function exportAnalyticsWord(iterable $protocols): string
    {
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);

        $templatePath = (string) config('reo.templates.analytics_report_docx');
        if (! is_file($templatePath)) {
            throw new RuntimeException("Word report template is missing at {$templatePath}.");
        }

        $records = collect($protocols)->values();
        $templateProcessor = new TemplateProcessor($templatePath);

        if ($records->isNotEmpty()) {
            try {
                $templateProcessor->cloneRow('code', $records->count());
            } catch (\Throwable $e) {
                throw new RuntimeException('Unable to populate Word report template rows: ' . $e->getMessage(), 0, $e);
            }

            foreach ($records as $index => $protocol) {
                $rowNum = $index + 1;

                $reviewCode = $protocol->review_type instanceof ReviewType
                    ? $protocol->review_type->shortCode()
                    : 'UN';

                $decisionCode = match ($protocol->chair_decision) {
                    'approved' => 'A',
                    'modifications_required' => 'MN',
                    'disapproved' => 'D',
                    default => 'Pending',
                };

                $statusCode = match ($protocol->status) {
                    ProtocolStatus::Approved => 'A',
                    ProtocolStatus::Disapproved => 'D',
                    ProtocolStatus::Withdrawn => 'W',
                    default => 'OR',
                };

                $researcherName = 'Unassigned';
                if ($protocol->researcher && $protocol->researcher->user) {
                    $researcherName = $protocol->researcher->user->full_name;
                    if ($protocol->researcher->resolved_college_name) {
                        $researcherName .= ' (' . $protocol->researcher->resolved_college_name . ')';
                    }
                }

                $primaryAssignment = $protocol->reviewerAssignments->sortBy('blind_slot_number')->first();
                $primaryReviewerName = $primaryAssignment?->reviewer?->full_name ?? 'Unassigned';

                // REAL meeting date from linked meeting_agenda_items -> meetings (never fabricated!)
                $realMeeting = $protocol->agendaItems
                    ->map(static fn ($item) => $item->meeting)
                    ->filter()
                    ->sortBy('meeting_date')
                    ->first();

                $meetingDateStr = $realMeeting?->meeting_date
                    ? $realMeeting->meeting_date->format('m-d-y')
                    : ($protocol->review_type === ReviewType::FullBoard ? 'Unscheduled' : 'N/A');

                $decisionDateStr = ($protocol->chair_decision !== null && $protocol->updated_at)
                    ? ($protocol->approved_at ?? $protocol->updated_at)->format('m-d-y')
                    : 'Pending';

                $safe = static fn (?string $val): string => htmlspecialchars((string) ($val ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8');

                $templateProcessor->setValue("code#{$rowNum}", $safe($protocol->display_code));
                $templateProcessor->setValue("title#{$rowNum}", $safe($protocol->study_title));
                $templateProcessor->setValue("researcher#{$rowNum}", $safe($researcherName));
                $templateProcessor->setValue("funding#{$rowNum}", $safe($protocol->project_type));
                $templateProcessor->setValue("research_type#{$rowNum}", $safe($protocol->category_name_snapshot ?: ($protocol->research_type ?: 'General')));
                $templateProcessor->setValue("date_received#{$rowNum}", $safe($protocol->created_at?->format('m-d-y') ?? 'N/A'));
                $templateProcessor->setValue("review_type#{$rowNum}", $safe($reviewCode));
                $templateProcessor->setValue("date_first_meeting#{$rowNum}", $safe($meetingDateStr));
                $templateProcessor->setValue("primary_reviewer#{$rowNum}", $safe($primaryReviewerName));
                $templateProcessor->setValue("decision#{$rowNum}", $safe($decisionCode));
                $templateProcessor->setValue("date_first_decision#{$rowNum}", $safe($decisionDateStr));
                $templateProcessor->setValue("status#{$rowNum}", $safe($statusCode));
            }
        } else {
            foreach ([
                'code', 'title', 'researcher', 'funding', 'research_type', 'date_received',
                'review_type', 'date_first_meeting', 'primary_reviewer', 'decision',
                'date_first_decision', 'status',
            ] as $placeholder) {
                $templateProcessor->setValue($placeholder, '');
            }
        }

        $tmpDir = storage_path('app/private/tmp');
        File::ensureDirectoryExists($tmpDir, 0755);
        $outputPath = $tmpDir . DIRECTORY_SEPARATOR . 'WMSU_REO_Analytics_' . now()->format('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.docx';

        $templateProcessor->saveAs($outputPath);

        return $outputPath;
    }

    /**
     * Render official WMSU REO Certificate directly on 2026-Certificate of Exemption template.pdf
     * using exact original AdminController coordinates, colors, and precompiled read-only fonts.
     * For Expedited / Full Board protocols, preserves the identical institutional canvas, seals,
     * and signature block while updating the title band and formal determination clause cleanly.
     */
    private function renderCertificateFromOfficialTemplate(
        Protocol $protocol,
        ReviewType $reviewType,
        array $data,
        string $templatePath,
    ): string {
        $pdf = new Fpdi();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCellPadding(0);
        $pdf->setSourceFile($templatePath);
        $tplIdx = $pdf->importPage(1);
        $size = $pdf->getTemplateSize($tplIdx);

        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $pdf->useTemplate($tplIdx, 0, 0, $size['width'], $size['height']);
        $pdf->SetAutoPageBreak(false);

        $w = $size['width'];
        $colette = $this->resolveAvailableFont('colette', 'helvetica');
        $montserrat = $this->resolveAvailableFont('montserrat', 'helvetica');
        $nautilus = $this->resolveAvailableFont('nautilus', '');

        // For Expedited & Full Board: seamlessly replace ONLY the printed "CERTIFICATE OF EXEMPTION"
        // band using the exact sampled warm ivory canvas (#FAF3EE) so the WMSU weaving corners,
        // gold ribbons, PHREB/WMSU/QS/WURI seals, and Director signature remain 100% authentic.
        if ($reviewType !== ReviewType::Exempt) {
            $pdf->SetFillColor(250, 243, 238); // Exact #FAF3EE template background
            $pdf->Rect(22, 59.0, $w - 44, 13.5, 'F');

            $pdf->SetTextColor(43, 21, 17); // #2b1511
            $pdf->SetFont($montserrat, 'B', 17.5);
            $pdf->setFontSpacing(0.45);
            $pdf->SetXY(20, 60.0);
            $pdf->Cell($w - 40, 7.5, 'CERTIFICATE OF ETHICAL CLEARANCE', 0, 1, 'C');
            $pdf->setFontSpacing(0);

            $pathwaySubheading = $reviewType === ReviewType::FullBoard
                ? 'FULL BOARD EN BANC REVIEW · SOP 06'
                : 'EXPEDITED ETHICS REVIEW · SOP 05';

            $pdf->SetTextColor(109, 65, 42); // #6d412a
            $pdf->SetFont($montserrat, '', 8.5);
            $pdf->SetXY(20, 68.4);
            $pdf->Cell($w - 40, 4.2, $pathwaySubheading, 0, 1, 'C');
        }

        // Researcher Name(s) — #6d412a, centered at Y=90 (Nautilus if precompiled, else Colette/Montserrat)
        $researchers = trim((string) ($data['researcher_names'] ?? $protocol->researcher?->user?->full_name ?? ''));
        $nameFont = $nautilus !== ''
            ? $nautilus
            : ($this->canUseColette($researchers) ? $colette : $montserrat);
        $nameSize = $nameFont === $montserrat ? 16.5 : 18;

        $pdf->SetTextColor(109, 65, 42); // #6d412a
        $pdf->SetFont($nameFont, '', $nameSize);
        $pdf->SetXY(30, 90);
        $pdf->MultiCell($w - 60, 7.0, $researchers, 0, 'C', false, 1, null, null, true, 0, false, true, 0, 'T', false);

        // Research Title — #2b1511, exact calibrated X=70, Y=157.5, W=115 right of "Research Title:"
        $title = trim((string) ($data['study_title'] ?? $protocol->study_title));
        $titleFont = $this->canUseColette($title) ? $colette : $montserrat;

        $pdf->SetTextColor(43, 21, 17); // #2b1511
        $pdf->SetFont($titleFont, '', 11);
        $pdf->SetXY(70, 157.5);
        $pdf->MultiCell(115, 5.5, $title, 0, 'L');

        // WMSU REO Code — #2b1511, calibrated cleanly right of "WMSU REO Code:" (which ends at X=75.25)
        $reocCode = trim((string) ($data['reoc_code'] ?? $protocol->reoc_code ?? $protocol->display_code));
        if ($reocCode !== '') {
            $codeFont = $this->canUseColette($reocCode) ? $colette : $montserrat;
            $pdf->SetTextColor(43, 21, 17); // #2b1511
            $pdf->SetFont($codeFont, '', 11);
            $pdf->SetXY(78, 176.2);
            $pdf->Cell(107, 6.0, $reocCode, 0, 0, 'L');
        }

        // Formal Scope / Determination Clause + Validity Period — Montserrat 10.5pt, justified, #2b1511
        $approvedFormatted = ! empty($data['approved_at']) ? Carbon::parse($data['approved_at'])->format('F j, Y') : now()->format('F j, Y');
        $expiryFormatted = ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->format('F j, Y') : now()->addYear()->format('F j, Y');

        $summary = trim((string) ($data['summary'] ?? ''));
        if ($summary === '') {
            $summary = match ($reviewType) {
                ReviewType::Exempt => "This study protocol has been determined to qualify for EXEMPTION FROM ETHICAL REVIEW under Western Mindanao State University Research Ethics Office (WMSU REO) SOP 04 and NEGRIHP 2022 guidelines. Valid from {$approvedFormatted} until {$expiryFormatted}.",
                ReviewType::FullBoard => "This study protocol has undergone Full Board En Banc ethical review by the Western Mindanao State University Research Ethics Office (WMSU REO) pursuant to SOP 06 and NEGRIHP 2022 guidelines and is hereby GRANTED ETHICAL CLEARANCE for implementation. Valid from {$approvedFormatted} until {$expiryFormatted}. Any substantive amendment, protocol deviation, or serious adverse event must be reported immediately to the REO.",
                default => "This study protocol has undergone Expedited Ethics Review by the Western Mindanao State University Research Ethics Office (WMSU REO) pursuant to SOP 05 and NEGRIHP 2022 guidelines and is hereby GRANTED ETHICAL CLEARANCE for implementation. Valid from {$approvedFormatted} until {$expiryFormatted}. Any substantive amendment, protocol deviation, or serious adverse event must be reported immediately to the REO.",
            };
        }

        $pdf->SetTextColor(43, 21, 17); // #2b1511
        $pdf->SetFont($montserrat, '', 10.5);
        $pdf->SetXY(30, 186);
        // Trailing newline keeps the final line cleanly left-aligned under TCPDF 'J' justification
        $pdf->MultiCell($w - 60, 5.2, $summary . "\n", 0, 'J', false, 1, null, null, true, 0, false, true, 0, 'T', false);

        $filename = $reviewType === ReviewType::Exempt
            ? 'Certificate_of_Exemption.pdf'
            : 'Certificate_of_Ethical_Clearance.pdf';

        return (string) $pdf->Output($filename, 'S');
    }

    /**
     * Generates institutional WMSU REO Ethical Clearance Certificates for Expedited (SOP 05) and Full Board (SOP 06).
     */
    private function renderEthicalClearanceCertificate(Protocol $protocol, ReviewType $reviewType, array $data): string
    {
        $pdf = new Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(22, 20, 22);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();

        $w = $pdf->getPageWidth();
        $h = $pdf->getPageHeight();

        // Outer WMSU Crimson & Gold Double Frame
        $pdf->SetDrawColor(139, 0, 0); // #8B0000 WMSU Crimson
        $pdf->SetLineWidth(1.4);
        $pdf->Rect(10, 10, $w - 20, $h - 20);

        $pdf->SetDrawColor(168, 132, 74); // Institutional Gold accent
        $pdf->SetLineWidth(0.45);
        $pdf->Rect(13.5, 13.5, $w - 27, $h - 27);

        // Institution Logo if available
        $logoPath = public_path('images/reoc-nobg.png');
        if (is_file($logoPath)) {
            $pdf->Image($logoPath, ($w / 2) - 14, 18, 28, 28, 'PNG');
        }

        $bodyFont = $this->resolveAvailableFont('montserrat', 'helvetica');
        $displayFont = $this->resolveAvailableFont('colette', 'helvetica');
        $scriptFont = $this->resolveAvailableFont('nautilus', 'helvetica');

        // Header block
        $pdf->SetTextColor(60, 50, 50);
        $pdf->SetFont($bodyFont, '', 9);
        $pdf->SetXY(20, 49);
        $pdf->Cell($w - 40, 5, 'REPUBLIC OF THE PHILIPPINES', 0, 1, 'C');

        $pdf->SetTextColor(139, 0, 0);
        $pdf->SetFont($displayFont, '', 13.5);
        $pdf->SetX(20);
        $pdf->Cell($w - 40, 6.5, strtoupper((string) config('reo.certificate.institution_name')), 0, 1, 'C');

        $pdf->SetTextColor(40, 35, 35);
        $pdf->SetFont($bodyFont, '', 10);
        $pdf->SetX(20);
        $pdf->Cell($w - 40, 5.5, (string) config('reo.certificate.committee_name'), 0, 1, 'C');
        $pdf->SetFont($bodyFont, '', 8);
        $pdf->SetTextColor(110, 100, 100);
        $pdf->SetX(20);
        $pdf->Cell($w - 40, 4.5, '2nd Floor, Research Center, Normal Road, Baliwasan, Zamboanga City 7000, Philippines', 0, 1, 'C');

        // Divider rule
        $pdf->SetDrawColor(139, 0, 0);
        $pdf->SetLineWidth(0.6);
        $pdf->Line(35, 74, $w - 35, 74);

        // Certificate Title & Pathway Badge
        $isFullBoard = $reviewType === ReviewType::FullBoard;
        $pathwayLabel = match ($reviewType) {
            ReviewType::FullBoard => 'FULL BOARD EN BANC REVIEW PATHWAY (SOP 06)',
            ReviewType::Expedited => 'EXPEDITED ETHICS REVIEW PATHWAY (SOP 05)',
            default => 'EXEMPT FROM ETHICAL REVIEW (SOP 04)',
        };

        $pdf->SetTextColor(139, 0, 0);
        $pdf->SetFont($displayFont, '', 20);
        $pdf->SetXY(20, 81);
        $pdf->Cell($w - 40, 10, 'CERTIFICATE OF ETHICAL CLEARANCE', 0, 1, 'C');

        // Pathway Pill Banner
        $pdf->SetFillColor($isFullBoard ? 139 : 45, $isFullBoard ? 0 : 75, $isFullBoard ? 0 : 58);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($bodyFont, '', 8.5);
        $badgeWidth = 112;
        $pdf->SetXY(($w - $badgeWidth) / 2, 93);
        $pdf->Cell($badgeWidth, 7, $pathwayLabel, 0, 1, 'C', true);

        // REO Clearance Code
        $reocCode = (string) ($data['reoc_code'] ?? $protocol->reoc_code ?? $protocol->display_code);
        $pdf->SetTextColor(40, 35, 35);
        $pdf->SetFont($bodyFont, '', 9.5);
        $pdf->SetXY(20, 105);
        $pdf->Cell($w - 40, 6, "CLEARANCE CODE: {$reocCode}", 0, 1, 'C');

        // Certification lead-in
        $pdf->SetTextColor(80, 75, 75);
        $pdf->SetFont($bodyFont, '', 10);
        $pdf->SetXY(24, 117);
        $pdf->Cell($w - 48, 6, 'This is to certify that the research protocol submitted by', 0, 1, 'C');

        // Researcher Name(s)
        $researchers = (string) ($data['researcher_names'] ?? $protocol->researcher?->user?->full_name ?? '');
        $pdf->SetTextColor(109, 65, 42);
        $pdf->SetFont($scriptFont, '', 20);
        $pdf->SetXY(24, 126);
        $pdf->MultiCell($w - 48, 8, $researchers, 0, 'C');

        $affiliation = (string) ($data['affiliation'] ?? $protocol->researcher?->resolved_college_name ?? '');
        if ($affiliation !== '') {
            $pdf->SetTextColor(95, 90, 90);
            $pdf->SetFont($bodyFont, '', 9.5);
            $pdf->SetX(24);
            $pdf->Cell($w - 48, 5.5, $affiliation, 0, 1, 'C');
        }

        // Study Title Box
        $title = (string) ($data['study_title'] ?? $protocol->study_title);
        $pdf->SetTextColor(80, 75, 75);
        $pdf->SetFont($bodyFont, '', 9.5);
        $pdf->SetXY(24, 148);
        $pdf->Cell($w - 48, 5.5, 'entitled:', 0, 1, 'C');

        $pdf->SetFillColor(250, 248, 248);
        $pdf->SetDrawColor(229, 224, 224);
        $pdf->SetLineWidth(0.3);
        $pdf->Rect(24, 156, $w - 48, 28, 'DF');

        $pdf->SetTextColor(28, 25, 23);
        $pdf->SetFont($displayFont, '', 11.5);
        $pdf->SetXY(28, 160);
        $pdf->MultiCell($w - 56, 5.8, "\"{$title}\"", 0, 'C');

        // Formal determination clause
        $approvedFormatted = ! empty($data['approved_at']) ? Carbon::parse($data['approved_at'])->format('F j, Y') : now()->format('F j, Y');
        $expiryFormatted = ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->format('F j, Y') : now()->addYear()->format('F j, Y');

        $clause = trim((string) ($data['summary'] ?? ''));
        if ($clause === '') {
            $reviewClause = $isFullBoard
                ? 'has undergone rigorous Full Board En Banc review by the Western Mindanao State University Research Ethics Office (WMSU REO) pursuant to SOP 06 and NEGRIHP 2022 and is hereby GRANTED ETHICAL CLEARANCE for implementation.'
                : 'has undergone Expedited Review by assigned primary reviewers of the Western Mindanao State University Research Ethics Office (WMSU REO) pursuant to SOP 05 and NEGRIHP 2022 and is hereby GRANTED ETHICAL CLEARANCE for implementation.';

            $clause = "The aforementioned protocol {$reviewClause} Any substantive amendment, protocol deviation, or serious adverse event must be reported immediately to the Research Ethics Office. Continuing review is required prior to expiration.";
        }

        $pdf->SetTextColor(45, 40, 40);
        $pdf->SetFont($bodyFont, '', 9.5);
        $pdf->SetXY(24, 191);
        $pdf->MultiCell($w - 48, 5.2, $clause, 0, 'J');

        // Validity Metadata Table
        $pdf->SetFillColor(250, 248, 248);
        $pdf->SetDrawColor(229, 224, 224);
        $pdf->Rect(24, 224, $w - 48, 18, 'DF');

        $colW = ($w - 48) / 3;
        $pdf->SetFont($bodyFont, '', 7.5);
        $pdf->SetTextColor(120, 113, 108);
        $pdf->SetXY(24, 226.5);
        $pdf->Cell($colW, 4, 'PROTOCOL CODE', 0, 0, 'C');
        $pdf->Cell($colW, 4, 'DATE OF APPROVAL', 0, 0, 'C');
        $pdf->Cell($colW, 4, 'VALID UNTIL', 0, 1, 'C');

        $pdf->SetFont($displayFont, '', 9.5);
        $pdf->SetTextColor(28, 25, 23);
        $pdf->SetXY(24, 232.5);
        $pdf->Cell($colW, 5, $protocol->protocol_code ?: $reocCode, 0, 0, 'C');
        $pdf->Cell($colW, 5, $approvedFormatted, 0, 0, 'C');
        $pdf->Cell($colW, 5, $expiryFormatted, 0, 1, 'C');

        // Signatory Block
        $signatoryName = strtoupper((string) ($data['signatory_name'] ?? 'COMMITTEE CHAIR'));
        $signatoryTitle = (string) ($data['signatory_title'] ?? config('reo.certificate.default_chair_title'));

        $pdf->SetDrawColor(60, 55, 55);
        $pdf->SetLineWidth(0.35);
        $pdf->Line(($w / 2) - 42, 263, ($w / 2) + 42, 263);

        $pdf->SetTextColor(28, 25, 23);
        $pdf->SetFont($displayFont, '', 11);
        $pdf->SetXY(24, 265);
        $pdf->Cell($w - 48, 5.5, $signatoryName, 0, 1, 'C');

        $pdf->SetTextColor(95, 90, 90);
        $pdf->SetFont($bodyFont, '', 8.5);
        $pdf->SetX(24);
        $pdf->Cell($w - 48, 4.5, $signatoryTitle, 0, 1, 'C');

        return (string) $pdf->Output('Ethics_Clearance_Certificate.pdf', 'S');
    }

    private function persistOfficialPdf(
        Protocol $protocol,
        ProtocolRevision $revision,
        User $chair,
        DocumentScope $scope,
        string $slotLabel,
        string $filenamePrefix,
        string $pdfBytes,
    ): ProtocolDocument {
        $prior = ProtocolDocument::where('protocol_id', $protocol->id)
            ->where('role_scope', $scope->value)
            ->where('is_current', true)
            ->latest('version')
            ->lockForUpdate()
            ->first();

        $version = 1;
        if ($prior) {
            $version = $prior->version + 1;
            $prior->forceFill(['is_current' => false])->save();
        }

        $stored = $this->storage->storeBinary($pdfBytes, $protocol->id, 'pdf', 'application/pdf');

        return ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => null,
            'slot_label_snapshot' => $slotLabel,
            'role_scope' => $scope,
            'version' => $version,
            'supersedes_document_id' => $prior?->id,
            'is_current' => true,
            'disk' => $stored['disk'],
            'storage_key' => $stored['storage_key'],
            'original_filename' => sprintf('%s_%s_v%d.pdf', $filenamePrefix, $protocol->display_code, $version),
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => $stored['size_bytes'],
            'sha256' => $stored['sha256'],
            'uploaded_by' => $chair->id,
            // Clearance Certificates & Cover Letters are strictly claimed in person at the REO office (hidden from researchers)
            'is_visible_to_researcher' => ! in_array($scope, [
                DocumentScope::ClearanceCertificate,
                DocumentScope::CoverLetter,
            ], true),
        ]);
    }

    private function generateUniqueReocCode(Protocol $protocol, ReviewType $reviewType): string
    {
        $prefix = (string) config('reo.certificate.code_prefix', 'REO');
        $year = now()->format('Y');
        $code = $reviewType->shortCode();

        $base = sprintf('%s-%s-%s-%04d', $prefix, $year, $code, $protocol->id);
        $candidate = $base;
        $suffix = 1;

        while (Protocol::where('reoc_code', $candidate)->where('id', '!=', $protocol->id)->exists()) {
            $suffix++;
            $candidate = "{$base}-{$suffix}";
        }

        return $candidate;
    }
}
