<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Ispgrid\Ipam\Net\Address as NetAddress;

/**
 * A recorded address. Which block it is in follows from its number, so no block is stored with it.
 *
 * @property int $id
 * @property int $section_id
 * @property int $family
 * @property NetAddress $address
 * @property AddressState $state
 * @property string $hostname
 * @property string $device
 * @property ?string $note
 */
class Address extends Model
{
    protected $connection = 'ipam';

    protected $fillable = ['state', 'hostname', 'device', 'note'];

    protected function casts(): array
    {
        return [
            'section_id' => 'integer',
            'family' => 'integer',
            'address' => AddressBytes::class,
            'state' => AddressState::class,
        ];
    }

    /**
     * @param  array{state: AddressState, hostname?: string, device?: string, note?: ?string}  $details
     */
    public static function add(Section $section, NetAddress $number, array $details): self
    {
        $address = new self($details);
        $address->forceFill(['section_id' => $section->id, 'family' => $number->family(), 'address' => $number])->save();

        return $address;
    }

    /**
     * Its fields for the history, named as the form names them.
     *
     * @return array<string, ?string>
     */
    public function details(): array
    {
        return [
            'Status' => ucfirst($this->state->value),
            'Name' => $this->hostname,
            'Device' => $this->device,
            'Note' => $this->note,
        ];
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
