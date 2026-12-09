<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\CmsPage;
use App\Models\ContactMessage;
use App\Models\Faq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Public CMS (8.1): published pages, active FAQs, live banners and the contact form. Localized by Accept-Language.
 */
class CmsController extends Controller
{
    /** `about|contact|privacy|terms` or a custom slug; drafts are 404. */
    public function page(string $key): JsonResponse
    {
        $page = CmsPage::query()->where('status', 'published')
            ->where(fn ($q) => $q->where('key', $key)->orWhere('slug', $key))->firstOrFail();
        $text = $page->localized();

        return response()->json(['data' => [
            'key' => $page->key, 'slug' => $page->slug, 'title' => $text['title'], 'body' => $text['body'],
            'body_html' => CmsPage::renderMarkdown($text['body']), 'locale' => app()->getLocale(),
            'seo_title' => $page->seo_title, 'seo_description' => $page->seo_description,
            'published_at' => $page->published_at?->toIso8601String(), 'updated_at' => $page->updated_at?->toIso8601String(),
        ]]);
    }

    public function faqs(Request $request): JsonResponse
    {
        $request->validate(['filter.category' => ['nullable', 'string', 'max:50']]);
        $faqs = Faq::query()->where('is_active', true)
            ->when($request->input('filter.category'), fn ($q, $c) => $q->where('category', $c))
            ->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => $faqs->map(fn (Faq $f): array => ['id' => $f->id, 'category' => $f->category] + $f->localized())->values()]);
    }

    public function banners(Request $request): JsonResponse
    {
        $request->validate(['filter.placement' => ['nullable', 'string', 'max:30'], 'filter.type' => ['nullable', Rule::in(['banner', 'promo'])]]);
        $banners = Banner::query()->live()
            ->when($request->input('filter.placement'), fn ($q, $p) => $q->where('placement', $p))
            ->when($request->input('filter.type'), fn ($q, $t) => $q->where('type', $t))
            ->orderBy('sort_order')->orderBy('id')->limit(20)->get();

        return response()->json(['data' => $banners->map(fn (Banner $b): array => [
            'id' => $b->id, 'type' => $b->type, 'placement' => $b->placement, 'image_url' => $b->imageUrl(), 'link_url' => $b->link_url,
            'starts_at' => $b->starts_at?->toIso8601String(), 'ends_at' => $b->ends_at?->toIso8601String(),
        ] + $b->localized())->values()]);
    }

    /** Throttled (`contact`). A filled honeypot (`website`) is accepted but stored as spam. */
    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'subject' => ['nullable', 'string', 'max:190'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'website' => ['nullable', 'string', 'max:200'],
        ]);
        $message = new ContactMessage($data);
        $message->forceFill([
            'user_id' => $request->user('sanctum')?->id,
            'ip_address' => $request->ip(),
            'status' => filled($data['website'] ?? null) ? 'spam' : 'new',
        ])->save();

        return response()->json(['data' => ['received' => true]], 201);
    }
}
