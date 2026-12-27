<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CmsContent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function terms(): View
    {
        return view('public.terms', [
            'termsHtml' => CmsContent::sanitizeHtml($this->resolveCmsValue('terms_content')),
        ]);
    }

    public function privacy(): View
    {
        return view('public.privacy', [
            'privacyHtml' => CmsContent::sanitizeHtml($this->resolveCmsValue('privacy_content')),
        ]);
    }

    private function resolveCmsValue(string $key): string
    {
        try {
            $cached = Cache::get('reo.cms.all');
            if ($cached !== null && isset($cached[$key])) {
                return (string) $cached[$key];
            }

            if (! Schema::hasTable('cms_contents')) {
                return '';
            }

            return (string) (CmsContent::query()->where('key', $key)->value('value') ?? '');
        } catch (\Throwable) {
            return '';
        }
    }
}
