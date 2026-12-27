<?php

namespace Database\Factories;

use App\Models\Plan;
use App\Models\SubscriptionRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SubscriptionRequest> */
class SubscriptionRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'payment_method' => 'instapay',
            'payment_reference' => 'TX-'.fake()->numerify('######'),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (SubscriptionRequest $request): void {
            $plan = $request->plan_id ? Plan::query()->find($request->plan_id) : Plan::factory()->create();
            $request->forceFill([
                'user_id' => $request->user_id ?? User::factory()->create()->id,
                'plan_id' => $plan->id,
                'kind' => $request->kind ?? 'new',
                'amount' => $request->amount ?? $plan->price_amount,
                'currency_code' => $request->currency_code ?? $plan->currency_code,
                'disk' => $request->disk ?? 'private',
                'path' => $request->path ?? 'subscription-receipts/test/'.fake()->uuid().'.pdf',
                'original_name' => $request->original_name ?? 'receipt.pdf',
                'mime_type' => $request->mime_type ?? 'application/pdf',
                'size_bytes' => $request->size_bytes ?? 1024,
                'sha256' => $request->sha256 ?? hash('sha256', fake()->uuid()),
                'status' => $request->status ?? 'pending',
            ]);
        });
    }
}
