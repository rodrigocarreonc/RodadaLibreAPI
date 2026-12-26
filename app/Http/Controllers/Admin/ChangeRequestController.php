<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RequestResource;
use App\Models\ChangeRequest;
use App\Models\Photo;
use App\Models\Place;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChangeRequestController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = ChangeRequest::with(['user', 'place']);
        $status = $request->query('status', 'pending');

        if ($status === 'reviewed') {
            // Approved and rejected, latest first: an admin sees everyone's, a moderator only their own.
            // shortcut: only the latest 50, paginate when moderators need older ones
            $query->with('reviewer')
                ->whereIn('status', ['approved', 'rejected'])
                ->unless(auth()->user()->hasRole('admin'), fn ($q) => $q->where('reviewed_by', auth()->id()))
                ->latest('updated_at')->latest('id')->limit(50);
        } else {
            // Oldest first, so the ones waiting longest come first
            $query->where('status', $status)->orderBy('created_at')->orderBy('id');
        }

        if ($request->has('action')) {
            $query->where('action_type', $request->query('action'));
        }

        return RequestResource::collection($query->get());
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
        // All or nothing: a failure halfway leaves the place unchanged and the request pending
        return DB::transaction(function () use ($id) {
            // Locked, so two moderators approving at once can't apply it twice
            $request = ChangeRequest::lockForUpdate()->findOrFail($id);

            if ($request->status !== 'pending') {
                return response()->json(['message' => 'Request already processed'], 400);
            }

            $data = $request->payload;

            if ($request->action_type === 'create') {
                $place = Place::create([...collect($data)->except('photo_ids')->toArray(), 'user_id' => $request->user_id]);
                $place->attachPhotos($data['photo_ids'] ?? []);
                // So its author can open it from their contributions
                $request->place_id = $place->id;
            } elseif ($request->action_type === 'update') {
                Place::findOrFail($request->place_id)->applyChanges($data);
            } elseif ($request->action_type === 'delete') {
                Place::findOrFail($request->place_id)->remove($request->id);
            }

            $request->update(['status' => 'approved', 'reviewed_by' => auth()->id()]);

            return response()->json([
                'message' => 'Change request approved and applied successfully',
            ], 200);
        });
    }

    /**
     * Remove the specified resource from storage.
     */
    public function reject(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            // Locked, so it can't be approved and rejected at once
            $changeRequest = ChangeRequest::lockForUpdate()->find($id);

            if (! $changeRequest) {
                return response()->json(['message' => 'Request not found'], 404);
            }

            if ($changeRequest->status !== 'pending') {
                return response()->json(['message' => 'Request already processed'], 400);
            }

            // Only the new photos: the ones an update asked to remove stay with the place
            if (isset($changeRequest->payload['photo_ids'])) {
                Photo::purge(Photo::withoutGlobalScope('approved')
                    ->whereIn('id', $changeRequest->payload['photo_ids'])
                    ->where('status', 'pending')
                    // A request made before photos had an owner may list someone else's
                    ->where(fn ($query) => $query->where('user_id', $changeRequest->user_id)->orWhereNull('user_id'))
                    ->get());
            }

            $changeRequest->update([
                'status' => 'rejected',
                'reviewed_by' => auth()->id(),
                // Shown to the request's author, so nothing when the moderator wrote nothing
                'admin_comment' => $request->input('admin_comment'),
            ]);

            return response()->json([
                'message' => 'Change request rejected successfully',
            ], 200);
        });
    }
}
