<?php

namespace App\Http\Requests\Admin;

use App\Models\NotificationTemplate;
use App\Support\NotificationPlaceholders;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create: key/channel/locale required and unique together. Update: only subject/body/is_active may change. */
class SaveNotificationTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $template = $this->route('template');
        $creating = $template === null;
        $required = $creating ? 'required' : 'sometimes';

        return [
            'key' => $creating ? ['required', 'string', Rule::in(array_keys(NotificationPlaceholders::KEYS))] : ['prohibited'],
            'channel' => $creating ? ['required', Rule::in(['database', 'email', 'push'])] : ['prohibited'],
            'locale' => $creating ? ['required', Rule::in(['en', 'ar'])] : ['prohibited'],
            'subject' => ['nullable', 'string', 'max:190'],
            'body' => [$required, 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            /** @var NotificationTemplate|null $template */
            $template = $this->route('template');
            $key = $template?->key ?? (string) $this->input('key');
            $channel = $template?->channel ?? (string) $this->input('channel');

            if ($template === null && NotificationTemplate::query()->where([
                'key' => $key, 'channel' => $channel, 'locale' => $this->input('locale'),
            ])->exists()) {
                $validator->errors()->add('key', __('A template for this key, channel and locale already exists.'));
            }
            $subject = $this->has('subject') ? (string) $this->input('subject') : (string) $template?->subject;
            $body = $this->has('body') ? (string) $this->input('body') : (string) $template?->body;
            $unknown = NotificationPlaceholders::unknown($key, $subject, $body);
            if ($unknown !== []) {
                $validator->errors()->add('body', __('Unknown placeholders: :unknown. Allowed: :allowed.', ['unknown' => implode(', ', $unknown), 'allowed' => implode(', ', NotificationPlaceholders::allowed($key))]));
            }
            if ($channel === 'email' && trim($subject) === '') {
                $validator->errors()->add('subject', __('The subject is required for email templates.'));
            }
        }];
    }
}
