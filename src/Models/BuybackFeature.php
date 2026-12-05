<?php

namespace BuybackManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A master switch an admin set on the Features tab. A feature with no row
 * keeps its default, which Features holds.
 */
class BuybackFeature extends Model
{
    protected $table = 'buyback_manager_features';

    protected $fillable = [
        'feature',
        'enabled',
        'updated_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'updated_by' => 'integer',
    ];
}
