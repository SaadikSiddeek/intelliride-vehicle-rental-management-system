<?php

namespace App\Jobs;

use App\Services\CustomerCommunications;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverCustomerCommunication implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 90;
    public array $backoff = [60,300,900];

    public function __construct(public string $communicationId,public bool $accessOnly=false)
    {
        $this->onQueue('communications');
    }

    public function handle(CustomerCommunications $service): void
    {
        $service->deliver($this->communicationId,$this->accessOnly);
    }
}
