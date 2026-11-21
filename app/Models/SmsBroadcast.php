<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsBroadcast extends Model
{
    protected $table = 'sms_broadcasts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'scheduled_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class);
    }
}
