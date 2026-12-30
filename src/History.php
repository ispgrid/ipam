<?php

namespace Ispgrid\Ipam;

use App\Models\AppSetting;
use App\Models\User;
use App\Support\ActivityFormatter;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Ispgrid\Ipam\Models\Section;
use Spatie\Activitylog\Models\Activity;

/**
 * What changed in IPAM, kept in ISPGrid's Activity log (log name "ipam"). An entry holds plain text only, never a
 * link to one of the add-on's records: the Activity log page would stop working once the add-on is removed.
 *
 * Fields are named as the forms name them in English, so both this add-on's pages and the Activity log translate them.
 */
final class History
{
    public const EVENTS = [
        'section-added', 'section-changed', 'section-deleted',
        'block-added', 'block-changed', 'block-deleted',
        'address-added', 'address-changed', 'address-deleted',
        'vlan-added', 'vlan-changed', 'vlan-deleted',
        'nat-added', 'nat-changed', 'nat-deleted',
        'imported',
    ];

    private const LOG = 'ipam';

    /**
     * The order in which the fields of an entry are shown. The database keeps them in an order of its own.
     */
    private const FIELDS = [
        'Name', 'Kind', 'Number', 'Place', 'Status', 'VLAN', 'Router or device', 'Device', 'Private side', 'Public side',
        'Protocol', 'Public port', 'Private port', 'Router', 'Every address can be used', 'Used as a whole', "ISPGrid's ranges", 'Sections', 'VLANs', 'Blocks', 'Addresses',
        'NAT entries',
    ];

    /**
     * Writes one entry, or none when no field changed.
     *
     * @param  string  $event  one of EVENTS
     * @param  string  $name  what it is about, as staff know it: 192.0.2.0/24
     * @param  array<string, scalar|null>  $old  field => value before, empty for something new
     * @param  array<string, scalar|null>  $new  field => value now, empty for something deleted
     * @param  array{section?: int, block?: string, address?: string, nat?: int, imported?: bool}  $about  where the entry is shown, see for()
     */
    public static function record(string $event, string $name, array $old, array $new, array $about): void
    {
        if (! in_array($event, self::EVENTS, true)) {
            throw new InvalidArgumentException("Not an IPAM event: {$event}.");
        }

        $changed = array_filter(
            array_keys($old + $new),
            fn (string $field): bool => (string) ($old[$field] ?? '') !== (string) ($new[$field] ?? ''),
        );

        if ($changed === []) {
            return;
        }

        $only = fn (array $values): array => array_filter(
            array_intersect_key($values, array_flip($changed)),
            fn (mixed $value): bool => (string) $value !== '',
        );

        $name .= self::sectionSuffix($event, $about['section'] ?? null);

        activity(self::LOG)
            ->event("ipam-{$event}")
            ->withChanges(['old' => $only($old), 'attributes' => [self::kind($event) => $name] + $only($new)])
            ->withProperties([...$about, 'item' => $name])
            ->log("{$event} {$name}");
    }

