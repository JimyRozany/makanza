<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\RentalListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rental_listing_id' => RentalListing::factory(),
            'tenant_id' => User::factory(),
            'last_message_at' => null,
        ];
    }
}
