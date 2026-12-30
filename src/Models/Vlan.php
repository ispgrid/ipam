<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A VLAN. The same number may exist in several places (a POP, a switch), once in each.
 *
 * @property int $id
 * @property int $number
 * @property string $place
 * @property string $name
 * @property ?string $note
 */
class Vlan extends Model
{
    protected $connection = 'ipam';

    protected $fillable = ['number', 'place', 'name', 'note'];

    protected function casts(): array
    {
        return ['number' => 'integer'];
    }

    /**
     * @return HasMany<Block, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class);
    }
}
