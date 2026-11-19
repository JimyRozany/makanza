<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function public(SettingsRegistry $registry): JsonResponse
    {
        $definitions = $registry->definitions();
        $publicKeys = array_keys(array_filter($definitions, fn (array $definition): bool => $definition['public'] ?? false));
        $stored = Setting::query()->whereIn('key', $publicKeys)->get()->keyBy('key');
        $data = [];

        foreach ($publicKeys as $key) {
            $setting = $stored->get($key);
            $name = substr($key, strlen('general.'));
            $data[$name] = $setting?->value ?? $definitions[$key]['default'];
        }

        return response()->json(['data' => $data]);
    }

    public function index(Request $request, SettingsRegistry $registry): JsonResponse
    {
        $request->validate(['group' => ['nullable', Rule::in($registry->adminGroups())]]);

        return response()->json(['data' => $this->settingsData($registry, $registry->adminGroups(), $request->query('group'))]);
    }

    public function commission(SettingsRegistry $registry): JsonResponse
    {
        return response()->json(['data' => $this->settingsData($registry, ['commission'], 'commission')]);
    }

    public function security(SettingsRegistry $registry): JsonResponse
    {
        return response()->json(['data' => $this->settingsData($registry, ['security'], 'security')]);
    }

    public function update(Request $request, SettingsRegistry $registry, AuditLogger $auditLogger): JsonResponse
    {
        return $this->updateSettings($request, $registry, $auditLogger, $registry->adminGroups());
    }

    public function updateCommission(Request $request, SettingsRegistry $registry, AuditLogger $auditLogger): JsonResponse
    {
        return $this->updateSettings($request, $registry, $auditLogger, ['commission']);
    }

    public function updateSecurity(Request $request, SettingsRegistry $registry, AuditLogger $auditLogger): JsonResponse
    {
        return $this->updateSettings($request, $registry, $auditLogger, ['security']);
    }

    /** @param list<string> $allowedGroups */
    private function updateSettings(Request $request, SettingsRegistry $registry, AuditLogger $auditLogger, array $allowedGroups): JsonResponse
    {
        $request->validate(['settings' => ['required', 'array', 'min:1']]);
        $values = $registry->validateValues($request->input('settings'), $allowedGroups);
        $oldValues = [];
        $newValues = [];

        DB::transaction(function () use ($values, $request, $auditLogger, &$oldValues, &$newValues): void {
            $existing = Setting::query()->whereIn('key', array_keys($values))->lockForUpdate()->get()->keyBy('key');

            foreach ($values as $key => $value) {
                $setting = $existing->get($key);
                if ($setting !== null && $setting->value === $value) {
                    continue;
                }

                $oldValues[$key] = $setting?->value;
                $newValues[$key] = $value;
                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => $value, 'updated_by' => $request->user()->id],
                );
            }

            if ($newValues !== []) {
                $auditLogger->record('settings.updated', null, $oldValues, $newValues, $request->user());
            }
        });

        return response()->json(['data' => $this->settingsData($registry, $allowedGroups)]);
    }

    /** @param list<string> $allowedGroups
     * @return list<array{key: string, group: string, type: string, value: mixed, is_set: bool}>
     */
    private function settingsData(SettingsRegistry $registry, array $allowedGroups, ?string $group = null): array
    {
        $definitions = array_filter(
            $registry->definitions(),
            fn (array $definition): bool => in_array($definition['group'], $allowedGroups, true)
                && ($group === null || $definition['group'] === $group),
        );
        $stored = Setting::query()->whereIn('key', array_keys($definitions))->get()->keyBy('key');
        $data = [];

        foreach ($definitions as $key => $definition) {
            $setting = $stored->get($key);
            $data[] = [
                'key' => $key,
                'group' => $definition['group'],
                'type' => $definition['type'],
                'value' => $setting?->value ?? $definition['default'],
                'is_set' => $setting !== null && $setting->value !== null,
            ];
        }

        return $data;
    }
}
