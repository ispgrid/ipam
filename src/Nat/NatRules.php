<?php

namespace Ispgrid\Ipam\Nat;

use Illuminate\Database\Eloquent\Builder;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\NatSide;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Net\Span;

/**
 * What a NAT entry must keep to, for the form and for the import.
 */
final class NatRules
{
    /**
     * @param  list<Span>  $private
     * @param  list<Span>  $public
     * @param  ?int  $ignore  the entry that is changed
     * @return array<string, string> what is wrong, by the field of the form: private, public, protocol, publicPorts
     */
    public static function errors(Section $section, Kind $kind, array $private, array $public, ?Protocol $protocol = null, ?Ports $ports = null, ?int $ignore = null): array
    {
        $errors = array_filter([
            'private' => $private === [] ? __('Write at least one address.') : null,
            'public' => $public === [] ? __('Write at least one address.') : null,
        ]);

        if ($errors !== []) {
            return $errors;
        }

        return array_filter(match ($kind) {
            Kind::OneToOne => ['public' => self::differentSizes($private, $public)],
            Kind::ManyBehindOne => [],
            Kind::PortForward => [
                'protocol' => $protocol === null ? __('Choose a protocol.') : null,
                'publicPorts' => match (true) {
                    $ports === null => self::portMessage(),
                    $protocol === null => null,
                    default => self::alreadyForwarded($section, $public, $protocol, $ports, $ignore),
                },
            ],
        });
    }

    public static function portMessage(): string
    {
        return __('A port is a number from 1 to 65535, or a range such as 8000-8010.');
    }

    /**
     * @param  list<Span>  $private
     * @param  list<Span>  $public
     */
    private static function differentSizes(array $private, array $public): ?string
    {
        $counts = fn (array $spans): array => array_map(fn (Span $span): ?int => $span->count(), $spans);
        [$inside, $outside] = [$counts($private), $counts($public)];

        // An IPv6 block can hold more addresses than PHP can count, so there the sizes are compared.
        if (in_array(null, [...$inside, ...$outside], true)) {
            return self::prefixes($private) === self::prefixes($public) ? null : __('One to one needs blocks of the same size on both sides.');
        }

        return array_sum($inside) === array_sum($outside) ? null : __('One to one needs the same number of addresses on both sides: :private and :public.', [
            'private' => number_format(array_sum($inside)),
            'public' => number_format(array_sum($outside)),
        ]);
    }

    /**
     * @param  list<Span>  $spans
     * @return list<?int>
     */
    private static function prefixes(array $spans): array
    {
        $prefixes = array_map(fn (Span $span): ?int => $span->block()?->prefix, $spans);
        sort($prefixes);

        return $prefixes;
    }

    /**
     * @param  list<Span>  $public
     */
    private static function alreadyForwarded(Section $section, array $public, Protocol $protocol, Ports $ports, ?int $ignore): ?string
    {
        $entries = Nat::query()
            ->where('section_id', $section->id)
            ->where('kind', Kind::PortForward)
            ->where('public_port_first', '<=', $ports->last)
            ->where('public_port_last', '>=', $ports->first)
            ->when($ignore !== null, fn (Builder $query) => $query->whereKeyNot($ignore))
            ->whereHas('sides', fn (Builder $sides) => $sides->where('side', NatSide::PUBLIC)->where(function (Builder $any) use ($public): void {
                foreach ($public as $span) {
                    $any->orWhere(fn (Builder $one) => NatSide::whereTouches($one, $span));
                }
            }))
            ->with('sides')
            ->orderBy('id')
            ->get();

        $entry = $entries->first(fn (Nat $entry): bool => $entry->protocol?->overlaps($protocol) ?? false);

        if ($entry === null) {
            return null;
        }

        $text = ['port' => max($ports->first, $entry->public_port_first), 'address' => (string) self::shared($public, $entry->spans(NatSide::PUBLIC))];

        return $entry->name === ''
            ? __('Port :port of :address is already forwarded to :private.', $text + ['private' => $entry->addresses(NatSide::PRIVATE)])
            : __('Port :port of :address is already forwarded: :name.', $text + ['name' => $entry->name]);
    }

    /**
     * The first address that both have.
     *
     * @param  list<Span>  $some
     * @param  list<Span>  $others
     */
    private static function shared(array $some, array $others): ?string
    {
        foreach ($some as $one) {
            foreach ($others as $other) {
                if ($one->touches($other)) {
                    return (string) ($one->first->compare($other->first) > 0 ? $one->first : $other->first);
                }
            }
        }

        return null;
    }
}
