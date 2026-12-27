{{--
    WMSU Research Ethics Office (REO) Protocol Assessment Workflow
    Editorial Swiss / Academic Institutional Dual-Responsive Inline SVG
    Grounded in App\Enums\ProtocolStatus canonical transitions.
--}}
<div class="w-full min-w-0">
    {{-- Desktop Horizontal Flowchart (md and above) --}}
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 1200 616"
        role="img"
        aria-labelledby="reo-d-title reo-d-desc"
        class="hidden md:block w-full h-auto"
    >
        <title id="reo-d-title">WMSU Research Ethics Office Protocol Assessment Workflow</title>
        <desc id="reo-d-desc">
            Five-stage institutional ethics review flowchart: 1. Online Submission by Researcher; 2. Intake and Screening by Secretariat with Deficient Incomplete return loop and Hardcopy Receipt logging; 3. Review Classification by the REO Chair into Exempt (EX), Expedited (ER), or Full Board (FR) review tracks; 4. Chair Verdict resulting in 5. Ethics Clearance Issued (REO Code, 1-Year Validity), Disapproved, or Modifications Required routing through Recommendation Letter, Delta Revisions, and Secretariat Pre-Check back to Reviewers or Fast-Track to Chair.
        </desc>

        <defs>
            <marker id="reo-d-arrow-primary" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 1 1.75 L 8.75 5 L 1 8.25 z" fill="#8B0000" />
            </marker>
            <marker id="reo-d-arrow-slate" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 1 1.75 L 8.75 5 L 1 8.25 z" fill="#57534e" />
            </marker>
            <marker id="reo-d-arrow-loop" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 1 1.75 L 8.75 5 L 1 8.25 z" fill="#9c9590" />
            </marker>
        </defs>

        <!-- Warm Archival Paper Ground -->
        <rect x="0.5" y="0.5" width="1199" height="615" rx="6" fill="#faf8f7" stroke="#e4dfdb" stroke-width="1" />

        <!-- Top Stage Index Rail -->
        <g font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10.5" font-weight="600" letter-spacing="0.08em" fill="#78716c">
            <text x="112" y="31" text-anchor="middle">1. SUBMISSION</text>
            <text x="330" y="31" text-anchor="middle">2. INTAKE</text>
            <text x="576" y="31" text-anchor="middle">3. REVIEW TRACKS</text>
            <text x="826" y="31" text-anchor="middle">4. VERDICT</text>
            <text x="1080" y="31" text-anchor="middle" fill="#8B0000">5. CLEARANCE</text>
        </g>
        <line x1="24" y1="45" x2="1176" y2="45" stroke="#e4dfdb" stroke-width="1" />

        <!-- Stage 3 Subtle Architectural Grouping Frame -->
        <rect x="464" y="148" width="224" height="258" rx="5" fill="#f4f1ef" stroke="#e4dfdb" stroke-width="1" />

        <!-- ==================== CONNECTORS ==================== -->

        <!-- Primary Progression: 1 -> 2 -->
        <path d="M 200 248 L 233 248" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />

        <!-- Return Loop: 2 Intake -> Incomplete (UP) & Resubmit (DOWN) -->
        <path d="M 284 196 L 284 135" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />
        <text x="276" y="168" text-anchor="end" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="600" fill="#57534e">Deficient</text>

        <path d="M 376 132 L 376 193" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />
        <text x="384" y="168" text-anchor="start" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="600" fill="#57534e">Resubmit</text>

        <!-- Primary Progression: 2 Intake -> Hardcopy Receipt -->
        <path d="M 330 300 L 330 343" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />
        <text x="340" y="325" text-anchor="start" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="600" fill="#57534e">Complete</text>

        <!-- Primary Progression: Hardcopy Receipt -> 3 Classification -->
        <path d="M 424 380 L 440 380 Q 446 380 446 374 L 446 104 Q 446 98 452 98 L 461 98" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />

        <!-- Primary Progression: 3 Classification tree spine -> EX, ER, FR -->
        <path d="M 478 132 L 478 190 L 489 190" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />
        <path d="M 478 190 L 478 274 L 489 274" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />
        <path d="M 478 274 L 478 358 L 489 358" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />

        <!-- Primary Progression: EX, ER, FR -> 4 Chair Verdict -->
        <path d="M 688 190 L 712 190 L 712 214 L 733 214" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />
        <text x="712" y="182" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10" font-weight="600" fill="#57534e">Direct</text>

        <path d="M 688 274 L 712 274 L 712 248 L 733 248" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />
        <path d="M 688 358 L 720 358 L 720 282 L 733 282" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />

        <!-- Primary Progression: 4 Chair Verdict -> 5 Ethics Clearance Issued -->
        <path d="M 916 220 L 981 220" fill="none" stroke="#8B0000" stroke-width="1.75" marker-end="url(#reo-d-arrow-primary)" />
        <text x="949" y="211" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="700" fill="#8B0000">Approved</text>

        <!-- Secondary Terminal Outcome: 4 Chair Verdict -> Disapproved -->
        <path d="M 916 286 L 944 286 Q 950 286 950 292 L 950 361 Q 950 367 956 367 L 981 367" fill="none" stroke="#57534e" stroke-width="1.25" marker-end="url(#reo-d-arrow-slate)" />
        <rect x="920" y="317" width="60" height="16" fill="#faf8f7" />
        <text x="950" y="329" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10" font-weight="600" fill="#57534e">Denied</text>

        <!-- Revision Loop: 4 Chair Verdict -> Recommendation Letter (Modifications Required) -->
        <path d="M 862 314 L 862 493" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />
        <rect x="794" y="424" width="136" height="18" fill="#faf8f7" />
        <text x="862" y="437" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="600" fill="#57534e">Modifications Required</text>

        <!-- Revision Loop Horizontal: Recommendation Letter -> Delta Revisions -> Secretariat Pre-Check -->
        <path d="M 736 530 L 691 530" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />
        <path d="M 484 530 L 435 530" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />

        <!-- Revision Return A: Secretariat Pre-Check -> Back to Reviewers -->
        <path d="M 350 496 L 350 438 Q 350 432 356 432 L 584 432 Q 590 432 590 426 L 590 395" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />
        <rect x="408" y="423" width="124" height="18" fill="#faf8f7" />
        <text x="470" y="436" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="600" fill="#57534e">Dispatch to Reviewers</text>

        <!-- Revision Return B: Secretariat Pre-Check -> Fast-Track to Chair -->
        <path d="M 404 496 L 404 470 Q 404 464 410 464 L 780 464 Q 786 464 786 458 L 786 317" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />
        <rect x="556" y="455" width="116" height="18" fill="#faf8f7" />
        <text x="614" y="468" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="600" fill="#57534e">Fast-Track to Chair</text>

        <!-- ==================== NODES ==================== -->

        <!-- 1. Online Submission -->
        <g>
            <rect x="24" y="196" width="176" height="104" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="38" y="218" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">1.  RESEARCHER</text>
            <text x="38" y="246" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14" font-weight="700" fill="#1c1917">Online Submission</text>
            <text x="38" y="267" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Protocol dossier &amp; forms</text>
            <text x="38" y="284" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">via REO Portal</text>
        </g>

        <!-- Incomplete Return Node -->
        <g>
            <rect x="236" y="64" width="188" height="68" rx="5" fill="#f4f1ef" stroke="#ccc5bf" stroke-width="1" />
            <text x="250" y="85" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.06em" fill="#78716c">RESEARCHER</text>
            <text x="250" y="104" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Incomplete</text>
            <text x="250" y="120" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Update &amp; resubmit files</text>
        </g>

        <!-- 2. Intake & Screening -->
        <g>
            <rect x="236" y="196" width="188" height="104" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="250" y="218" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">2.  SECRETARIAT</text>
            <text x="250" y="246" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14" font-weight="700" fill="#1c1917">Intake &amp; Screening</text>
            <text x="250" y="267" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Completeness, OR &amp; CV</text>
            <text x="250" y="284" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">verification</text>
        </g>

        <!-- Hardcopy Receipt -->
        <g>
            <rect x="236" y="346" width="188" height="68" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="250" y="367" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.06em" fill="#78716c">SECRETARIAT</text>
            <text x="250" y="386" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Hardcopy Receipt</text>
            <text x="250" y="402" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Log signed hardcopy</text>
        </g>

        <!-- 3. Review Classification -->
        <g>
            <rect x="464" y="64" width="224" height="68" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="478" y="85" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">3.  REO CHAIR</text>
            <text x="478" y="104" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13.5" font-weight="700" fill="#1c1917">Review Classification</text>
            <text x="478" y="120" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Assign 1 of 3 tracks</text>
        </g>

        <!-- Track EX: Exempt Review -->
        <g>
            <rect x="492" y="156" width="196" height="68" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="506" y="177" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.05em" fill="#78716c">EX &#183; FAST-TRACK</text>
            <text x="506" y="196" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Exempt Review</text>
            <text x="506" y="212" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Direct Chair clearance</text>
        </g>

        <!-- Track ER: Expedited Review -->
        <g>
            <rect x="492" y="240" width="196" height="68" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="506" y="261" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.05em" fill="#78716c">ER &#183; REVIEWERS</text>
            <text x="506" y="280" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Expedited Review</text>
            <text x="506" y="296" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">SOP 4.3 blind review</text>
        </g>

        <!-- Track FR: Full Board Review -->
        <g>
            <rect x="492" y="324" width="196" height="68" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="506" y="345" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.05em" fill="#78716c">FR &#183; BOARD REVIEW</text>
            <text x="506" y="364" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Full Board Review</text>
            <text x="506" y="380" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Reviewers &amp; board</text>
        </g>

        <!-- 4. Chair Verdict -->
        <g>
            <rect x="736" y="182" width="180" height="132" rx="5" fill="#ffffff" stroke="#1c1917" stroke-width="1.25" />
            <text x="750" y="206" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">4.  REO CHAIR</text>
            <text x="750" y="236" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14.5" font-weight="700" fill="#1c1917">Chair Verdict</text>
            <text x="750" y="260" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Synthesizes evaluations</text>
            <text x="750" y="277" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">into 1 of 3 formal</text>
            <text x="750" y="294" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">ethical outcomes</text>
        </g>

        <!-- 5. Ethics Clearance Issued (Sole WMSU Crimson Focal Outcome) -->
        <g>
            <rect x="984" y="154" width="192" height="132" rx="5" fill="#8B0000" stroke="#6e0000" stroke-width="1" />
            <text x="1000" y="178" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.08em" fill="#f0dada">5.  CLEARED</text>
            <text x="1000" y="206" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14" font-weight="700" fill="#ffffff">Ethics Clearance Issued</text>
            <line x1="1000" y1="220" x2="1160" y2="220" stroke="#a63636" stroke-width="1" />
            <text x="1000" y="241" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10.5" font-weight="600" fill="#f8e5e5">REO CODE &#183; 1-YR VALID</text>
            <text x="1000" y="263" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#f0dada">Certificate &amp; Cover Letter</text>
        </g>

        <!-- Disapproved Terminal Outcome -->
        <g>
            <rect x="984" y="330" width="192" height="74" rx="5" fill="#f4f1ef" stroke="#b8b0aa" stroke-width="1" />
            <text x="1000" y="351" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.06em" fill="#78716c">FINAL OUTCOME</text>
            <text x="1000" y="371" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13.5" font-weight="700" fill="#1c1917">Disapproved</text>
            <text x="1000" y="389" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Formal feedback recorded</text>
        </g>

        <!-- Revision Row: Recommendation Letter -->
        <g>
            <rect x="736" y="496" width="184" height="68" rx="5" fill="#f4f1ef" stroke="#ccc5bf" stroke-width="1" />
            <text x="750" y="517" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.06em" fill="#78716c">REO CHAIR / SECRETARIAT</text>
            <text x="750" y="536" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Recommendation Letter</text>
            <text x="750" y="552" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Official revision notice</text>
        </g>

        <!-- Revision Row: Delta Revisions -->
        <g>
            <rect x="484" y="496" width="204" height="68" rx="5" fill="#f4f1ef" stroke="#ccc5bf" stroke-width="1" />
            <text x="498" y="517" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.06em" fill="#78716c">RESEARCHER</text>
            <text x="498" y="536" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Delta Revisions</text>
            <text x="498" y="552" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Revised files &amp; response</text>
        </g>

        <!-- Revision Row: Secretariat Pre-Check -->
        <g>
            <rect x="236" y="496" width="196" height="68" rx="5" fill="#f4f1ef" stroke="#ccc5bf" stroke-width="1" />
            <text x="250" y="517" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.06em" fill="#78716c">SECRETARIAT</text>
            <text x="250" y="536" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Secretariat Pre-Check</text>
            <text x="250" y="552" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Verify &amp; route package</text>
        </g>

        <!-- Single-Line Architectural Legend -->
        <line x1="24" y1="580" x2="1176" y2="580" stroke="#e4dfdb" stroke-width="1" />
        <g font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">
            <line x1="24" y1="598" x2="54" y2="598" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-d-arrow-primary)" />
            <text x="64" y="602">Solid line: standard progression</text>

            <text x="268" y="602" fill="#b8b0aa">|</text>

            <line x1="290" y1="598" x2="320" y2="598" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-d-arrow-loop)" />
            <text x="330" y="602">Dashed line: return or revision loop</text>

            <text x="1176" y="602" text-anchor="end" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" fill="#78716c">WMSU REO &#183; PROTOCOL LIFECYCLE</text>
        </g>
    </svg>

    {{-- Mobile Vertical Flowchart (below md) --}}
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 380 1220"
        role="img"
        aria-labelledby="reo-m-title reo-m-desc"
        class="block md:hidden w-full h-auto"
    >
        <title id="reo-m-title">WMSU Research Ethics Office Protocol Assessment Workflow (Mobile View)</title>
        <desc id="reo-m-desc">
            Vertical five-stage mobile flowchart: 1. Online Submission, 2. Intake and Screening with Incomplete resubmit loop and Hardcopy Receipt, 3. Review Classification into Exempt (EX), Expedited (ER), and Full Board (FR) tracks, 4. Chair Verdict with Modifications Required revision loop and Disapproved outcome, and 5. Ethics Clearance Issued with REO Code and 1-year validity.
        </desc>

        <defs>
            <marker id="reo-m-arrow-primary" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 1 1.75 L 8.75 5 L 1 8.25 z" fill="#8B0000" />
            </marker>
            <marker id="reo-m-arrow-slate" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 1 1.75 L 8.75 5 L 1 8.25 z" fill="#57534e" />
            </marker>
            <marker id="reo-m-arrow-loop" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 1 1.75 L 8.75 5 L 1 8.25 z" fill="#9c9590" />
            </marker>
        </defs>

        <!-- Warm Archival Paper Ground -->
        <rect x="0.5" y="0.5" width="379" height="1219" rx="6" fill="#faf8f7" stroke="#e4dfdb" stroke-width="1" />

        <!-- Stage 3 Subtle Architectural Grouping Frame -->
        <rect x="28" y="354" width="328" height="270" rx="5" fill="#f4f1ef" stroke="#e4dfdb" stroke-width="1" />

        <!-- ==================== MOBILE CONNECTORS ==================== -->

        <!-- 1 -> 2 -->
        <path d="M 192 94 L 192 118" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />

        <!-- 2 -> Incomplete (Deficient) & Resubmit -->
        <path d="M 146 195 L 146 235" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-m-arrow-loop)" />
        <rect x="120" y="207" width="52" height="16" fill="#faf8f7" />
        <text x="146" y="219" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10" font-weight="600" fill="#57534e">Deficient</text>

        <path d="M 66 238 L 66 198" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-m-arrow-loop)" />
        <rect x="40" y="207" width="52" height="16" fill="#faf8f7" />
        <text x="66" y="219" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10" font-weight="600" fill="#57534e">Resubmit</text>

        <!-- 2 -> Hardcopy Receipt (Complete) -->
        <path d="M 277 195 L 277 235" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />
        <rect x="250" y="207" width="54" height="16" fill="#faf8f7" />
        <text x="277" y="219" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10" font-weight="600" fill="#8B0000">Complete</text>

        <!-- Hardcopy Receipt -> 3 Classification -->
        <path d="M 277 316 L 277 332 Q 277 336 273 336 L 196 336 Q 192 336 192 340 L 192 351" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />

        <!-- 3 Classification internal tree spine -->
        <path d="M 50 426 L 50 467 L 61 467" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />
        <path d="M 50 467 L 50 529 L 61 529" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />
        <path d="M 50 529 L 50 590 L 61 590" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />

        <!-- 3 -> 4 Chair Verdict -->
        <path d="M 192 624 L 192 651" fill="none" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />

        <!-- 4 -> Modifications Required Loop -->
        <path d="M 140 730 L 140 767" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-m-arrow-loop)" />
        <rect x="74" y="740" width="132" height="16" fill="#faf8f7" />
        <text x="140" y="752" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10" font-weight="600" fill="#57534e">Modifications Required</text>

        <!-- Revision Loop Left Return Rail -> Chair Verdict & Reviewers -->
        <path d="M 28 924 L 18 924 Q 14 924 14 920 L 14 696 Q 14 692 18 692 L 25 692" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-m-arrow-loop)" />
        <path d="M 14 696 L 14 533 Q 14 529 18 529 L 25 529" fill="none" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-m-arrow-loop)" />

        <!-- 4 -> Disapproved -->
        <path d="M 330 730 L 330 999 Q 330 1003 326 1003 L 315 1003" fill="none" stroke="#57534e" stroke-width="1.25" marker-end="url(#reo-m-arrow-slate)" />

        <!-- 4 -> 5 Ethics Clearance Issued -->
        <path d="M 348 730 L 348 1046 Q 348 1050 344 1050 L 196 1050 Q 192 1050 192 1054 L 192 1067" fill="none" stroke="#8B0000" stroke-width="1.75" marker-end="url(#reo-m-arrow-primary)" />
        <rect x="242" y="1042" width="60" height="16" fill="#faf8f7" />
        <text x="272" y="1054" text-anchor="middle" font-family="'DM Sans', system-ui, sans-serif" font-size="10.5" font-weight="700" fill="#8B0000">Approved</text>

        <!-- ==================== MOBILE NODES ==================== -->

        <!-- 1. Online Submission -->
        <g>
            <rect x="28" y="20" width="328" height="74" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="42" y="40" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">1.  RESEARCHER</text>
            <text x="42" y="61" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14" font-weight="700" fill="#1c1917">Online Submission</text>
            <text x="42" y="80" font-family="'DM Sans', system-ui, sans-serif" font-size="12" fill="#57534e">Submit protocol dossier &amp; forms via portal</text>
        </g>

        <!-- 2. Intake & Screening -->
        <g>
            <rect x="28" y="121" width="328" height="74" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="42" y="141" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">2.  SECRETARIAT</text>
            <text x="42" y="162" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14" font-weight="700" fill="#1c1917">Intake &amp; Screening</text>
            <text x="42" y="181" font-family="'DM Sans', system-ui, sans-serif" font-size="12" fill="#57534e">Completeness check, OR &amp; CV verification</text>
        </g>

        <!-- 2A. Incomplete -->
        <g>
            <rect x="28" y="238" width="158" height="78" rx="5" fill="#f4f1ef" stroke="#ccc5bf" stroke-width="1" />
            <text x="40" y="258" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.05em" fill="#78716c">RESEARCHER</text>
            <text x="40" y="279" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Incomplete</text>
            <text x="40" y="298" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Update &amp; resubmit</text>
        </g>

        <!-- 2B. Hardcopy Receipt -->
        <g>
            <rect x="198" y="238" width="158" height="78" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="210" y="258" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.05em" fill="#78716c">SECRETARIAT</text>
            <text x="210" y="279" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Hardcopy Receipt</text>
            <text x="210" y="298" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Log signed copies</text>
        </g>

        <!-- 3. Review Classification -->
        <g>
            <rect x="38" y="364" width="308" height="62" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="50" y="383" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">3.  REO CHAIR</text>
            <text x="50" y="403" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13.5" font-weight="700" fill="#1c1917">Review Classification</text>
            <text x="50" y="418" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Assign 1 of 3 ethical review tracks</text>
        </g>

        <!-- Track EX -->
        <g>
            <rect x="64" y="440" width="282" height="54" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="76" y="461" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Exempt Review</text>
            <text x="334" y="460" text-anchor="end" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" fill="#78716c">EX &#183; DIRECT</text>
            <text x="76" y="481" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Direct to Chair clearance</text>
        </g>

        <!-- Track ER -->
        <g>
            <rect x="64" y="502" width="282" height="54" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="76" y="523" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Expedited Review</text>
            <text x="334" y="522" text-anchor="end" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" fill="#78716c">ER &#183; REVIEWERS</text>
            <text x="76" y="543" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">SOP 4.3 blind peer evaluation</text>
        </g>

        <!-- Track FR -->
        <g>
            <rect x="64" y="564" width="282" height="52" rx="5" fill="#ffffff" stroke="#d6d0cc" stroke-width="1" />
            <text x="76" y="584" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Full Board Review</text>
            <text x="334" y="583" text-anchor="end" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" fill="#78716c">FR &#183; BOARD</text>
            <text x="76" y="604" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Reviewers &amp; board deliberation</text>
        </g>

        <!-- 4. Chair Verdict -->
        <g>
            <rect x="28" y="654" width="328" height="76" rx="5" fill="#ffffff" stroke="#1c1917" stroke-width="1.25" />
            <text x="42" y="675" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.06em" fill="#78716c">4.  REO CHAIR</text>
            <text x="42" y="697" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14" font-weight="700" fill="#1c1917">Chair Verdict</text>
            <text x="42" y="716" font-family="'DM Sans', system-ui, sans-serif" font-size="12" fill="#57534e">Synthesizes evaluations into 1 of 3 outcomes</text>
        </g>

        <!-- Modifications Required Revision Loop -->
        <g>
            <rect x="28" y="770" width="284" height="186" rx="5" fill="#f4f1ef" stroke="#ccc5bf" stroke-width="1" />

            <text x="42" y="793" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="12.5" font-weight="700" fill="#1c1917">1. Recommendation Letter</text>
            <text x="42" y="810" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Official revision directives issued</text>
            <line x1="42" y1="823" x2="298" y2="823" stroke="#e4dfdb" stroke-width="1" />

            <text x="42" y="845" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="12.5" font-weight="700" fill="#1c1917">2. Delta Revisions</text>
            <text x="42" y="862" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Upload revised files &amp; response</text>
            <line x1="42" y1="875" x2="298" y2="875" stroke="#e4dfdb" stroke-width="1" />

            <text x="42" y="897" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="12.5" font-weight="700" fill="#1c1917">3. Secretariat Pre-Check</text>
            <text x="42" y="914" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Verify package, then return up:</text>
            <text x="42" y="938" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" fill="#57534e">DISPATCH TO REVIEWERS  |  FAST-TRACK TO CHAIR</text>
        </g>

        <!-- Disapproved -->
        <g>
            <rect x="28" y="974" width="284" height="58" rx="5" fill="#f4f1ef" stroke="#b8b0aa" stroke-width="1" />
            <text x="42" y="993" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="9.5" font-weight="600" letter-spacing="0.06em" fill="#78716c">FINAL OUTCOME</text>
            <text x="42" y="1011" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="13" font-weight="700" fill="#1c1917">Disapproved</text>
            <text x="148" y="1011" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#57534e">Formal feedback recorded</text>
        </g>

        <!-- 5. Ethics Clearance Issued (Sole WMSU Crimson Focal Outcome) -->
        <g>
            <rect x="28" y="1070" width="328" height="94" rx="5" fill="#8B0000" stroke="#6e0000" stroke-width="1" />
            <text x="44" y="1091" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10" font-weight="600" letter-spacing="0.08em" fill="#f0dada">5.  CLEARED</text>
            <text x="44" y="1115" font-family="'Plus Jakarta Sans', 'DM Sans', system-ui, sans-serif" font-size="14.5" font-weight="700" fill="#ffffff">Ethics Clearance Issued</text>
            <text x="44" y="1136" font-family="'JetBrains Mono', ui-monospace, monospace" font-size="10.5" font-weight="600" fill="#f8e5e5">REO CODE &#183; 1-YEAR VALIDITY</text>
            <text x="44" y="1154" font-family="'DM Sans', system-ui, sans-serif" font-size="11.5" fill="#f0dada">Certificate &amp; Cover Letter</text>
        </g>

        <!-- Single-Line Architectural Legend -->
        <line x1="28" y1="1182" x2="356" y2="1182" stroke="#e4dfdb" stroke-width="1" />
        <g font-family="'DM Sans', system-ui, sans-serif" font-size="10" fill="#57534e">
            <line x1="28" y1="1201" x2="48" y2="1201" stroke="#8B0000" stroke-width="1.5" marker-end="url(#reo-m-arrow-primary)" />
            <text x="54" y="1204">Solid: standard</text>

            <text x="142" y="1204" fill="#b8b0aa">|</text>

            <line x1="154" y1="1201" x2="174" y2="1201" stroke="#9c9590" stroke-width="1.25" stroke-dasharray="4 3" marker-end="url(#reo-m-arrow-loop)" />
            <text x="180" y="1204">Dashed: return or revision loop</text>
        </g>
    </svg>
</div>
