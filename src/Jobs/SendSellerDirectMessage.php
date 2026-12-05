<?php

namespace BuybackManager\Jobs;

use BuybackManager\Services\SellerDirectMessages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sends one direct message to a seller through SeAT Connector's Discord
 * bot. Queued so a sync never waits on Discord.
 */
class SendSellerDirectMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * SeAT Connector's rate limiter sleeps until Discord's window resets,
     * which can run past ten seconds for each of the two calls.
     */
    public int $timeout = 90;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [60, 300];

    public int $messageId;

    public string $eventName;

    public array $payload;

    public function __construct(int $messageId, string $eventName, array $payload)
    {
        $this->messageId = $messageId;
        $this->eventName = $eventName;
        $this->payload = $payload;
    }

    public function handle(SellerDirectMessages $messages): void
    {
        $messages->send($this->messageId, $this->eventName, $this->payload, $this->attempts() >= $this->tries);
    }
}
