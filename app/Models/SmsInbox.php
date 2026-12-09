<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsInbox extends Model
{
    protected $table = 'sms_inbox';

    protected $guarded = ['id'];

    protected $casts = ['received_at' => 'datetime'];

    public function device()
    {
        return $this->belongsTo(SmsDevice::class, 'sms_device_id');
    }
}
