<?php

namespace Platform\Webshop\Tests\Support;

use Platform\Webshop\Models\Order;
use Platform\Webshop\Services\OrderMailer;

class CountingMailer extends OrderMailer
{
    public array $sent = [];

    public function confirmation(Order $order): string
    {
        $this->sent[] = $order->number;

        return parent::confirmation($order);
    }
}
