<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Ispgrid\Ipam\Nat\Kind;
use Ispgrid\Ipam\Nat\Ports;
use Ispgrid\Ipam\Nat\Protocol;
use Ispgrid\Ipam\Net\Address as NetAddress;
use Ispgrid\Ipam\Net\Span;
use Ispgrid\Ipam\Words;

/**
 * A NAT entry: a record of what a router does, not a setting on it.
 *
 * @phpstan-type Details array{kind: Kind, name?: string, device?: string, note?: ?string, protocol?: ?Protocol, publicPorts?: ?Ports, privatePorts?: ?Ports}
 *
 * @property int $id
 * @property int $section_id
 * @property Kind $kind
 * @property ?Protocol $protocol
 * @property ?int $private_port_first
 * @property ?int $private_port_last
 * @property ?int $public_port_first
 * @property ?int $public_port_last
 * @property string $name
 * @property string $device
 * @property ?string $note
 * @property Collection<int, NatSide> $sides
 */
class Nat extends Model
{
    /**
     * A public side with more addresses is a whole network that is translated, not a few addresses in use.
     */
    public const COUNTED = 1024;

    protected $connection = 'ipam';

    protected $fillable = [
        'section_id', 'kind', 'protocol', 'private_port_first', 'private_port_last', 'public_port_first',
        'public_port_last', 'name', 'device', 'note',
    ];

    protected $attributes = ['name' => '', 'device' => ''];

    protected function casts(): array
    {
        return [
            'section_id' => 'integer',
            'kind' => Kind::class,
            'protocol' => Protocol::class,
            'private_port_first' => 'integer',
            'private_port_last' => 'integer',
            'public_port_first' => 'integer',
            'public_port_last' => 'integer',
        ];
    }

    /**
     * @param  Details  $details
     * @param  list<Span>  $private
     * @param  list<Span>  $public
     */
    public static function add(Section $section, array $details, array $private, array $public): self
    {
        return (new self(['section_id' => $section->id]))->rewrite($details, $private, $public);
    }

    /**
     * Saves the entry with these details and addresses instead of the ones it had.
     *
     * @param  Details  $details
     * @param  list<Span>  $private
     * @param  list<Span>  $public
     */
    public function rewrite(array $details, array $private, array $public): self
    {
        $forwards = $details['kind'] === Kind::PortForward;
        $publicPorts = $forwards ? $details['publicPorts'] ?? null : null;
        $privatePorts = $forwards ? $details['privatePorts'] ?? $publicPorts : null;

        $this->fill([
            'kind' => $details['kind'],
            'name' => $details['name'] ?? '',
            'device' => $details['device'] ?? '',
            'note' => $details['note'] ?? null,
            'protocol' => $forwards ? $details['protocol'] ?? null : null,
            'public_port_first' => $publicPorts?->first,
            'public_port_last' => $publicPorts?->last,
            'private_port_first' => $privatePorts?->first,
            'private_port_last' => $privatePorts?->last,
        ])->save();

        $this->sides()->delete();

        foreach ([NatSide::PRIVATE => $private, NatSide::PUBLIC => $public] as $side => $spans) {
            foreach ($spans as $span) {
                $this->sides()->create(['side' => $side, 'family' => $span->first->family(), 'first' => $span->first, 'last' => $span->last]);
            }
        }

        return $this->load('sides');
    }

    /**
     * The entries with one of these addresses on either side.
     *
     * @return Collection<int, self>
     */
    public static function touching(Section $section, Span $what): Collection
    {
        return self::query()
            ->where('section_id', $section->id)
            ->whereHas('sides', fn (Builder $sides) => NatSide::whereTouches($sides, $what))
            ->with('sides')
            ->inOrder()
            ->get();
    }

    /**
     * The public addresses that NAT entries use: they are in use also when nobody wrote them down.
     *
     * @return list<string> their bytes
     */
    public static function publicAddresses(Section $section): array
    {
        $sides = NatSide::query()->where('side', NatSide::PUBLIC)->whereHas('nat', fn (Builder $nat) => $nat->where('section_id', $section->id))->get();
        $bytes = [];

        foreach ($sides as $side) {
            array_push($bytes, ...$side->addresses(self::COUNTED));
        }

        return $bytes;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('kind')->orderBy('name')->orderBy('id');
    }

    /**
     * @return HasMany<NatSide, $this>
     */
    public function sides(): HasMany
    {
        return $this->hasMany(NatSide::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function publicPorts(): ?Ports
    {
        return $this->public_port_first === null ? null : Ports::between($this->public_port_first, (int) $this->public_port_last);
    }

    public function privatePorts(): ?Ports
    {
        return $this->private_port_first === null ? null : Ports::between($this->private_port_first, (int) $this->private_port_last);
    }

    /**
     * @param  string  $side  NatSide::PRIVATE or NatSide::PUBLIC
     * @return list<Span>
     */
    public function spans(string $side): array
    {
        return array_values($this->sides->where('side', $side)->map(fn (NatSide $one): Span => $one->span())->all());
    }

    /**
     * "100.64.0.0/22, 100.64.8.0/22"
     */
    public function addresses(string $side): string
    {
        return implode(', ', array_map(Words::span(...), $this->spans($side)));
    }

    /**
     * One side in full: "203.0.113.67, TCP port 8443".
     */
    public function text(string $side): string
    {
        $addresses = $this->addresses($side);

        return match (true) {
            $this->kind !== Kind::PortForward => $addresses,
            $side === NatSide::PRIVATE => __(':address, port :port', ['address' => $addresses, 'port' => (string) $this->privatePorts()?->label()]),
            default => __(':address, :protocol port :port', ['address' => $addresses, 'protocol' => (string) $this->protocol?->label(), 'port' => (string) $this->publicPorts()?->label()]),
        };
    }

    /**
     * Where this address leads to: "NAT, one to one: 10.10.0.5". Null when the entry does not name it.
     */
    public function seenFrom(NetAddress $address): ?string
    {
        $other = match (true) {
            array_any($this->spans(NatSide::PUBLIC), fn (Span $span): bool => $span->contains($address)) => NatSide::PRIVATE,
            array_any($this->spans(NatSide::PRIVATE), fn (Span $span): bool => $span->contains($address)) => NatSide::PUBLIC,
            default => null,
        };

        if ($other === null) {
            return null;
        }

        $text = ['other' => $this->addresses($other)];

        return match ($this->kind) {
            Kind::OneToOne => __('NAT, one to one: :other', $text),
            Kind::ManyBehindOne => __('NAT, many behind one: :other', $text),
            Kind::PortForward => __('NAT, port :port: :other', $text + ['port' => (string) $this->publicPorts()?->label()]),
        };
    }

    /**
     * Its name, or what it does when it has none.
     */
    public function title(): string
    {
        return $this->name === '' ? "{$this->addresses(NatSide::PRIVATE)} → {$this->addresses(NatSide::PUBLIC)}" : $this->name;
    }

    /**
     * Its fields for the history, named as the form names them.
     *
     * @return array<string, ?string>
     */
    public function details(): array
    {
        $spans = fn (string $side): string => implode(', ', array_map(strval(...), $this->spans($side)));

        return [
            'Name' => $this->name,
            'Kind' => $this->kind->name(),
            'Private side' => $spans(NatSide::PRIVATE),
            'Public side' => $spans(NatSide::PUBLIC),
            'Protocol' => $this->protocol?->name(),
            'Public port' => $this->publicPorts()?->__toString(),
            'Private port' => $this->privatePorts()?->__toString(),
            'Router' => $this->device,
            'Note' => $this->note,
        ];
    }
}
