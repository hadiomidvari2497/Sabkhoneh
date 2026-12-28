<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
class BaleConnection extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['chat_id'];
    protected $casts = ['connected_at' => 'datetime'];
    public function connectable(): MorphTo { return $this->morphTo(); }
}
