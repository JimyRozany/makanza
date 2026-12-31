<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SettingsRegistry
{
    /** @return array<string, array{group: string, type: string, default: mixed, rules: array, nested_rules?: array, public?: bool}> */
    public function definitions(): array
    {
        return [
            // Stage R D91: referrals are paused until subscriptions run; off = sign-up refuses a code, nothing qualifies.
            'referral.enabled' => ['group' => 'referral', 'type' => 'boolean', 'default' => false, 'rules' => ['required', 'boolean']],
            'referral.qualify_on' => ['group' => 'referral', 'type' => 'enum', 'default' => 'rental_started', 'rules' => ['required', 'in:rental_created,rental_started']],
            'referral.reward_type' => ['group' => 'referral', 'type' => 'enum', 'default' => null, 'rules' => ['nullable', 'in:fixed,percent']],
            'referral.reward_value' => ['group' => 'referral', 'type' => 'decimal', 'default' => null, 'rules' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/']],
            'referral.reward_currency' => ['group' => 'referral', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'size:3', 'exists:currencies,code']],
            'referral.reward_valid_days' => ['group' => 'referral', 'type' => 'integer', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:3650']],

            // Stage R R5 (D90, D92, D98): manual subscription payments; methods and accounts are set by an admin.
            'subscription.payment_methods' => ['group' => 'subscription', 'type' => 'array', 'default' => null, 'rules' => ['nullable', 'array', 'list', 'max:10'], 'nested_rules' => [
                '*' => ['array:key,label_en,label_ar,account'],
                '*.key' => ['required', 'string', 'regex:/^[a-z0-9_]{2,30}$/', 'distinct'],
                '*.label_en' => ['required', 'string', 'max:60'],
                '*.label_ar' => ['required', 'string', 'max:60'],
                '*.account' => ['required', 'string', 'max:120'],
            ]],
            'subscription.grace_days' => ['group' => 'subscription', 'type' => 'integer', 'default' => 3, 'rules' => ['required', 'integer', 'min:0', 'max:30']],
            'subscription.reminder_days' => ['group' => 'subscription', 'type' => 'integer', 'default' => 3, 'rules' => ['required', 'integer', 'min:1', 'max:15']],

            'booking.expiry_days' => ['group' => 'booking', 'type' => 'integer', 'default' => 14, 'rules' => ['required', 'integer', 'min:1', 'max:365']],
            'booking.require_student_profile' => ['group' => 'booking', 'type' => 'boolean', 'default' => true, 'rules' => ['required', 'boolean']],
            'booking.require_verified_student' => ['group' => 'booking', 'type' => 'boolean', 'default' => false, 'rules' => ['required', 'boolean']],
            'booking.max_active_per_student' => ['group' => 'booking', 'type' => 'integer', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:100']],

            'rental.min_duration' => ['group' => 'rental', 'type' => 'integer', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:3650']],
            'rental.max_duration' => ['group' => 'rental', 'type' => 'integer', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:3650']],
            'rental.overdue_grace_days' => ['group' => 'rental', 'type' => 'integer', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:365']],

            'payment.methods' => ['group' => 'payment', 'type' => 'array', 'default' => null, 'rules' => ['nullable', 'array', 'list', 'max:10'], 'nested_rules' => ['*' => ['string', 'distinct', 'max:40']]],
            'nearby_place.categories' => ['group' => 'property', 'type' => 'array', 'default' => null, 'rules' => ['nullable', 'array', 'list', 'max:50'], 'nested_rules' => ['*' => ['string', 'distinct', 'max:50', 'regex:/^[a-z0-9_]+$/']]],
            'registration.requires_approval' => ['group' => 'registration', 'type' => 'boolean', 'default' => false, 'rules' => ['required', 'boolean']],

            'notification.enabled_channels' => ['group' => 'notification', 'type' => 'array', 'default' => null, 'rules' => ['nullable', 'array', 'list', 'max:10'], 'nested_rules' => ['*' => ['string', 'distinct', 'max:40']]],
            'notification.quiet_hours' => ['group' => 'notification', 'type' => 'object', 'default' => null, 'rules' => ['nullable', 'array:start,end'], 'nested_rules' => ['start' => ['required_with:value', 'date_format:H:i'], 'end' => ['required_with:value', 'date_format:H:i']]],
            'notification.push_enabled' => ['group' => 'notification', 'type' => 'boolean', 'default' => false, 'rules' => ['required', 'boolean']],

            'security.password_min_length' => ['group' => 'security', 'type' => 'integer', 'default' => 12, 'rules' => ['required', 'integer', 'min:8', 'max:128']],
            'security.login_max_attempts' => ['group' => 'security', 'type' => 'integer', 'default' => 10, 'rules' => ['required', 'integer', 'min:1', 'max:100']],
            'security.login_decay_minutes' => ['group' => 'security', 'type' => 'integer', 'default' => 1, 'rules' => ['required', 'integer', 'min:1', 'max:1440']],
            'security.api_rate_limit_per_minute' => ['group' => 'security', 'type' => 'integer', 'default' => 60, 'rules' => ['required', 'integer', 'min:1', 'max:10000']],

            'files.contract_max_kb' => ['group' => 'files', 'type' => 'integer', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:1048576']],
            'files.contract_mime_types' => ['group' => 'files', 'type' => 'array', 'default' => ['application/pdf'], 'rules' => ['required', 'array', 'list', 'min:1', 'max:20'], 'nested_rules' => ['*' => ['string', 'distinct', 'max:100']]],
            'files.exports_retention_days' => ['group' => 'files', 'type' => 'integer', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:3650']],
            'files.exports_max_rows' => ['group' => 'files', 'type' => 'integer', 'default' => null, 'rules' => ['nullable', 'integer', 'min:1', 'max:10000000']],

            // Q26 answered 2026-12-09 (D78): anonymize 365 days after delete, login history 180, activity 365, exports 7.
            'retention.user_anonymize_after_days' => ['group' => 'retention', 'type' => 'integer', 'default' => 365, 'rules' => ['nullable', 'integer', 'min:1', 'max:36500']],
            'retention.login_history_days' => ['group' => 'retention', 'type' => 'integer', 'default' => 180, 'rules' => ['nullable', 'integer', 'min:1', 'max:36500']],
            'retention.activity_days' => ['group' => 'retention', 'type' => 'integer', 'default' => 365, 'rules' => ['nullable', 'integer', 'min:1', 'max:36500']],
            'retention.export_days' => ['group' => 'retention', 'type' => 'integer', 'default' => 7, 'rules' => ['nullable', 'integer', 'min:1', 'max:36500']],
            // Stage R R7: daily listing view counts older than this are deleted by listing-views:prune.
            'retention.listing_views_days' => ['group' => 'retention', 'type' => 'integer', 'default' => 365, 'rules' => ['nullable', 'integer', 'min:30', 'max:36500']],

            'general.platform_name' => ['group' => 'general', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'max:120'], 'public' => true],
            'general.support_email' => ['group' => 'general', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'email', 'max:254'], 'public' => true],
            'general.support_phone' => ['group' => 'general', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'max:30'], 'public' => true],
            'general.default_currency' => ['group' => 'general', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'size:3', 'exists:currencies,code'], 'public' => true],
            'general.timezone' => ['group' => 'general', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'timezone']],
            'general.locales' => ['group' => 'general', 'type' => 'array', 'default' => ['en', 'ar'], 'rules' => ['required', 'array', 'list', 'min:1', 'max:2'], 'nested_rules' => ['*' => ['string', 'distinct', 'in:en,ar']], 'public' => true],

            'maintenance.categories' => ['group' => 'maintenance', 'type' => 'array', 'default' => null, 'rules' => ['nullable', 'array', 'list', 'max:100'], 'nested_rules' => ['*' => ['string', 'distinct', 'max:60']]],
            'support.categories' => ['group' => 'support', 'type' => 'array', 'default' => null, 'rules' => ['nullable', 'array', 'list', 'max:100'], 'nested_rules' => ['*' => ['string', 'distinct', 'max:60']]],
            'student_profile.required_fields' => ['group' => 'student_profile', 'type' => 'array', 'default' => null, 'rules' => ['nullable', 'array', 'list', 'max:4'], 'nested_rules' => ['*' => ['string', 'distinct', 'in:university_id,faculty_id,student_number,year_of_study']]],
        ];
    }

    /** @return list<string> */
    public function adminGroups(): array
    {
        return ['general', 'booking', 'rental', 'payment', 'notification', 'files', 'retention', 'maintenance', 'support', 'registration', 'property', 'listing', 'student_profile', 'referral', 'subscription'];
    }

    /** Stored value, or the registry default when the key has not been set. */
    public function value(string $key): mixed
    {
        $stored = Setting::query()->find($key);

        return $stored ? $stored->value : ($this->definitions()[$key]['default'] ?? null);
    }

    /** @param array<string, mixed> $values
     * @param  list<string>  $allowedGroups
     * @return array<string, mixed>
     */
    public function validateValues(array $values, array $allowedGroups): array
    {
        $definitions = $this->definitions();
        $errors = [];

        foreach ($values as $key => $value) {
            $definition = is_string($key) ? ($definitions[$key] ?? null) : null;
            if ($definition === null) {
                $errors['settings.'.(string) $key][] = __('The setting key is not supported.');

                continue;
            }
            if (! in_array($definition['group'], $allowedGroups, true)) {
                $errors['settings.'.$key][] = __('You are not allowed to update this setting group through this endpoint.');

                continue;
            }
            if ($value === null) {
                continue;
            }

            $rules = ['value' => $definition['rules']];
            foreach ($definition['nested_rules'] ?? [] as $nestedKey => $nestedRules) {
                $rules['value.'.$nestedKey] = $nestedRules;
            }
            $validator = Validator::make(['value' => $value], $rules);
            if ($validator->fails()) {
                $errors['settings.'.$key] = $validator->errors()->all();
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }
}
