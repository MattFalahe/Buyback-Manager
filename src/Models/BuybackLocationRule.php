<?php

namespace BuybackManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One entry in a corp's buyback location allow-list. See the
 * create_buyback_manager_location_rules migration for semantics, and
 * add_structure_owner_to_buyback_manager_location_rules for owners.
 */
class BuybackLocationRule extends Model
{
    protected $table = 'buyback_manager_location_rules';

    public const TYPE_REGION = 'region';
    public const TYPE_CONSTELLATION = 'constellation';
    public const TYPE_SYSTEM = 'system';
    public const TYPE_STATION = 'station';
    public const TYPE_STRUCTURE = 'structure';
    public const TYPE_ANYWHERE = 'anywhere';

    public const ALL_TYPES = [
        self::TYPE_REGION,
        self::TYPE_CONSTELLATION,
        self::TYPE_SYSTEM,
        self::TYPE_STATION,
        self::TYPE_STRUCTURE,
        self::TYPE_ANYWHERE,
    ];

    /** The types an owner narrows. A station or structure is already one place. */
    public const OWNER_TYPES = [
        self::TYPE_REGION,
        self::TYPE_CONSTELLATION,
        self::TYPE_SYSTEM,
        self::TYPE_ANYWHERE,
    ];

    protected $fillable = [
        'setting_id',
        'location_type',
        'location_id',
        'owner_corporation_id',
        'owner_name',
        'location_name',
        'haul_fee_per_m3',
    ];

    protected $casts = [
        'setting_id' => 'integer',
        'location_id' => 'integer',
        'owner_corporation_id' => 'integer',
        'haul_fee_per_m3' => 'decimal:2',
    ];

    public function setting()
    {
        return $this->belongsTo(BuybackSetting::class, 'setting_id');
    }

    public function hasOwner(): bool
    {
        return (int) $this->owner_corporation_id > 0;
    }

    /**
     * How sellers and directors read the rule: "Jita (system)",
     * "Mercurialis Inc. structures in 3AE-CP (system)" or
     * "any Mercurialis Inc. structure".
     */
    public function label(): string
    {
        $owner = $this->owner_name ?: ('corporation #' . $this->owner_corporation_id);

        if ($this->location_type === self::TYPE_ANYWHERE) {
            return 'any ' . $owner . ' structure';
        }

        $place = ($this->location_name ?: ('#' . $this->location_id)) . ' (' . $this->location_type . ')';

        return $this->hasOwner() ? $owner . ' structures in ' . $place : $place;
    }
}
