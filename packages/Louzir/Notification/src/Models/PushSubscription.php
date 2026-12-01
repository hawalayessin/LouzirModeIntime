<?php

namespace Webkul\Notification\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Notification\Contracts\PushSubscription as PushSubscriptionContract;

class PushSubscription extends Model implements PushSubscriptionContract
{
    protected $fillable = ['endpoint_hash', 'endpoint', 'p256dh', 'auth', 'channel_id', 'customer_id', 'locale', 'offers'];

    protected $casts = ['offers' => 'boolean'];

    /** The endpoint lets anyone holding the keys reach the device. */
    protected $hidden = ['endpoint', 'p256dh', 'auth'];
}
