<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
class BaleLinkToken extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['token_hash'];
    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    public function connectable(): MorphTo { return $this->morphTo(); }
}
