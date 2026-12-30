<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Model;
use Ispgrid\Ipam\Net\Address as NetAddress;
use Ispgrid\Ipam\Net\Span;

/**
 * Addresses on one side of a NAT entry: one address, a block or a first-to-last range.
 *
 * @property int $id
 * @property int $nat_id
 * @property string $side
 * @property int $family
 * @property NetAddress $first
 * @property NetAddress $last
 */
class NatSide extends Model
{
    public const PRIVATE = 'private';

    public const PUBLIC = 'public';

    protected $connection = 'ipam';

    protected $fillable = ['side', 'family', 'first', 'last'];

    protected function casts(): array
    {
        return [
            'nat_id' => 'integer',
            'family' => 'integer',
            'first' => AddressBytes::class,
            'last' => AddressBytes::class,
        ];
    }

    public function span(): Span
    {
        return Span::between($this->first, $this->last);
    }
}
