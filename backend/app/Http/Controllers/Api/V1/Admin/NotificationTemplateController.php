<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveNotificationTemplateRequest;
use App\Http\Resources\NotificationTemplateResource;
use App\Models\NotificationTemplate;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** `notification_templates.manage`. System templates are editable but there is no delete endpoint. */
class NotificationTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.key' => ['nullable', 'string'], 'filter.locale' => ['nullable', 'in:en,ar'], 'filter.channel' => ['nullable', 'in:database,email,push']]);
        $filter = (array) $request->query('filter', []);

        $page = NotificationTemplate::query()
            ->when($filter['key'] ?? null, fn ($q, $v) => $q->where('key', $v))
            ->when($filter['locale'] ?? null, fn ($q, $v) => $q->where('locale', $v))
            ->when($filter['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v))
            ->orderBy('key')->orderBy('channel')->orderBy('locale')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, NotificationTemplateResource::class, $request);
    }

    public function show(NotificationTemplate $template): NotificationTemplateResource
    {
        return new NotificationTemplateResource($template);
    }

    public function store(SaveNotificationTemplateRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $template = new NotificationTemplate($data);
        $template->forceFill(['key' => $data['key'], 'channel' => $data['channel'], 'locale' => $data['locale'], 'updated_by' => $request->user()->id])->save();
        $template->refresh(); // load DB defaults (is_system, is_active)
        $audit->recordCreated('notification_template.created', $template, $request->user());

        return (new NotificationTemplateResource($template))->response()->setStatusCode(201);
    }

    public function update(SaveNotificationTemplateRequest $request, NotificationTemplate $template, AuditLogger $audit): NotificationTemplateResource
    {
        $old = $template->attributesToArray();
        $template->fill($request->validated())->forceFill(['updated_by' => $request->user()->id])->save();
        $audit->recordUpdated('notification_template.updated', $template, $old, $request->user());

        return new NotificationTemplateResource($template);
    }
}
