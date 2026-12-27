<?php

namespace App\Models;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class CmsContent extends Model
{
    use HasFactory;

    /**
     * Allowlisted semantic HTML tags permitted inside rich CMS content (e.g. legal pages).
     *
     * @var list<string>
     */
    public const ALLOWED_HTML_TAGS = [
        'h2',
        'h3',
        'h4',
        'p',
        'ul',
        'ol',
        'li',
        'strong',
        'b',
        'em',
        'i',
        'a',
        'br',
        'hr',
    ];

    protected $fillable = [
        'section',
        'key',
        'value',
        'type',
    ];

    /**
     * Resolve a CMS image asset path (public/ asset, public storage disk upload, or URL)
     * into a reliable browser-loadable URL without double-prefixing `storage/`.
     */
    public static function resolveImageUrl(?string $path, ?string $fallback = null): ?string
    {
        $candidate = trim((string) ($path ?? ''));
        $fallbackClean = trim((string) ($fallback ?? ''));

        if ($candidate === '') {
            return $fallbackClean !== '' ? self::resolveFallbackUrl($fallbackClean) : null;
        }

        $normalized = str_replace('\\', '/', $candidate);

        if (str_contains($normalized, '..') || str_contains($normalized, "\0")) {
            return $fallbackClean !== '' ? self::resolveFallbackUrl($fallbackClean) : null;
        }

        if (
            str_starts_with($normalized, 'http://')
            || str_starts_with($normalized, 'https://')
            || str_starts_with($normalized, '//')
            || str_starts_with($normalized, '/')
        ) {
            return $normalized;
        }

        $clean = ltrim($normalized, '/');

        // Handle paths already prefixed with storage/ (or accidentally storage/storage/)
        if (str_starts_with($clean, 'storage/')) {
            $storageRelative = ltrim((string) preg_replace('#^(?:storage/)+#', '', $clean), '/');

            if ($storageRelative !== '' && self::publicDiskAssetExists($storageRelative)) {
                return asset('storage/' . $storageRelative);
            }

            return $fallbackClean !== '' ? self::resolveFallbackUrl($fallbackClean) : null;
        }

        // Direct public/ webroot file (e.g. images/wmsu1.jpg, images/reoc-nobg.png)
        if (is_file(public_path($clean))) {
            return asset($clean);
        }

        // Public storage disk file stored without storage/ prefix (e.g. cms/uuid.png, uploads/...)
        if (self::publicDiskAssetExists($clean)) {
            return asset('storage/' . $clean);
        }

        return $fallbackClean !== '' ? self::resolveFallbackUrl($fallbackClean) : null;
    }

    /**
     * Defense-in-depth HTML sanitizer for CMS legal & rich text blocks.
     * Preserves clean semantic tags while removing scripts, event handlers, styles, and unsafe URLs.
     */
    public static function sanitizeHtml(?string $html): string
    {
        $raw = trim((string) ($html ?? ''));
        if ($raw === '') {
            return '';
        }

        // Strip script and style elements together with their inner payloads first
        $stripped = (string) preg_replace('#<(script|style|iframe|object|embed|svg|math)\b[^>]*>.*?</\1>#is', '', $raw);

        $tagString = '<' . implode('><', self::ALLOWED_HTML_TAGS) . '>';
        $stripped = strip_tags($stripped, $tagString);

        if ($stripped === '') {
            return '';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousLibXml = libxml_use_internal_errors(true);

        try {
            $wrapped = '<!DOCTYPE html><html><body><div id="reo-cms-root">' . $stripped . '</div></body></html>';
            $dom->loadHTML(
                '<?xml encoding="UTF-8">' . $wrapped,
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );

            $root = $dom->getElementById('reo-cms-root');
            if (! $root instanceof DOMElement) {
                return e(strip_tags($stripped));
            }

            self::sanitizeDomChildren($root);

            $output = '';
            foreach ($root->childNodes as $child) {
                $output .= $dom->saveHTML($child);
            }

            return trim($output);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibXml);
        }
    }

    private static function sanitizeDomChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);
                continue;
            }

            if (! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (! in_array($tag, self::ALLOWED_HTML_TAGS, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            // Strip all attributes except allowlisted safe attributes on <a>
            $attrNames = [];
            foreach ($node->attributes as $attr) {
                $attrNames[] = $attr->name;
            }

            if ($tag !== 'a') {
                foreach ($attrNames as $name) {
                    $node->removeAttribute($name);
                }
            } else {
                foreach ($attrNames as $name) {
                    $lower = strtolower($name);
                    if (! in_array($lower, ['href', 'title', 'target', 'rel'], true)) {
                        $node->removeAttribute($name);
                    }
                }

                if ($node->hasAttribute('href')) {
                    $href = self::sanitizeHref($node->getAttribute('href'));
                    if ($href === null) {
                        $node->removeAttribute('href');
                    } else {
                        $node->setAttribute('href', $href);
                    }
                }

                if ($node->hasAttribute('target')) {
                    $target = strtolower(trim($node->getAttribute('target')));
                    if ($target === '_blank') {
                        $node->setAttribute('target', '_blank');
                        $node->setAttribute('rel', 'noopener noreferrer');
                    } else {
                        $node->removeAttribute('target');
                    }
                }
            }

            self::sanitizeDomChildren($node);
        }
    }

    private static function sanitizeHref(string $href): ?string
    {
        $decoded = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = trim((string) preg_replace('/[\x00-\x20\x7F]+/', '', $decoded));

        if ($clean === '') {
            return null;
        }

        if (
            str_starts_with($clean, '/')
            || str_starts_with($clean, '#')
            || preg_match('#^(?:https?|mailto|tel):#i', $clean) === 1
        ) {
            return trim($href);
        }

        return '#';
    }

    private static function publicDiskAssetExists(string $relativePath): bool
    {
        if (is_file(public_path('storage/' . $relativePath))) {
            return true;
        }

        try {
            return Storage::disk('public')->exists($relativePath);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function resolveFallbackUrl(string $fallback): string
    {
        $normalized = str_replace('\\', '/', trim($fallback));

        if (
            str_starts_with($normalized, 'http://')
            || str_starts_with($normalized, 'https://')
            || str_starts_with($normalized, '//')
            || str_starts_with($normalized, '/')
        ) {
            return $normalized;
        }

        $clean = ltrim($normalized, '/');
        if (str_starts_with($clean, 'storage/')) {
            $storageRelative = ltrim((string) preg_replace('#^(?:storage/)+#', '', $clean), '/');

            return asset('storage/' . $storageRelative);
        }

        return asset($clean);
    }
}
