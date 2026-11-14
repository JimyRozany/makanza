<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** Public detail: adds the ancestor path, e.g. Egypt > Cairo > Maadi. */
class LocationDetailResource extends LocationResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'path' => collect($this->pathFromRoot())->map(fn ($node) => [
                'id' => $node->id,
                'type' => $node->type->value,
                'name' => $node->localizedName(),
                'slug' => $node->slug,
            ])->all(),
        ];
    }
}
