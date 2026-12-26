<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChangeRequest extends Model
{
    protected $table = 'change_requests';

    protected $fillable = ['action_type', 'payload', 'status', 'admin_comment', 'user_id', 'reviewed_by', 'place_id'];

    protected $casts = [
        'payload' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Who approved or rejected it. */
    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
