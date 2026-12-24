<?php

namespace App\Http\Controllers;

use App\Http\Resources\ContributionResource;
use App\Models\ChangeRequest;

class ContributionController extends Controller
{
    /** The user's own requests, newest first, with how they ended. */
    public function index()
    {
        // shortcut: only the latest 100, paginate when users get that many
        $requests = ChangeRequest::where('user_id', auth()->id())
            ->with('place.category')
            ->latest()
            ->latest('id')
            ->limit(100)
            ->get();

        return ContributionResource::collection($requests);
    }
}
