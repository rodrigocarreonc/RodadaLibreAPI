<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlaceResource;
use App\Models\ChangeRequest;
use App\Models\Place;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlaceController extends Controller
{
    private const NEARBY_RADIUS_KM = 30;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $request->validate([
                'lat' => 'nullable|required_with:lng|numeric|between:-90,90',
                'lng' => 'nullable|required_with:lat|numeric|between:-180,180',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $query = Place::with('category', 'photos');

        if ($request->has('category')) {
            $query->where('category_id', $request->query('category'));
        }

        // Without a location, return everything so older app versions keep working
        if (! $request->filled('lat')) {
            return PlaceResource::collection($query->get());
        }

        $lat = (float) $request->query('lat');
        $lng = (float) $request->query('lng');

        // Bounding box in SQL first, then the exact distance in PHP on the few rows left
        $latDelta = self::NEARBY_RADIUS_KM / 111.045;
        $lngDelta = self::NEARBY_RADIUS_KM / (111.045 * max(cos(deg2rad($lat)), 0.01));

        $places = $query
            ->whereBetween('latitude', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('longitude', [$lng - $lngDelta, $lng + $lngDelta])
            ->get()
            ->filter(fn (Place $place) => self::distanceKm($lat, $lng, $place->latitude, $place->longitude) <= self::NEARBY_RADIUS_KM)
            ->values();

        return PlaceResource::collection($places);
    }

    private static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $data = $request->validate(Place::validations(), Place::messageErrors());

            $user = auth()->user();
            if ($user->hasAnyRole(['admin', 'moderator'])) {
                $place = DB::transaction(function () use ($data, $user) {
                    $place = Place::create([...collect($data)->except('photo_ids')->toArray(), 'user_id' => $user->id]);
                    $place->attachPhotos($data['photo_ids'] ?? []);
                    self::recordApplied($user, 'create', $place, $data);

                    return $place;
                });

                return response()->json([
                    'message' => 'Place created successfully',
                    'place' => new PlaceResource($place->load('category', 'photos')),
                ], 201);
            }

            ChangeRequest::create([
                'user_id' => $user->id,
                'action_type' => 'create',
                'payload' => $data,
            ]);

            return response()->json([
                'message' => 'Thanks! Your request has been submitted successfully',
            ], 202);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Saves a change an admin or moderator applied with no review as an approved request,
     * so it shows in their contributions like everyone else's.
     */
    private static function recordApplied($user, string $action, Place $place, array $payload): void
    {
        ChangeRequest::create([
            'user_id' => $user->id,
            // Applied by themselves, so it is also among the ones they reviewed
            'reviewed_by' => $user->id,
            'place_id' => $place->id,
            'action_type' => $action,
            'payload' => $payload,
            'status' => 'approved',
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Place $place)
    {
        return new PlaceResource($place->load('category', 'photos'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Place $place)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        try {
            $place = Place::find($id);

            if (! $place) {
                return response()->json([
                    'message' => 'Place not found',
                ], 404);
            }

            $user = auth()->user();
            // Moderators can do with places all an admin can; only roles are the admin's
            $isAdmin = $user->hasAnyRole(['admin', 'moderator']);

            if (! $isAdmin && ! $place->user()->is($user)) {
                return response()->json([
                    'message' => 'You can only edit the places you created',
                ], 403);
            }

            $rules = Place::validations($place->id);
            if (! $isAdmin) {
                // Only an admin or moderator can change the type of a place
                $rules['category_id'] = ['required', Rule::in([$place->category_id])];
            }
            $data = $request->validate($rules, Place::messageErrors());

            if ($user->hasAnyRole(['admin', 'moderator'])) {
                DB::transaction(function () use ($place, $data, $user) {
                    $place->applyChanges($data);
                    self::recordApplied($user, 'update', $place, $data);
                });

                return response()->json([
                    'message' => 'Place updated successfully',
                    'place' => new PlaceResource($place->load('category', 'photos')),
                ], 200);
            }

            ChangeRequest::create([
                'user_id' => $user->id,
                'place_id' => $place->id,
                'action_type' => 'update',
                'payload' => $data,
            ]);

            return response()->json([
                'message' => 'Thanks! Your request has been submitted successfully',
            ], 202);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, $id)
    {
        try {
            $data = $request->validate(['reason' => 'nullable|string|max:500'], [
                'reason.string' => 'Reason must be text.',
                'reason.max' => 'Reason cannot be longer than 500 characters.',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $place = Place::find($id);
        $user = auth()->user();

        if (! $place) {
            return response()->json([
                'message' => 'Place not found',
            ], 404);
        }

        if ($user->hasAnyRole(['admin', 'moderator'])) {
            DB::transaction(function () use ($place, $user) {
                // Before deleting it, so the request keeps its name
                self::recordApplied($user, 'delete', $place, ['name' => $place->name]);
                $place->remove();
            });

            return response()->json([
                'message' => 'Place deleted successfully',
            ], 200);
        }

        $pending = ChangeRequest::where('place_id', $place->id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->where('action_type', 'delete')
            ->exists();

        if ($pending) {
            return response()->json([
                'message' => 'You already have a pending delete request for this place',
            ], 409);
        }

        ChangeRequest::create([
            'user_id' => $user->id,
            'place_id' => $place->id,
            'action_type' => 'delete',
            // The reason is shown to the moderators; the name, to the author once the place is gone
            'payload' => array_filter(['reason' => $data['reason'] ?? null, 'name' => $place->name]),
        ]);

        return response()->json([
            'message' => 'Thanks! Your delete request has been submitted successfully',
        ], 202);
    }
}
