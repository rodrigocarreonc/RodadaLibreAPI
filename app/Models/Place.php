<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;

class Place extends Model
{
    use SoftDeletes;

    protected $table = 'places';

    protected $fillable = [
        'name',
        'description',
        'schedule',
        'capacity',
        'cost',
        'latitude',
        'longitude',
        'category_id',
        'user_id',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Deletes the place: soft, so it is hidden but can be restored with its photos. Its pending
     * requests are closed, except [exceptRequestId]: the request that deletes it.
     */
    public function remove(?int $exceptRequestId = null): void
    {
        ChangeRequest::where('place_id', $this->id)
            ->where('status', 'pending')
            ->when($exceptRequestId, fn ($query) => $query->whereKeyNot($exceptRequestId))
            ->update(['status' => 'rejected', 'admin_comment' => 'El lugar fue eliminado.']);

        $this->delete();
    }

    /** Who created it. */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function photos()
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * Applies an update: the fields, the photos in photo_ids are added and the ones in
     * remove_photo_ids are soft deleted. Photos in neither list stay as they are.
     */
    public function applyChanges(array $data): void
    {
        $this->update(collect($data)->except(['photo_ids', 'remove_photo_ids'])->toArray());
        $this->attachPhotos($data['photo_ids'] ?? []);
        // Soft deleted, keeping the file and the place, so a removal by mistake can be restored.
        // Only this place's photos: a request may be approved after they changed.
        $this->photos()->whereIn('id', $data['remove_photo_ids'] ?? [])->delete();
    }

    public function attachPhotos(array $photoIds): void
    {
        if (empty($photoIds)) {
            return;
        }

        Photo::withoutGlobalScope('approved')
            ->whereIn('id', $photoIds)
            // A photo that already belongs to another place stays there
            ->where(fn ($query) => $query->whereNull('place_id')->orWhere('place_id', $this->id))
            ->update(['place_id' => $this->id, 'status' => 'approved']);
    }

    /** With $placeId, the rules to update that place, which can also remove its photos. */
    public static function validations(?int $placeId = null)
    {
        $rules = [
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:100',
            'description' => 'nullable|string',

            'schedule' => 'nullable|string',
            'capacity' => 'nullable|integer',
            'cost' => 'nullable|numeric',

            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',

            'photo_ids' => 'nullable|array',
            // Only the user's own new photos, or ones the place already has: nobody can take another's photo
            'photo_ids.*' => Rule::exists('photos', 'id')->withoutTrashed()->where(
                fn ($query) => $query->where(fn ($query) => $query->whereNull('place_id')->where('user_id', auth()->id()))
                    ->when($placeId, fn ($query) => $query->orWhere('place_id', $placeId))
            ),
        ];

        if ($placeId) {
            $rules['remove_photo_ids'] = 'nullable|array';
            $rules['remove_photo_ids.*'] = Rule::exists('photos', 'id')->withoutTrashed()->where('place_id', $placeId);
        }

        return $rules;
    }

    public static function messageErrors()
    {
        return [
            'category_id.required' => 'Category is required.',
            'category_id.exists' => 'The selected category does not exist.',
            'category_id.in' => 'Only an admin or moderator can change the type of a place.',

            'name.required' => 'Name is required.',
            'name.string' => 'Name must be text.',
            'name.max' => 'Name cannot be longer than 100 characters.',

            'description.string' => 'Description must be text.',
            'schedule.string' => 'Schedule must be text.',
            'capacity.integer' => 'Capacity must be an integer.',
            'cost.numeric' => 'Cost must be a number.',

            'latitude.required' => 'Latitude is required.',
            'latitude.numeric' => 'Latitude must be a number.',

            'longitude.required' => 'longitude is required.',
            'longitude.numeric' => 'longitude must be a number.',

            'photo_ids.array' => 'Photo IDs must be submitted as an array.',
            'photo_ids.*.exists' => 'One of the selected photos does not exist or is not yours.',

            'remove_photo_ids.array' => 'Photo IDs to remove must be submitted as an array.',
            'remove_photo_ids.*.exists' => 'One of the photos to remove does not belong to this place.',
        ];
    }
}
