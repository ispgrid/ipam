<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    /**
     * Only sides that share an address with these.
     *
     * @param  Builder<self>  $sides
     * @return Builder<self>
     */
    public static function whereTouches(Builder $sides, Span $what): Builder
    {
        return $sides->where('family', $what->first->family())->where('first', '<=', $what->last->bytes)->where('last', '>=', $what->first->bytes);
    }

    /**
     * @return BelongsTo<Nat, $this>
     */
    public function nat(): BelongsTo
    {
        return $this->belongsTo(Nat::class);
    }

    /**
     * Every address of this side, or none when there are more than this.
     *
     * @return list<string> their bytes
     */
    public function addresses(int $most): array
    {
        $count = $this->span()->count();

        if ($count === null || $count > $most) {
            return [];
        }

        $bytes = [];

        for ($address = $this->first; $address !== null && count($bytes) < $count; $address = $address->next()) {
            $bytes[] = $address->bytes;
        }

        return $bytes;
    }

    public function span(): Span
    {
        return Span::between($this->first, $this->last);
    }
}
