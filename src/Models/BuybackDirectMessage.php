<?php

namespace BuybackManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One direct message to a seller, tried through SeAT Connector's Discord
 * bot. The unique (contract_id, event_name) key means a contract seen
 * again on a later sync is never messaged twice for the same event.
 *
 * Only sellers SeAT Connector links to Discord get a row: a seller it
 * cannot place is never messaged, so nothing is recorded for them.
 * Pruned with the webhook log, after 30 days.
 */
class BuybackDirectMessage extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    /** Discord refused it for good, such as a member who takes no DMs from the server. */
    public const STATUS_REFUSED = 'refused';
    public const STATUS_FAILED = 'failed';
    /** Not sent: the switch went off, or the seller's Discord link went, while it waited in the queue. */
    public const STATUS_SKIPPED = 'skipped';

    protected $table = 'buyback_manager_direct_messages';

    protected $fillable = [
        'contract_id',
        'corporation_id',
        'event_name',
        'character_id',
        'user_id',
        'status',
        'attempts',
        'error',
        'sent_at',
    ];

    protected $casts = [
        'contract_id' => 'integer',
        'corporation_id' => 'integer',
        'character_id' => 'integer',
        'user_id' => 'integer',
        'attempts' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function setting(): BelongsTo
    {
        return $this->belongsTo(BuybackSetting::class, 'corporation_id', 'corporation_id');
    }
}
