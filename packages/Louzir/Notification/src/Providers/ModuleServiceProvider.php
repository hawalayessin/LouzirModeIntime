<?php

namespace Webkul\Notification\Providers;

use Webkul\Core\Providers\CoreModuleServiceProvider;
use Webkul\Notification\Models\Notification;
use Webkul\Notification\Models\PushMessage;
use Webkul\Notification\Models\PushSubscription;

class ModuleServiceProvider extends CoreModuleServiceProvider
{
    /**
     * Models.
     *
     * @var array
     */
    protected $models = [
        Notification::class,
        PushMessage::class,
        PushSubscription::class,
    ];
}
