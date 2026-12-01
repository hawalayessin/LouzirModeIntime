<?php

namespace Webkul\Notification\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\Notification\Contracts\PushSubscription;

class PushSubscriptionRepository extends Repository
{
    public function model(): string
    {
        return PushSubscription::class;
    }
}
