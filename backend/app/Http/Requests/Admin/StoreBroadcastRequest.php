<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserStatus;
use App\Models\NotificationTemplate;
use App\Services\BroadcastAudienceResolver;
use App\Support\NotificationPlaceholders;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBroadcastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:5000'],
            'template_id' => ['nullable', 'integer', 'exists:notification_templates,id'],
            'audience' => ['required', 'array'],
            'audience.roles' => ['sometimes', 'nullable', 'array', 'min:1'],
            'audience.roles.*' => ['string', Rule::in(BroadcastAudienceResolver::TARGETABLE_ROLES)],
            'audience.user_ids' => ['sometimes', 'nullable', 'array', 'min:1', 'max:1000'],
            'audience.user_ids.*' => ['integer', 'distinct'],
            'audience.university_id' => ['sometimes', 'nullable', 'integer', 'exists:universities,id'],
            'audience.status' => ['sometimes', Rule::enum(UserStatus::class)],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', 'distinct', Rule::in(['database', 'email', 'push'])],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if (! BroadcastAudienceResolver::hasCriterion((array) $this->input('audience'))) {
                $validator->errors()->add('audience', __('Provide at least one of roles, user_ids or university_id.'));
            }
            $key = 'broadcast.announcement';
            if ($this->filled('template_id')) {
                $template = NotificationTemplate::query()->find($this->integer('template_id'));
                if ($template?->key !== $key) {
                    $validator->errors()->add('template_id', __('Only broadcast.announcement templates can be used for broadcasts.'));

                    return;
                }
            }
            $unknown = NotificationPlaceholders::unknown($key, (string) $this->input('title'), (string) $this->input('body'));
            if ($unknown !== []) {
                $validator->errors()->add('body', __('Unknown placeholders: :unknown.', ['unknown' => implode(', ', $unknown)]));
            }
        }];
    }
}
