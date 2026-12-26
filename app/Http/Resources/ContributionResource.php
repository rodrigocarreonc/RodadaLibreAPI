<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A request as its author sees it: no other user's data. */
class ContributionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action_type,
            'status' => $this->status,
            // Null while a new place waits for review, and once the place is deleted (hidden)
            'place_id' => $this->place?->id,
            // New places, edits and reports carry the name; older requests only have their place's
            'place_name' => $this->payload['name'] ?? $this->place?->name,
            // The type it was proposed with; a report only has its place's, null once it is deleted
            'type' => once(fn () => Category::pluck('slug', 'id'))[$this->payload['category_id'] ?? null] ?? $this->place?->category?->slug,
            'admin_comment' => $this->admin_comment,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