    /**
     * The entries about a block (also those of the addresses in it), one address, one NAT entry or the imports, newest
     * first.
     *
     * @param  array{section?: int, block?: string, address?: string, nat?: int, imported?: bool}  $about
     * @return Collection<int, array{when: string, who: string, what: string, item: string, details: string, changes: list<array{field: string, old: ?string, new: ?string}>}>
     */
    public static function for(array $about, int $limit = 20): Collection
    {
        $query = Activity::query()->where('log_name', self::LOG);

        foreach ($about as $key => $value) {
            $query->where("properties->{$key}", $value);
        }

        // The Activity log outlives the add-on's data (--delete-data), and a new database counts from 1 again.
        if (($start = Section::query()->find($about['section'] ?? null)?->created_at) !== null) {
            $query->where('created_at', '>=', $start);
        }

        $format = AppSetting::valueOf('date_format', 'd/m/Y').' H:i';

        return $query
            ->with(['causer' => fn (MorphTo $causer) => $causer->constrain([User::class => fn ($query) => $query->withTrashed()])])
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Activity $entry): array => [
                'when' => (string) $entry->created_at?->format($format),
                'who' => $entry->causer instanceof User ? $entry->causer->name : __('System'),
                'what' => self::label(substr((string) $entry->event, strlen('ipam-'))),
                'item' => (string) $entry->getProperty('item'),
                'details' => implode(', ', array_map(self::inWords(...), self::changes($entry))),
                'changes' => self::changes($entry),
            ]);
    }

    /**
     * "Name: Server → Servers", or only the value when there was none before.
     *
     * @param  array{field: string, old: ?string, new: ?string}  $change
     */
    private static function inWords(array $change): string
    {
        return "{$change['field']}: ".match (null) {
            $change['old'] => $change['new'],
            $change['new'] => "{$change['old']} → ".__('None'),
            default => "{$change['old']} → {$change['new']}",
        };
    }

    public static function registerLabels(): void
    {
        foreach (self::EVENTS as $event) {
            ActivityFormatter::addEventLabel("ipam-{$event}", fn (): string => self::label($event));
        }
    }

    /**
     * The same block may be in two sections, so with more than one section the name says which: "10.0.0.0/24 (POP B)".
     */
    private static function sectionSuffix(string $event, ?int $section): string
    {
        if ($section === null || str_starts_with($event, 'section-')) {
            return '';
        }

        $names = Section::query()->pluck('name', 'id');

        return $names->count() > 1 && $names->has($section) ? " ({$names[$section]})" : '';
    }

    /**
     * @return list<array{field: string, old: ?string, new: ?string}>
     */
    private static function changes(Activity $entry): array
    {
        $old = (array) ($entry->attribute_changes['old'] ?? []);
        $new = (array) ($entry->attribute_changes['attributes'] ?? []);
        unset($new[self::kind(substr((string) $entry->event, strlen('ipam-')))]);

        $fields = array_keys($old + $new);
        $place = fn (string $field): int => array_search($field, self::FIELDS, true) ?: ($field === self::FIELDS[0] ? 0 : count(self::FIELDS));
        usort($fields, fn (string $a, string $b): int => $place($a) <=> $place($b));

        return array_map(fn (string $field): array => [
            'field' => __($field),
            'old' => self::value($field, $old[$field] ?? null),
            'new' => self::value($field, $new[$field] ?? null),
        ], $fields);
    }

    /**
     * A ticked box is kept as "Yes" and a state as "Used", so both can be read in any language.
     */
    private static function value(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value === 'Yes', in_array($field, ['Status', 'Kind', 'Protocol'], true) => __((string) $value),
            default => (string) $value,
        };
    }

    /**
     * The field that names what an entry is about.
     */
    private static function kind(string $event): string
    {
        return match (strstr($event, '-', true)) {
            'section' => 'Section',
            'block' => 'Block',
            'address' => 'Address',
            'vlan' => 'VLAN',
            'nat' => 'NAT',
            default => 'From',
        };
    }

    private static function label(string $event): string
    {
        return match ($event) {
            'section-added' => __('IPAM section added'),
            'section-changed' => __('IPAM section changed'),
            'section-deleted' => __('IPAM section deleted'),
            'block-added' => __('IPAM block added'),
            'block-changed' => __('IPAM block changed'),
            'block-deleted' => __('IPAM block deleted'),
            'address-added' => __('IPAM address added'),
            'address-changed' => __('IPAM address changed'),
            'address-deleted' => __('IPAM address deleted'),
            'vlan-added' => __('IPAM VLAN added'),
            'vlan-changed' => __('IPAM VLAN changed'),
            'vlan-deleted' => __('IPAM VLAN deleted'),
            'nat-added' => __('IPAM NAT entry added'),
            'nat-changed' => __('IPAM NAT entry changed'),
            'nat-deleted' => __('IPAM NAT entry deleted'),
            'imported' => __('IPAM data brought over'),
            default => $event,
        };
    }
}
