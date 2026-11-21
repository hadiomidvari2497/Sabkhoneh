<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertyRequest extends Model
{
    protected $fillable = [
        'user_id', 'request_type', 'property_type', 'province', 'city', 'neighborhood',
        'min_budget', 'max_budget', 'min_area', 'max_area', 'bedrooms', 'description',
        'status', 'expires_at',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'min_budget' => 'integer', 'max_budget' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(PropertyRequestOffer::class)->latest();
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function typeLabel(): string
    {
        return $this->request_type === 'rent' ? 'اجاره' : 'خرید';
    }
}
