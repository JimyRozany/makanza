<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AlertSubscription;
use App\Services\SystemAlertService;
use App\Support\SystemAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** `alerts.receive`: which system alerts the caller receives (default: all). */
class AlertSubscriptionController extends Controller
{
    public function __construct(private SystemAlertService $alerts) {}

    public function show(Request $request): JsonResponse
    {
        return $this->payload($request);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subscriptions' => ['required', 'array', 'min:1'],
            'subscriptions.*' => ['boolean'],
        ]);
        $unknown = array_diff(array_keys($data['subscriptions']), array_keys(SystemAlerts::KEYS));
        if ($unknown !== []) {
            throw new ApiException('validation_failed', 'Unknown alert keys.', 422, [
                'subscriptions' => ['Unknown keys: '.implode(', ', $unknown)],
            ]);
        }

        foreach ($data['subscriptions'] as $key => $enabled) {
            AlertSubscription::query()->updateOrCreate(
                ['user_id' => $request->user()->id, 'alert_key' => $key],
                ['is_enabled' => (bool) $enabled],
            );
        }

        return $this->payload($request);
    }

    private function payload(Request $request): JsonResponse
    {
        $state = $this->alerts->subscriptionsFor($request->user());

        return response()->json(['data' => collect(SystemAlerts::KEYS)->map(fn ($label, $key) => [
            'key' => $key, 'label' => $label, 'enabled' => $state[$key],
        ])->values()]);
    }
}
