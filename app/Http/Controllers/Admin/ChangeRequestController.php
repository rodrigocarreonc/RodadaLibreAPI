<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RequestResource;
use App\Models\ChangeRequest;
use App\Models\Photo;
use App\Models\Place;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ChangeRequestController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $changeRequests = ChangeRequest::where('status', 'pending')
            ->with(['user', 'place'])
            ->orderBy('created_at', 'asc')->get();

        if ($request->has('status')) {
            $status = $request->query('status');
            $changeRequests = $changeRequests->where('status', $status)->values();
        }

        if ($request->has('action')) {
            $action = $request->query('action');
            $changeRequests = $changeRequests->where('action_type', $action)->values();
        }

        return RequestResource::collection($changeRequests);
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
    public function approve($id)
    {
        $request = ChangeRequest::findOrFail($id);

        if ($request->status !== 'pending') {
            return response()->json(['message' => 'Request already processed'], 400);
        }

        $data = $request->payload;

        if ($request->action_type === 'create') {
            $place = Place::create(collect($data)->except('photo_ids')->toArray());
            $this->syncPhotos($place->id, $data['photo_ids'] ?? []);
        } elseif ($request->action_type === 'update') {
            $place = Place::findOrFail($request->place_id);
            $place->update(collect($data)->except('photo_ids')->toArray());
            $this->syncPhotos($place->id, $data['photo_ids'] ?? []);
        } elseif ($request->action_type === 'delete') {
            $place = Place::findOrFail($request->place_id);
            $place->delete();
        }

        $request->update(['status' => 'approved']);

        return response()->json([
            'message' => 'Change request approved and applied successfully',
        ], 200);

    }

    /**
     * Remove the specified resource from storage.
     */
    public function reject(Request $request, $id)
    {
        $changeRequest = ChangeRequest::find($id);

        if (! $changeRequest) {
            return response()->json(['message' => 'Request not found'], 404);
        }

        if ($changeRequest->status !== 'pending') {
            return response()->json(['message' => 'Request already processed'], 400);
        }

        if (isset($changeRequest->payload['photo_ids'])) {
            $photos = Photo::withoutGlobalScope('approved')
                ->whereIn('id', $changeRequest->payload['photo_ids'])
                // Update requests may list photos the place already has
                ->where('status', 'pending')
                ->get();

            foreach ($photos as $photo) {
                Storage::disk('r2')->delete($photo->getRawOriginal('url_source'));
                $photo->delete();

            }
        }

        $changeRequest->update([
            'status' => 'rejected',
            'admin_comment' => $request->input('admin_comment', 'No comment provided'),
        ]);

        return response()->json([
            'message' => 'Change request rejected successfully',
        ], 200);
    }

    private function syncPhotos($placeId, $photoIds)
    {
        if (! empty($photoIds)) {
            Photo::withoutGlobalScope('approved')
                ->whereIn('id', $photoIds)
                ->update([
                    'place_id' => $placeId,
                    'status' => 'approved',
                ]);
        }
    }
}
