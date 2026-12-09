<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ContactMessageResource;
use App\Models\ContactMessage;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Contact messages (8.1): `contact_messages.manage`. Opening a `new` message marks it `read`.
 */
class ContactMessageController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.status' => ['nullable', Rule::in(['new', 'read', 'replied', 'spam'])], 'filter.q' => ['nullable', 'string', 'max:100']]);
        $page = ContactMessage::query()->with('handler:id,name')
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%")->orWhere('subject', 'like', "%{$v}%")))
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, ContactMessageResource::class, $request);
    }

    public function show(Request $request, ContactMessage $contactMessage): ContactMessageResource
    {
        if ($contactMessage->status === 'new') {
            $contactMessage->forceFill(['status' => 'read', 'handled_by' => $request->user()->id, 'handled_at' => now()])->save();
        }

        return new ContactMessageResource($contactMessage->load('handler:id,name'));
    }

    public function status(Request $request, ContactMessage $contactMessage): ContactMessageResource
    {
        $data = $request->validate(['status' => ['required', Rule::in(['read', 'replied', 'spam'])]]);
        $old = $contactMessage->status;
        $contactMessage->forceFill(['status' => $data['status'], 'handled_by' => $request->user()->id, 'handled_at' => now()])->save();
        $this->audit->record('contact_message.status_changed', $contactMessage, ['status' => $old], ['status' => $data['status']], $request->user());

        return new ContactMessageResource($contactMessage->load('handler:id,name'));
    }
}
