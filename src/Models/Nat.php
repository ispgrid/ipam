<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A NAT entry: a record of what a router does, not a setting on it.
 *
 * @property int $id
 * @property int $section_id
 * @property string $kind
 * @property ?string $protocol
 * @property ?int $private_port_first
 * @property ?int $private_port_last
 * @property ?int $public_port_first
 * @property ?int $public_port_last
 * @property string $name
 * @property string $device
 * @property ?string $note
 */
class Nat extends Model
{
    protected $connection = 'ipam';

    protected $fillable = [
        'section_id', 'kind', 'protocol', 'private_port_first', 'private_port_last', 'public_port_first',
        'public_port_last', 'name', 'device', 'note',
    ];

    protected function casts(): array
    {
        return [
            'section_id' => 'integer',
            'private_port_first' => 'integer',
            'private_port_last' => 'integer',
            'public_port_first' => 'integer',
            'public_port_last' => 'integer',
        ];
    }

    /**
     * @return HasMany<NatSide, $this>
     */
    public function sides(): HasMany
    {
        return $this->hasMany(NatSide::class);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
