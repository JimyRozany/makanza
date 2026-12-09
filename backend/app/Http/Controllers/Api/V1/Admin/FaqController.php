<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\FaqResource;
use App\Models\Faq;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * FAQs (8.1): `faqs.manage`. Small list, returned whole in display order.
 */
class FaqController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): AnonymousResourceCollection
    {
        return FaqResource::collection(Faq::query()->orderBy('sort_order')->orderBy('id')->get());
    }

    public function show(Faq $faq): FaqResource
    {
        return new FaqResource($faq);
    }

    public function store(Request $request): JsonResponse
    {
        $faq = new Faq($this->validated($request, true));
        $faq->sort_order ??= (int) Faq::query()->max('sort_order') + 1;
        $faq->forceFill(['updated_by' => $request->user()->id])->save();
        $this->audit->recordCreated('faq.created', $faq, $request->user());

        return (new FaqResource($faq->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Faq $faq): FaqResource
    {
        $old = $faq->attributesToArray();
        $faq->fill($this->validated($request, false))->forceFill(['updated_by' => $request->user()->id])->save();
        $this->audit->recordUpdated('faq.updated', $faq, $old, $request->user());

        return new FaqResource($faq);
    }

    public function destroy(Request $request, Faq $faq): Response
    {
        $this->audit->record('faq.deleted', $faq, ['question' => $faq->question], null, $request->user());
        $faq->delete();

        return response()->noContent();
    }

    /** `{ids: [...]}` — every FAQ id exactly once, in the new order. */
    public function order(Request $request): AnonymousResourceCollection
    {
        $all = Faq::query()->pluck('id')->sort()->values()->all();
        $data = $request->validate(['ids' => ['required', 'array', 'size:'.count($all)], 'ids.*' => ['integer', 'distinct', 'in:'.implode(',', $all ?: [0])]]);
        DB::transaction(function () use ($data): void {
            foreach ($data['ids'] as $i => $id) {
                Faq::query()->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
        $this->audit->record('faq.reordered', null, null, ['ids' => $data['ids']], $request->user());

        return $this->index();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'question' => [$req, 'string', 'max:300'],
            'answer' => [$req, 'string', 'max:5000'],
            'translations' => ['sometimes', 'nullable', 'array:ar'],
            'translations.ar' => ['nullable', 'array:question,answer'],
            'translations.ar.question' => ['nullable', 'string', 'max:300'],
            'translations.ar.answer' => ['nullable', 'string', 'max:5000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:50'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
