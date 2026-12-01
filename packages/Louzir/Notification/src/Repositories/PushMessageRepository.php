<?php

namespace Webkul\Notification\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\Notification\Contracts\PushMessage;

class PushMessageRepository extends Repository
{
    public function model(): string
    {
        return PushMessage::class;
    }
}
