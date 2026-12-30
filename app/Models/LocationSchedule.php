<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocationSchedule extends Model
{
    protected $fillable = ['location_id', 'day_of_week'];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
