<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Vendor extends Model
{
    use LogsActivity;

    protected $fillable = [
        'vend_id',
        'name',
        'email',
        'mobile_number',
        'address',
        'shipping_address',
        'pincode',
        'location',
        'state',
        'state_code',
        'alternate_mobile',
        'date',
        'time',
        'supply_of_goods',
        'gst_number',
        'is_gst_registered',
        'opening_balance',
        'is_active',
    ];

    protected $casts = [
        'date' => 'date',
        'is_active' => 'boolean',
        'is_gst_registered' => 'boolean',
        'opening_balance' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($vendor) {
            $lastVendor = static::orderBy('id', 'desc')->first();
            $nextId = $lastVendor ? $lastVendor->id + 1 : 1;
            $vendor->vend_id = 'VEND' . str_pad($nextId, 4, '0', STR_PAD_LEFT);

            if (!$vendor->date) {
                $vendor->date = Carbon::now()->toDateString();
            }
            if (!$vendor->time) {
                $vendor->time = Carbon::now()->toTimeString();
            }
        });
    }
}
