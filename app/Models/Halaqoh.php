<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Halaqoh extends Model
{
    protected $fillable = ['location_id', 'name', 'short_label', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /** Kode singkat untuk sel tampilan per halaqoh; dibuat dari inisial jika kosong. */
    public function getShortCodeAttribute(): string
    {
        if ($this->short_label) {
            return $this->short_label;
        }

        $words = preg_split('/[^\pL\pN]+/u', $this->name, -1, PREG_SPLIT_NO_EMPTY);
        $initials = collect($words)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->take(3)->implode('');

        return $initials !== '' ? $initials : 'H'.$this->id;
    }
}
