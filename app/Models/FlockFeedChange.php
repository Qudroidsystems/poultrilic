<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** From this date the flock is fed this feed. */
class FlockFeedChange extends Model
{
    protected $fillable = ['flock_id', 'feed_type_id', 'from_date', 'notes', 'created_by'];

    protected $casts = ['from_date' => 'date'];

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function feedType()
    {
        return $this->belongsTo(FeedType::class);
    }
}
