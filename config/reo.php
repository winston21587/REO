<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Protocol Document Storage & Upload Limits
    |--------------------------------------------------------------------------
    |
    | Single source of truth for file limits, chunk sizing, signed URL TTLs,
    | and strict extension/MIME allowlists across the entire REO portal.
    |
    */

    'uploads' => [
        'disk' => env('FILESYSTEM_PROTOCOL_DISK', 'private'),

        // 25 MB per file
        'max_file_size_mb' => 25,
        'max_file_size_kb' => 25600,
        'max_file_size_bytes' => 25 * 1024 * 1024,

        // 150 MB total per protocol submission
        'max_total_size_mb' => 150,
        'max_total_size_bytes' => 150 * 1024 * 1024,

        // Max 20 files per protocol submission
        'max_files_per_submission' => 20,

        // Chunk sizes for resumable uploads
        'local_chunk_size_bytes' => 2 * 1024 * 1024, // 2 MB for Hostinger PHP workers
        'r2_chunk_size_bytes' => 4 * 1024 * 1024,    // 4 MB for direct R2 uploads

        // Staged upload expiration & presigned URL lifetimes
        'staged_ttl_hours' => 24,
        'signed_url_ttl_minutes' => 5,
        'presigned_put_ttl_minutes' => 15,

        // Strict mapping from DocumentRequirement::file_type to allowed extensions
        'allowed_extensions_by_type' => [
            'PDF' => ['pdf'],
            'Word' => ['doc', 'docx'],
            'Others' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            'PDF,Others' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ],

        // Strict binary finfo MIME allowlist per extension
        'allowed_mimes_by_extension' => [
            'pdf' => [
                'application/pdf',
                'application/x-pdf',
            ],
            'doc' => [
                'application/msword',
                'application/vnd.ms-office',
                'application/cdfv2',
                'application/octet-stream', // Legacy OLE2 fallback verified with magic bytes
            ],
            'docx' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
                'application/x-zip-compressed',
            ],
            'jpg' => ['image/jpeg', 'image/pjpeg'],
            'jpeg' => ['image/jpeg', 'image/pjpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Submission Rate Limiting (Synced between Middleware & Service)
    |--------------------------------------------------------------------------
    */

    'rate_limits' => [
        'cooldown_seconds' => 5,
        'hourly_max' => 10,
        'daily_max' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Review Types & Ethics Governance
    |--------------------------------------------------------------------------
    */

    'review_types' => [
        'unassigned' => 'Unassigned',
        'exempt' => 'Exempt Review',
        'expedited' => 'Expedited Review',
        'full_board' => 'Full Board Review',
    ],

    /*
    |--------------------------------------------------------------------------
    | Templates & Read-Only Precompiled Fonts
    |--------------------------------------------------------------------------
    */

    'templates' => [
        'recommendation_letter_pdf' => resource_path('templates/pdf/Result-of-Review-Form(NEW).pdf'),
        'cover_letter_pdf' => resource_path('templates/pdf/Cover Letter.pdf'),
        'exemption_certificate_pdf' => resource_path('templates/pdf/2026-Certificate of Exemption template.pdf'),
        'analytics_report_docx' => resource_path('templates/docx/report_template.docx'),
        'tcpdf_fonts_dir' => resource_path('fonts/tcpdf'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Institutional Certificate Metadata
    |--------------------------------------------------------------------------
    */

    'certificate' => [
        'institution_name' => 'Western Mindanao State University',
        'committee_name' => 'Research Ethics Office (REO)',
        'code_prefix' => 'REO',
        'validity_years' => 1,
        'default_chair_title' => 'Chair, Research Ethics Office',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication & OTP Rules
    |--------------------------------------------------------------------------
    */

    'auth' => [
        'otp_ttl_minutes' => 10,
        'otp_length' => 6,
    ],

];
