<?php

namespace Database\Seeders;

use App\Models\CmsContent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class CmsContentSeeder extends Seeder
{
    public function run(): void
    {
        $termsHtml = <<<'HTML'
<p>These Terms of Service govern access to and use of the Western Mindanao State University Research Ethics Office (WMSU REO) Portal. By registering an account, submitting a research protocol, or participating in ethical evaluation through this platform, you agree to abide by these institutional terms and applicable university directives.</p>

<h2>1. Institutional Scope and Governance</h2>
<p>The WMSU REO Portal administers digital protocol intake, administrative completeness screening, double-blind peer evaluation, committee deliberation, and Ethics Clearance issuance for research involving human participants and animal subjects. Operations adhere to the National Ethical Guidelines for Research Involving Human Participants (NEGRIHP 2022), Philippine Health Research Ethics Board (PHREB) standards, and ISO 9001:2015 Quality Management procedures.</p>

<h2>2. Account Eligibility and Security</h2>
<p>Portal accounts are granted to WMSU faculty members, undergraduate and graduate students, university personnel, and authorized external researchers conducting studies within or in collaboration with Western Mindanao State University.</p>
<ul>
    <li><strong>Accurate Registration:</strong> Investigators must provide truthful institutional affiliation, academic program, contact details, and valid email credentials.</li>
    <li><strong>Credential Protection:</strong> Account holders are responsible for safeguarding passwords and one-time verification codes (OTP) and for all actions executed under their authenticated session.</li>
    <li><strong>Account Suspension:</strong> WMSU REO reserves the right to deactivate accounts involved in unauthorized access, impersonation, or repeated submission of falsified records.</li>
</ul>

<h2>3. Protocol Submission and Documentary Integrity</h2>
<p>Principal investigators affirm that all submitted manuscripts, informed consent forms, research instruments, Curriculum Vitae records, and WMSU Cashier Official Receipts (OR) are authentic, unaltered, and complete.</p>
<ul>
    <li><strong>No Fraudulent Records:</strong> Submitting fabricated Official Receipts, forged signatures, plagiarized proposals, or malicious file payloads is strictly prohibited and subject to university disciplinary action.</li>
    <li><strong>Dual Digital and Hardcopy Compliance:</strong> Where required by intake screening, investigators must submit matching signed hardcopy dossiers on their scheduled appointment date before review classification proceeds.</li>
    <li><strong>Revision Responsibility:</strong> When a protocol receives a Modifications Required determination, researchers must submit updated documents addressing every item stated in the Official Recommendation Letter.</li>
</ul>

<h2>4. Intellectual Property and Confidentiality</h2>
<p>Principal investigators and co-researchers retain full intellectual property rights over their research proposals, datasets, and instruments. Submitting a protocol authorizes the WMSU REO Secretariat, Committee Chair, and assigned ethics reviewers to examine, annotate, and archive submitted dossiers strictly for ethical review and statutory audit compliance.</p>
<p>Under WMSU REO SOP 4.3, assigned reviewers and committee officers are bound to strict confidentiality and must maintain double-blind evaluation integrity throughout the review cycle.</p>

<h2>5. Ethics Clearance Issuance and Office Claiming</h2>
<p>Data collection involving human participants or animal subjects may commence only after formal approval and issuance of an official WMSU REO Ethics Clearance Certificate or Certificate of Exemption. Approved certificates and cover letters are released in person at the Research Ethics Office upon presentation of valid identification and remain valid solely for the period stated on the certificate.</p>

<h2>6. Amendments, Adverse Events, and Compliance</h2>
<p>Any substantive change to approved study procedures, consent documents, recruitment methods, or research sites must be reported to WMSU REO for amendment review prior to implementation. Unexpected adverse events or ethical breaches affecting participant welfare must be disclosed to the office immediately.</p>

<h2>7. Portal Availability and Contact</h2>
<p>While the university maintains continuous digital portal access and offline draft recovery, temporary maintenance windows may occur. For official inquiries regarding these Terms of Service, contact the WMSU Research Ethics Office at <a href="mailto:reo@wmsu.edu.ph">reo@wmsu.edu.ph</a>.</p>
HTML;

        $privacyHtml = <<<'HTML'
<p>The Western Mindanao State University Research Ethics Office (WMSU REO) respects your privacy and processes personal and research records strictly in compliance with the <strong>Data Privacy Act of 2012 (Republic Act No. 10173)</strong>, its Implementing Rules and Regulations, and university data governance policies.</p>

<h2>1. Information We Collect</h2>
<p>To administer research ethics applications, reviews, and institutional certifications, the WMSU REO Portal collects only data directly required for ethical oversight:</p>
<ul>
    <li><strong>Account and Identity Records:</strong> Full name, institutional or external email address, contact number, affiliation type, and WMSU college, department, or program details.</li>
    <li><strong>Protocol Dossiers:</strong> Research proposals, study instruments, informed consent forms, Curriculum Vitae files, Official Receipt (OR) numbers and attachments, and revision response matrices.</li>
    <li><strong>Review and Audit Records:</strong> Reviewer evaluation sheets, annotated documents, committee verdicts, appointment schedules, and immutable audit logs recording workflow actions and timestamps.</li>
</ul>

<h2>2. Purpose of Processing and Role-Based Access Control</h2>
<p>Collected data is used exclusively to conduct intake screening, coordinate hardcopy receipt appointments, perform double-blind ethical evaluations, generate official recommendation letters and ethics clearance certificates, and fulfill PHREB accreditation and institutional reporting obligations.</p>
<ul>
    <li><strong>Private Document Storage:</strong> Protocol files, receipts, and review documents are stored outside public webroots and served solely through authenticated, policy-verified endpoints.</li>
    <li><strong>SOP 4.3 Double-Blind Anonymization:</strong> Reviewer identities are masked from researchers (displayed as Reviewer 1, Reviewer 2), and investigator identifiers are restricted during blind peer review.</li>
    <li><strong>Zero Commercial Disclosure:</strong> WMSU REO never sells, rents, or shares personal or protocol records with unauthorized third parties.</li>
</ul>

<h2>3. Local Offline Draft Storage</h2>
<p>While drafting a protocol submission or revision package, your web browser stores unfinished form entries and queued file attachments locally in browser IndexedDB so network interruptions do not erase your work. Local drafts are isolated per user account and are cleared automatically upon successful submission or when you select Clear Draft.</p>

<h2>4. Security Safeguards</h2>
<p>The portal enforces role-based access control across Researcher, Secretariat, Reviewer, Chair, and Super Admin roles, hashed credentials, one-time email verification, server-side binary file signature validation, CSRF protection, and transport security headers.</p>

<h2>5. Retention and Archival</h2>
<p>Protocol dossiers, review correspondence, audit trails, and issued ethics clearance records are retained in accordance with PHREB accreditation retention periods and Western Mindanao State University archival rules. Upon expiration of statutory retention schedules, records are disposed of securely.</p>

<h2>6. Your Rights as a Data Subject</h2>
<p>Under Republic Act No. 10173, you hold the right to be informed, access your personal records, request correction of inaccurate account information, and raise privacy concerns regarding how your information is handled within the portal.</p>

<h2>7. Privacy Inquiries</h2>
<p>For questions, correction requests, or data privacy concerns, contact the WMSU Research Ethics Office Secretariat at <a href="mailto:reo@wmsu.edu.ph">reo@wmsu.edu.ph</a> or visit the 2nd Floor, Research Center Building (Campus A), Western Mindanao State University, Normal Road, Baliwasan, Zamboanga City.</p>
HTML;

        $entries = [
            // Branding
            ['section' => 'branding', 'key' => 'website_logo', 'value' => 'images/reoc-nobg.png', 'type' => 'image'],
            ['section' => 'branding', 'key' => 'office_acronym', 'value' => 'WMSU REO', 'type' => 'text'],
            ['section' => 'branding', 'key' => 'office_name', 'value' => 'Research Ethics Office', 'type' => 'text'],
            ['section' => 'branding', 'key' => 'university_name', 'value' => 'Western Mindanao State University', 'type' => 'text'],

            // Homepage: Hero
            ['section' => 'homepage', 'key' => 'hero_eyebrow', 'value' => 'PHREB-Accredited Ethics Board / ISO 9001:2015 QMS / Office of RESEL', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'hero_title', 'value' => 'Western Mindanao State University Research Ethics Office', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'hero_subtitle', 'value' => 'Safeguarding the dignity, rights, and welfare of human participants and animal subjects through PHREB-accredited ethical review.', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'hero_image', 'value' => 'images/wmsu1.jpg', 'type' => 'image'],

            // Homepage: About & Mandate
            ['section' => 'homepage', 'key' => 'about_title', 'value' => 'Upholding Ethical Standards', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'about_description', 'value' => 'Operating under the Office of Research Extension Services and External Linkages (RESEL), the WMSU Research Ethics Office provides independent, PHREB-aligned ethical oversight for academic and institutional studies involving human participants and animal subjects, guided by NEGRIHP 2022 and ISO 9001:2015 QMS standards.', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'core_value_text', 'value' => 'Safeguarding the welfare of participants.', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'mission_text', 'value' => 'WMSU-REO safeguards the general welfare of human participants and animal subjects in the conduct of research.', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'vision_text', 'value' => 'To be an accredited board instituted to conduct ethics review in various fields of research involving human and animal subjects.', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'goals_text', 'value' => 'Conduct a quality and standard ethical review process for all research involving human participants and animal subjects across WMSU and partner institutions.', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'purpose_image', 'value' => 'images/purpose_img_1.png', 'type' => 'image'],

            // Homepage: Reviews & Office
            ['section' => 'homepage', 'key' => 'reviews_heading', 'value' => 'What REO Reviews', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'reviews_lead', 'value' => 'Protocols involving human participants or animal subjects are classified by the REO Chair into 3 review pathways based on risk profile and participant vulnerability.', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'office_image', 'value' => 'images/wmsu3.jpg', 'type' => 'image'],
            ['section' => 'homepage', 'key' => 'join_title', 'value' => 'Partner with the Research Ethics Office', 'type' => 'text'],
            ['section' => 'homepage', 'key' => 'join_text', 'value' => 'Faculty, students, and external researchers conducting human-participant or animal-subject studies may access the WMSU REO Portal to submit protocols, monitor review milestones, and obtain official Ethics Clearance.', 'type' => 'text'],

            // Resources Copy (Homepage #forms)
            ['section' => 'resources', 'key' => 'resources_title', 'value' => 'Official REO Forms & Reference', 'type' => 'text'],
            ['section' => 'resources', 'key' => 'resources_intro', 'value' => 'Download official WMSU REO application forms, review fee schedules, and answers to common ethics review questions.', 'type' => 'text'],

            // Legal Pages (100% CMS-backed Terms of Service & Privacy Policy)
            ['section' => 'legal', 'key' => 'terms_effective_date', 'value' => 'Effective January 2026', 'type' => 'text'],
            ['section' => 'legal', 'key' => 'terms_content', 'value' => $termsHtml, 'type' => 'html'],
            ['section' => 'legal', 'key' => 'privacy_effective_date', 'value' => 'Effective January 2026 · Republic Act No. 10173 Compliant', 'type' => 'text'],
            ['section' => 'legal', 'key' => 'privacy_content', 'value' => $privacyHtml, 'type' => 'html'],

            // Footer & Office Contact
            ['section' => 'footer', 'key' => 'footer_about', 'value' => 'Safeguarding the rights and welfare of human participants and animal subjects in research through ethical review and compliance at Western Mindanao State University.', 'type' => 'text'],
            ['section' => 'footer', 'key' => 'footer_address', 'value' => "2nd Floor, Research Center Building (Campus A), Western Mindanao State University\nNormal Road, Baliwasan, Zamboanga City 7000, Philippines", 'type' => 'text'],
            ['section' => 'footer', 'key' => 'footer_hours', 'value' => 'Monday to Friday: 8:00 AM to 6:00 PM (Lunch: 12:00 PM to 1:00 PM) | Saturday: 10:00 AM to 3:00 PM', 'type' => 'text'],
            ['section' => 'footer', 'key' => 'footer_email', 'value' => 'reo@wmsu.edu.ph', 'type' => 'text'],
            ['section' => 'footer', 'key' => 'footer_phone', 'value' => '0997 632 3622 / (062) 991-1771', 'type' => 'text'],
            ['section' => 'footer', 'key' => 'footer_facebook', 'value' => 'https://www.facebook.com/profile.php?id=100066732383288', 'type' => 'text'],

            // Auth Screen Imagery (used by auth/login.blade.php)
            ['section' => 'auth', 'key' => 'login_image', 'value' => 'images/wmsu1.jpg', 'type' => 'image'],
        ];

        $canonicalKeys = array_column($entries, 'key');

        // Remove orphaned legacy keys that are no longer rendered on the modernized portal
        CmsContent::query()->whereNotIn('key', $canonicalKeys)->delete();

        foreach ($entries as $entry) {
            CmsContent::updateOrCreate(
                ['key' => $entry['key']],
                $entry
            );
        }

        Cache::forget('reo.cms.all');
    }
}
