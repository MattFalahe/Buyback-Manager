<?php

namespace BuybackManager\Services;

use BuybackManager\Jobs\SendSellerDirectMessage;
use BuybackManager\Models\BuybackDirectMessage;
use BuybackManager\Models\BuybackSetting;
use BuybackManager\Models\BuybackWebhook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A direct message to the seller about their contract, sent by SeAT
 * Connector's Discord bot. A webhook can only post in its channel, so the
 * bot is the one way to reach a seller in private.
 *
 * Buyback Manager never reads the bot's token: it asks SeAT Connector's own
 * Discord client to make the calls, as SeAT Connector does for roles.
 *
 * Sellers need no SeAT account to sell, so most of them cannot be reached
 * this way, and that is normal. A seller SeAT Connector cannot place is
 * skipped without a row, a log line or a queued job.
 */
class SellerDirectMessages
{
    public const CLIENT_CLASS = 'Warlof\\Seat\\Connector\\Drivers\\Discord\\Driver\\DiscordClient';

    /** The client asked to send. Tests stand one in. */
    public static string $clientClass = self::CLIENT_CLASS;

    /**
     * Discord's codes for a message it will never deliver, however often it
     * is tried: a member who takes no messages from people they share a
     * server with, or who left every server the bot is in, and an account
     * Discord no longer knows.
     */
    private const REFUSAL_REASONS = [
        50007 => 'The seller does not take direct messages from this server, or no longer shares a server with the bot.',
        10013 => 'Discord no longer knows this account.',
    ];

