<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Ispgrid\Ipam\Net\Address as NetAddress;
use Ispgrid\Ipam\Net\Block as NetBlock;

/**
 * A recorded block of addresses. Its network never changes after it was added.
 *
 * @property int $id
 * @property int $section_id
 * @property int $family
 * @property NetAddress $first
 * @property NetAddress $last
 * @property int $prefix
 * @property string $name
 * @property ?int $vlan_id
 * @property string $device
 * @property bool $every_address
 * @property bool $whole
 * @property ?string $note
 */
class Block extends Model
{
    protected $connection = 'ipam';

    protected $fillable = ['name', 'vlan_id', 'device', 'every_address', 'whole', 'note'];

    protected function casts(): array
    {
        return [
            'section_id' => 'integer',
            'family' => 'integer',
            'first' => AddressBytes::class,
            'last' => AddressBytes::class,
            'prefix' => 'integer',
            'vlan_id' => 'integer',
            'every_address' => 'boolean',
            'whole' => 'boolean',
        ];
    }

    /**
     * @param  array{name?: string, vlan_id?: ?int, device?: string, every_address?: bool, whole?: bool, note?: ?string}  $details
     */
    public static function add(Section $section, NetBlock $network, array $details): self
    {
        $block = new self($details);
        $block->forceFill([
            'section_id' => $section->id,
            'family' => $network->first->family(),
            'first' => $network->first,
            'last' => $network->last,
            'prefix' => $network->prefix,
        ])->save();

        return $block;
    }

    public function network(): NetBlock
    {
        return NetBlock::around($this->first, $this->prefix);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return BelongsTo<Vlan, $this>
     */
    public function vlan(): BelongsTo
    {
        return $this->belongsTo(Vlan::class);
    }
}
