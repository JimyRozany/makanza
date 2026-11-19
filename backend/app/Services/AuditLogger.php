<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    public function recordCreated(string $action, Model $auditable, ?User $actor = null): AuditLog
    {
        return $this->record($action, $auditable, null, $auditable->attributesToArray(), $actor);
    }

    /** @param array<string, mixed> $oldAttributes */
    public function recordUpdated(string $action, Model $auditable, array $oldAttributes, ?User $actor = null): AuditLog
    {
        $newAttributes = $auditable->attributesToArray();
        $oldValues = [];
        $newValues = [];

        foreach (array_unique([...array_keys($oldAttributes), ...array_keys($newAttributes)]) as $key) {
            if (in_array($key, ['created_at', 'updated_at'], true)) {
                continue;
            }

            if (($oldAttributes[$key] ?? null) !== ($newAttributes[$key] ?? null)) {
                $oldValues[$key] = $oldAttributes[$key] ?? null;
                $newValues[$key] = $newAttributes[$key] ?? null;
            }
        }

        return $this->record($action, $auditable, $oldValues, $newValues, $actor);
    }

    /** @param array<string, mixed>|null $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        string $action,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?User $actor = null,
    ): AuditLog {
        $request = request();
        $requestId = $request->attributes->get('request_id');

        return AuditLog::query()->create([
            'actor_id' => $actor?->id ?? Auth::id(),
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $this->sanitize($oldValues),
            'new_values' => $this->sanitize($newValues),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'request_id' => is_string($requestId) ? substr($requestId, 0, 36) : null,
        ]);
    }

    /** @param array<string, mixed>|null $values
     * @return array<string, mixed>|null
     */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            $isPasswordPolicy = $key === 'security.password_min_length';
            if (! $isPasswordPolicy && preg_match('/password|token|secret|authorization|cookie|api[_-]?key/i', (string) $key) === 1) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = $this->sanitize($value);
            }
        }

        return $values;
    }
}