    /** Whether SeAT Connector's Discord driver is installed and has a bot set up. */
    public static function botReady(): bool
    {
        if (! class_exists(self::$clientClass)) {
            return false;
        }

        try {
            (self::$clientClass)::getInstance();

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Queue the message for this event, when the switch, the programme and
     * the seller's Discord link all allow it. Once per contract and event,
     * so a contract seen again is never messaged twice.
     */
    public function queue(string $eventName, array $payload): void
    {
        $category = WebhookDispatcher::categoryFor($eventName);
        if ($category === null || ! in_array($category, BuybackWebhook::SELLER_CATEGORIES, true)) {
            return;
        }

        $contractId = (int) ($payload['contract_id'] ?? 0);
        $corporationId = (int) ($payload['corporation_id'] ?? 0);
        $characterId = (int) ($payload['issuer_character_id'] ?? $payload['issuer_id'] ?? 0);
        if ($contractId <= 0 || $corporationId <= 0 || $characterId <= 0) {
            return;
        }

        if (! Features::enabled(Features::SELLER_DMS)) {
            return;
        }

        $setting = BuybackSetting::where('corporation_id', $corporationId)->first();
        if (! $setting || ! $setting->dmsSellerFor($category)) {
            return;
        }

        $account = DiscordMemberResolver::discordAccountForCharacter($characterId);
        if ($account === null) {
            return;
        }

        if (BuybackDirectMessage::where('contract_id', $contractId)->where('event_name', $eventName)->exists()) {
            return;
        }

        try {
            $message = BuybackDirectMessage::create([
                'contract_id' => $contractId,
                'corporation_id' => $corporationId,
                'event_name' => $eventName,
                'character_id' => $characterId,
                'user_id' => $account['user_id'],
                'status' => BuybackDirectMessage::STATUS_PENDING,
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Another sync got here first: the unique key holds one row per
            // contract and event.
            return;
        }

        SendSellerDirectMessage::dispatch((int) $message->id, $eventName, $payload);
    }

    /**
     * Send one queued message. Throws only for a failure worth trying again,
     * and never on the last try, so a seller Discord will not reach leaves
     * its reason on the row rather than in the error log.
     */
    public function send(int $messageId, string $eventName, array $payload, bool $lastTry): void
    {
        $message = BuybackDirectMessage::find($messageId);
        if (! $message || ! in_array($message->status, [BuybackDirectMessage::STATUS_PENDING, BuybackDirectMessage::STATUS_FAILED], true)) {
            return;
        }

        // Things may have changed while it waited in the queue.
        $account = Features::enabled(Features::SELLER_DMS)
            ? DiscordMemberResolver::discordAccountForCharacter((int) $message->character_id)
            : null;
        if ($account === null) {
            $message->update([
                'status' => BuybackDirectMessage::STATUS_SKIPPED,
                'error' => 'Seller DMs were switched off, or the seller\'s Discord link went, before it was sent.',
            ]);

            return;
        }

        $attempts = (int) $message->attempts + 1;

        try {
            $client = (self::$clientClass)::getInstance();
            $channel = $client->sendCall('POST', 'users/@me/channels', ['recipient_id' => $account['discord_id']]);
            $channelId = (string) (is_array($channel) ? ($channel['id'] ?? '') : '');
            if (preg_match('/^\d{15,25}$/', $channelId) !== 1) {
                throw new \RuntimeException('Discord opened no direct message channel.');
            }

            $client->sendCall('POST', 'channels/{channel.id}/messages', ['channel.id' => $channelId] + $this->message($eventName, $payload));
        } catch (\Throwable $e) {
            [$status, $code] = self::httpError($e);
            $refusal = self::REFUSAL_REASONS[$code] ?? null;

            if ($refusal !== null || in_array($status, [403, 404], true)) {
                $message->update([
                    'status' => BuybackDirectMessage::STATUS_REFUSED,
                    'attempts' => $attempts,
                    'error' => Str::limit($refusal ?? ('Discord refused it: ' . self::reason($e)), 250),
                ]);

                return;
            }

            $message->update([
                'status' => BuybackDirectMessage::STATUS_FAILED,
                'attempts' => $attempts,
                'error' => Str::limit(self::reason($e), 250),
            ]);

            // A bad token or a message Discord rejects fails the same way
            // every time, so trying again only delays saying so.
            if ($lastTry || in_array($status, [400, 401], true)) {
                Log::warning('[Buyback Manager] Could not send the seller a direct message for contract '
                    . $message->contract_id . ': ' . self::reason($e));

                return;
            }

            throw $e;
        }

        $message->update([
            'status' => BuybackDirectMessage::STATUS_SENT,
            'attempts' => $attempts,
            'error' => null,
            'sent_at' => now(),
        ]);
    }

    /**
     * The message: what happened, the seller's own figures, what happens
     * next, and a closing line saying where it came from, since a seller may
     * not know this server runs Buyback Manager.
     */
    public function message(string $eventName, array $payload): array
    {
        $corporationId = (int) ($payload['corporation_id'] ?? 0);
        $setting = $corporationId > 0 ? BuybackSetting::where('corporation_id', $corporationId)->first() : null;
        $status = (string) ($payload['status'] ?? '');

        $fields = [[
            'name' => 'Programme',
            'value' => $this->programmeName($corporationId),
            'inline' => true,
        ]];

        if (! empty($payload['contract_id'])) {
            $fields[] = ['name' => 'Contract ID', 'value' => (string) $payload['contract_id'], 'inline' => true];
        }

        $matched = (bool) ($payload['matched'] ?? ! empty($payload['appraisal_public_id']));
        $key = $matched ? ($payload['appraisal_public_id'] ?? null) : ($payload['attempted_appraisal_key'] ?? null);
        if ($key) {
            $fields[] = ['name' => $matched ? 'Key' : 'Key in the contract', 'value' => (string) $key, 'inline' => true];
        }

        if ($matched && (float) ($payload['total_buyback_value'] ?? 0) > 0) {
            $fields[] = ['name' => 'Quoted', 'value' => self::isk((float) $payload['total_buyback_value']), 'inline' => true];
        }
        if (isset($payload['asked_price']) && $payload['asked_price'] !== null) {
            $fields[] = ['name' => 'Asked', 'value' => self::isk((float) $payload['asked_price']), 'inline' => true];
        }

        $quoteUrl = $matched && $key && $setting && self::quotePageOpen($setting)
            ? route('buyback-manager.public.appraisal', ['ticker' => $setting->public_slug, 'key' => $key])
            : null;

        $embed = [
            'title' => self::title($eventName, $status),
            'description' => self::nextStep($eventName, $status),
            'color' => self::color($eventName),
            'fields' => $fields,
            'footer' => ['text' => self::signature()],
            'timestamp' => now()->toIso8601String(),
        ];
        if ($quoteUrl !== null) {
            $embed['url'] = $quoteUrl;
        }

        return [
            'embeds' => [$embed],
            // Nothing in it should ping anyone, the seller included.
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public static function title(string $eventName, string $status = ''): string
    {
        return match ($eventName) {
            'buyback.contract.matched' => 'Your buyback contract was received',
            'buyback.contract.flagged' => 'Your buyback contract is being checked',
            'buyback.contract.unmatched' => 'Your contract\'s key matched no quote',
            'buyback.contract.completed' => 'Your buyback is complete',
            'buyback.contract.cancelled' => $status === 'rejected'
                ? 'Your buyback contract was rejected'
                : 'Your buyback contract ended without a sale',
            'buyback.contract.expired' => 'Your buyback contract expired',
            'buyback.contract.nudge' => 'Your buyback contract is still waiting',
            default => 'Your buyback contract',
        };
    }

    public static function nextStep(string $eventName, string $status = ''): string
    {
        return match ($eventName) {
            'buyback.contract.matched' => 'It matches your quote. A director accepts it in game and the ISK comes to you with the contract. Nothing more to do.',
            'buyback.contract.flagged' => 'A director is checking it before it is accepted. Nothing for you to do yet.',
            'buyback.contract.unmatched' => 'The key in the contract\'s Description matched no quote: it may be mistyped, expired, or from another programme. Check the key, or make a new quote and a new contract.',
            'buyback.contract.completed' => 'A director accepted it, and the ISK is in your wallet.',
            'buyback.contract.cancelled' => $status === 'rejected'
                ? 'A director rejected it. Ask one of them why if nobody has told you.'
                : 'It was cancelled or deleted in game. If you did not do that yourself, ask a director.',
            'buyback.contract.expired' => 'It passed its expiry date before anyone accepted it. To sell, make a fresh quote and a new contract.',
            'buyback.contract.nudge' => 'Nobody has accepted it yet. Nothing for you to do: it is still on the directors\' list.',
            default => '',
        };
    }

    /** Names the plugin, this SeAT, and the bot, so a seller knows who wrote to them. */
    public static function signature(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $site = is_string($host) && $host !== '' ? $host : 'this SeAT';

        return 'Buyback Manager on ' . $site . '. Sent through SeAT Connector\'s Discord bot.';
    }

    private static function color(string $eventName): int
    {
        return match ($eventName) {
            'buyback.contract.completed' => 0x22c55e,
            'buyback.contract.matched' => 0x6366f1,
            default => 0xeab308,
        };
    }

    private static function isk(float $value): string
    {
        return number_format($value, 2) . ' ISK';
    }

    /** The public quote page answers unless the programme hides it. */
    private static function quotePageOpen(BuybackSetting $setting): bool
    {
        return $setting->publicPageOpen()
            || $setting->publicClosedState() !== BuybackSetting::PUBLIC_CLOSED_HIDDEN;
    }

    private function programmeName(int $corporationId): string
    {
        $name = $corporationId > 0
            ? DB::table('corporation_infos')->where('corporation_id', $corporationId)->value('name')
            : null;

        return $name ?: ('Corporation #' . $corporationId);
    }

    /**
     * The HTTP status and Discord error code of a failed call, read from the
     * Guzzle response when there is one.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private static function httpError(\Throwable $e): array
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if (! method_exists($cause, 'getResponse')) {
                continue;
            }
            $response = $cause->getResponse();
            if ($response === null) {
                continue;
            }

            $body = json_decode((string) $response->getBody(), true);

            return [(int) $response->getStatusCode(), is_array($body) && isset($body['code']) ? (int) $body['code'] : null];
        }

        return [null, null];
    }

    /** Discord's own message when it gave one, never the request, which names the bot's endpoint. */
    private static function reason(\Throwable $e): string
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if (method_exists($cause, 'getResponse') && $cause->getResponse() !== null) {
                $body = json_decode((string) $cause->getResponse()->getBody(), true);
                if (is_array($body) && isset($body['message'])) {
                    return 'HTTP ' . $cause->getResponse()->getStatusCode() . ': ' . $body['message']
                        . (isset($body['code']) ? ' (code ' . $body['code'] . ')' : '');
                }

                return 'HTTP ' . $cause->getResponse()->getStatusCode();
            }
        }

        return Str::limit($e->getMessage(), 200);
    }
}
