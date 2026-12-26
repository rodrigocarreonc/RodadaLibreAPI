<?php

namespace App\Http\Resources;

use App\Models\Photo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestResource extends JsonResource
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
            'payload' => $this->payload,
            'status' => $this->status,
            'user' => [
                'id' => $this->user->id,
                'first_name' => $this->user->first_name,
                'last_name' => $this->user->last_name,
                'email' => $this->user->email,
            ],
            'place' => [
                'id' => optional($this->place)->id,
                'name' => optional($this->place)->name,
                'category' => optional(optional($this->place)->category)->name,
            ],
            // The place as it is now, with the payload's keys, so the moderator sees what a change would replace
            'current' => $this->place?->only(['category_id', 'name', 'description', 'schedule', 'capacity', 'cost', 'latitude', 'longitude']),
            // The photos with their URLs, so the moderator can see them before deciding
            'photos_to_add' => self::photos($this->payload['photo_ids'] ?? []),
            'photos_to_remove' => self::photos($this->payload['remove_photo_ids'] ?? []),
            'admin_comment' => $this->admin_comment,
            // Only for admins, who see everyone's reviews. Null for older ones, which did not save it.
            'reviewer' => $this->when(
                $request->user()?->hasRole('admin') && $this->relationLoaded('reviewer'),
                fn () => $this->reviewer?->only(['id', 'first_name', 'last_name'])
            ),
            'created_at' => $this->created_at->toDateTimeString(),
        ];
    }

    // shortcut: two queries per request in the list, load them all at once if the list gets long
    private static function photos(array $ids)
    {
        if (empty($ids)) {
            return [];
        }

        return Photo::withoutGlobalScope('approved')
            ->whereIn('id', $ids)
            ->get()
            ->map(fn ($photo) => ['id' => $photo->id, 'url' => $photo->url_source]);
    }
}
