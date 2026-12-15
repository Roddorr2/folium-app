<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Manifestation extends Model
{
    protected $fillable = ['expression_id', 'isbn', 'publisher', 'publication_year', 'format'];

    public function expression(): BelongsTo
    {
        return $this->belongsTo(Expression::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
