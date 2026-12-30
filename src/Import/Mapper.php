<?php

namespace Ispgrid\Ipam\Import;

use App\Support\Addons\IpInventoryRange;
use Illuminate\Support\Str;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Address as AddressRecord;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Block as BlockRecord;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\NatSide;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Ispgrid\Ipam\Nat\Kind;
use Ispgrid\Ipam\Nat\NatRules;
use Ispgrid\Ipam\Nat\Ports;
use Ispgrid\Ipam\Nat\Protocol;
use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;

/**
 * Turns what phpIPAM gave into a plan: what is new here, what is here already, and what staff should look at. It reads
 * the database and saves nothing.
 *
 * @phpstan-import-type Read from PhpIpam
 *
 * @phpstan-type Row array<string, mixed>
 * @phpstan-type End list<array{section: string, span: Span}>
 */
final class Mapper
{
    private const MOST_NOTE = 2000;

    /**
     * The states that every phpIPAM has, by their number. Its own ones come after them.
     */
    private const STATES = ['1' => 'Offline', '2' => 'Used', '3' => 'Reserved', '4' => 'DHCP'];

    /**
     * @var array{sections: list<string>, vlans: list<Row>, blocks: list<Row>, addresses: list<Row>, nats: list<Row>}
     */
    private array $add;

    /**
     * @var array<string, int>
     */
    private array $present;

    /**
     * @var list<array{what: string, why: string}>
     */
    private array $look;

    /**
     * What is in the database, and what phpIPAM gave so far: kind => key => true.
     *
     * @var array<string, array<string, true>>
     */
    private array $here;

    /**
     * @var array<string, array<string, true>>
     */
    private array $seen;

    /**
     * The sections in the database by the key of their name.
     *
     * @var array<string, Section>
     */
    private array $sections;

    /**
     * The section that the blocks of a phpIPAM section go to: "1", or "1/4" for its VRF 4.
     *
     * @var array<string, string>
     */
    private array $names;

    /**
     * @var array<int, string>
     */
    private array $devices;

    /**
     * @var array<int, array{number: int, place: string}>
     */
    private array $vlans;

    /**
     * The section of each phpIPAM block.
     *
     * @var array<int, string>
     */
    private array $homes;

    /**
     * The numbers of the addresses that NAT entries point to. The others are not kept.
     *
     * @var array<int, true>
     */
    private array $inNat;

    /**
     * What a NAT entry of phpIPAM can point to, by its two words for them and the number.
     *
     * @var array{subnets: array<int, array{section: string, span: Span}>, ipaddresses: array<int, array{section: string, span: Span}>}
     */
    private array $ends;

    /**
     * @var list<array{section: string, name: string, public: list<Span>, ports: Ports}>
     */
    private array $forwards;

    /**
     * @var list<Span>
     */
    private array $ranges;

    public function __construct(private readonly IspgridRanges $ispgrid) {}

    /**
     * @param  Read  $read
     */
    public function plan(array $read): ImportPlan
    {
        $this->start();
        $this->devices = array_map(fn (string $name): string => $this->fitted($name, 100)[0], $this->byId($read['devices'], 'hostname'));

        foreach ($read['missing'] as $part) {
            $this->look($part, __('This phpIPAM does not give it. Not copied.'));
        }

        $this->vlans($read['vlans'], $this->byId($read['places'], 'name'));
        $this->sections($read['sections'], $read['blocks'], $this->byId($read['vrfs'], 'name'));
        array_walk($read['blocks'], $this->block(...));
        $states = array_replace(self::STATES, $this->byId($read['states'], 'type'));

        foreach ($read['nats'] as $row) {
            $this->inNat += array_fill_keys([...$this->pointsTo($row, 'src', 'ipaddresses'), ...$this->pointsTo($row, 'dst', 'ipaddresses')], true);
        }

        foreach ($read['addresses'] as $row) {
            $this->address($row, $states);
        }

        array_walk($read['nats'], $this->nat(...));

        return new ImportPlan($this->add, $this->present, $this->look);
    }

    private function start(): void
    {
        $this->add = ['sections' => [], 'vlans' => [], 'blocks' => [], 'addresses' => [], 'nats' => []];
        $this->present = array_map(fn (): int => 0, $this->add);
        $this->ends = ['subnets' => [], 'ipaddresses' => []];
        $this->look = $this->seen = $this->sections = $this->names = $this->vlans = $this->homes = $this->inNat = $this->forwards = [];
        $this->here = array_map(fn (): array => [], $this->add);

        foreach (Section::query()->get() as $section) {
            $this->sections[self::key($section->name)] = $section;
            $this->here['sections'][self::key($section->name)] = true;
        }

        $keys = array_column(array_map(fn (string $key, Section $section): array => [$section->id, $key], array_keys($this->sections), $this->sections), 1, 0);

        foreach (Vlan::query()->get() as $vlan) {
            $this->here['vlans'][self::vlanKey($vlan->number, $vlan->place)] = true;
        }

        foreach (BlockRecord::query()->get() as $block) {
            $this->here['blocks']["{$keys[$block->section_id]} {$block->network()}"] = true;
        }

        foreach (AddressRecord::query()->toBase()->select(['section_id', 'address'])->cursor() as $row) {
            $this->here['addresses']["{$keys[$row->section_id]} ".bin2hex($row->address)] = true;
        }

        foreach (Nat::query()->with('sides')->get() as $nat) {
            $this->here['nats'][self::natKey($keys[$nat->section_id], $nat->kind, $nat->spans(NatSide::PRIVATE), $nat->spans(NatSide::PUBLIC), $nat->publicPorts(), $nat->privatePorts())] = true;
        }

        $this->ranges = array_values(array_filter(array_map(
            fn (IpInventoryRange $range): ?Span => Span::parse("{$range->first}-{$range->last}"),
            $this->ispgrid->ranges(),
        )));
    }

    /**
     * @param  list<Row>  $rows
     * @param  array<int, string>  $places
     */
    private function vlans(array $rows, array $places): void
    {
        foreach ($rows as $row) {
            $number = (int) $this->text($row, 'number');
            $what = "VLAN {$number}";

            if ($number < 1 || $number > 4094) {
                $this->look($what, __('A VLAN number is 1 to 4094. Left out.'));

                continue;
            }

            $place = $places[(int) ($row['domainId'] ?? 0)] ?? '';
            $place = $place === 'default' ? '' : $this->fitted($place, 60)[0];
            [$name, $rest] = $this->fitted($this->text($row, 'name'), 100);
            $this->vlans[(int) $row['id']] = ['number' => $number, 'place' => $place];
            $this->put('vlans', self::vlanKey($number, $place), $what, __('Twice in one place. The second one is left out.'), [
                'number' => $number,
                'place' => $place,
                'name' => $name,
                'note' => $this->note($what, [$rest, $this->text($row, 'description'), ...$this->ownFields($row)]),
            ]);
        }
    }

    /**
     * @param  list<Row>  $rows
     * @param  list<Row>  $blocks
     * @param  array<int, string>  $vrfs
     */
    private function sections(array $rows, array $blocks, array $vrfs): void
    {
        $used = [];

        foreach ($blocks as $block) {
            $used[(int) ($block['sectionId'] ?? 0)][(int) ($block['vrfId'] ?? 0)] = true;
        }

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $name = $this->text($row, 'name');
            $this->names["{$id}"] = $this->section($name);

            foreach (array_intersect_key($vrfs, $used[$id] ?? []) as $vrf => $vrfName) {
                $this->names["{$id}/{$vrf}"] = $this->section("{$name}, VRF {$vrfName}");
                $this->look("VRF \"{$vrfName}\"", __('Its blocks go to a section of their own: ":name".', ['name' => $this->names["{$id}/{$vrf}"]]));
            }
        }
    }

    /**
     * A name that fits, and that no other section of phpIPAM has.
     */
    private function section(string $wanted): string
    {
        $name = trim(mb_substr($wanted, 0, 60));

        for ($n = 2; isset($this->seen['sections'][self::key($name)]); $n++) {
            $name = trim(mb_substr($wanted, 0, 59 - strlen((string) $n)))." {$n}";
        }

        $this->put('sections', self::key($name), $name, '', $name);

        return $name;
    }

    /**
     * @param  Row  $row
     */
    private function block(array $row): void
    {
        $id = (int) $row['id'];
        $of = (int) ($row['sectionId'] ?? 0);
        $section = $this->names["{$of}/".(int) ($row['vrfId'] ?? 0)] ?? $this->names["{$of}"] ?? null;

        if ($section === null) {
            return;
        }

        $this->homes[$id] = $section;

        if ($this->isSet($row, 'isFolder')) {
            return;
        }

        $written = $this->text($row, 'subnet').'/'.$this->text($row, 'mask');
        $network = Block::parse($written);

        if ($network === null) {
            $this->look($written, __('Not a block. Left out.'));

            return;
        }

        [$name, $rest] = $this->fitted($this->text($row, 'description'), 100);
        $this->ends['subnets'][$id] = ['section' => $section, 'span' => $network->span()];
        $this->put('blocks', self::key($section)." {$network}", (string) $network, $this->twiceIn($section), [
            'section' => $section,
            'network' => (string) $network,
            'name' => $name,
            'vlan' => $this->vlans[(int) ($row['vlanId'] ?? 0)] ?? null,
            'device' => $this->devices[(int) ($row['device'] ?? 0)] ?? '',
            'everyAddress' => $this->isSet($row, 'isPool'),
            'whole' => $this->isSet($row, 'isFull'),
            'note' => $this->note((string) $network, [$rest, ...$this->ownFields($row)]),
        ]);
    }

    /**
     * @param  Row  $row
     * @param  array<int|string, string>  $states
     */
    private function address(array $row, array $states): void
    {
        $address = Address::parse($this->text($row, 'ip'));

        if ($address === null) {
            $this->look($this->text($row, 'ip'), __('Not an address. Left out.'));

            return;
        }

        $what = (string) $address;
        $section = $this->homes[(int) ($row['subnetId'] ?? 0)] ?? null;

        if ($section === null) {
            $this->look($what, __('Its block was deleted in phpIPAM. Left out.'));

            return;
        }

        if (isset($this->inNat[(int) $row['id']])) {
            $this->ends['ipaddresses'][(int) $row['id']] = ['section' => $section, 'span' => Span::between($address, $address)];
        }

        $state = (int) ($row['tag'] ?? $row['state'] ?? 2);
        [$hostname, $rest] = $this->fitted($this->text($row, 'hostname'), 255);
        $labelled = ['MAC' => $this->text($row, 'mac'), 'Owner' => $this->text($row, 'owner'), 'Port' => $this->text($row, 'port')];
        // Used and reserved are the same here; the rest is kept in words.
        $other = in_array($state, [2, 3], true) ? '' : ($states[$state] ?? '');

        $added = $this->put('addresses', self::key($section).' '.bin2hex($address->bytes), $what, $this->twiceIn($section), [
            'section' => $section,
            'address' => $what,
            'state' => (match (true) {
                $this->isSet($row, 'is_gateway') => AddressState::Gateway,
                $state === 3, $state === 4 => AddressState::Reserved,
                default => AddressState::Used,
            })->value,
            'hostname' => $hostname,
            'device' => $this->devices[(int) ($row['deviceId'] ?? $row['switch'] ?? 0)] ?? '',
            'note' => $this->note($what, [
                $rest,
                $this->text($row, 'description'),
                ...self::labelled(['Status' => $other] + $labelled),
                $this->text($row, 'note'),
                ...$this->ownFields($row),
            ]),
        ]);

        if ($added && $this->isForCustomers($section, $address)) {
            $this->look($what, __('ISPGrid gives this address to customers. It is copied, and marked "Check".'));
        }
    }

    /**
     * @param  Row  $row
     */
    private function nat(array $row): void
    {
        $title = $this->text($row, 'name') ?: '#'.(int) $row['id'];
        $what = "NAT \"{$title}\"";
        $ends = ['src' => $this->end($row, 'src'), 'dst' => $this->end($row, 'dst')];

        if ($ends['src'] === null || $ends['dst'] === null) {
            $this->look($what, __('Its address was deleted in phpIPAM. Left out.'));

            return;
        }

        if ($ends['src'] === [] || $ends['dst'] === []) {
            $this->look($what, __('One of its sides is empty. Left out.'));

            return;
        }

        $type = $this->text($row, 'type');
        [$inside, $outside] = $this->privateSide($ends['src'], $ends['dst'], $type) === 'src' ? ['src', 'dst'] : ['dst', 'src'];
        $private = array_column($ends[$inside], 'span');
        $public = array_column($ends[$outside], 'span');
        $ports = ['src' => Ports::parse($this->text($row, 'src_port')), 'dst' => Ports::parse($this->text($row, 'dst_port'))];
        $publicPorts = $ports[$outside] ?? $ports[$inside];
        $kind = match (true) {
            $type === 'source' => Kind::ManyBehindOne,
            $publicPorts !== null => Kind::PortForward,
            default => Kind::OneToOne,
        };
        $unused = $kind === Kind::ManyBehindOne ? (string) $publicPorts : '';
        $publicPorts = $kind === Kind::PortForward ? $publicPorts : null;
        $privatePorts = $kind === Kind::PortForward ? $ports[$inside] ?? $publicPorts : null;

        // The public side decides: there a second use of the same address does harm.
        $section = $ends[$outside][0]['section'];
        $key = self::natKey(self::key($section), $kind, $private, $public, $publicPorts, $privatePorts);
        $known = isset($this->here['nats'][$key]) || isset($this->seen['nats'][$key]);
        $error = $known ? null : $this->natError($section, $kind, $private, $public, $publicPorts);

        if ($error !== null) {
            $this->look($what, $error.' '.__('Left out.'));

            return;
        }

        [$name, $rest] = $this->fitted($this->text($row, 'name'), 100);
        $added = $this->put('nats', $key, $what, $this->twiceIn($section), [
            'section' => $section,
            'kind' => $kind->value,
            'name' => $name,
            'device' => $this->devices[(int) ($row['device'] ?? 0)] ?? '',
            'note' => $this->note($what, [
                $rest,
                $this->text($row, 'description'),
                ...self::labelled(['Port' => $unused, 'Policy' => $this->text($row, 'policy') === 'Yes' ? $this->text($row, 'policy_dst') : '']),
            ]),
            'private' => array_map(strval(...), $private),
            'public' => array_map(strval(...), $public),
            // phpIPAM does not say which one it is.
            'protocol' => $publicPorts === null ? null : Protocol::Both->value,
            'publicPorts' => $publicPorts?->__toString(),
            'privatePorts' => $privatePorts?->__toString(),
        ]);

        if ($added && $publicPorts !== null) {
            $this->forwards[] = ['section' => $section, 'name' => $title, 'public' => $public, 'ports' => $publicPorts];
        }

        if ($added && array_unique(array_column([...$ends['src'], ...$ends['dst']], 'section')) !== [$section]) {
            $this->look($what, __('Its two sides are in different sections. It goes to :section.', ['section' => $section]));
        }
    }

    /**
     * What a NAT entry points to on one side, or null when phpIPAM no longer has it.
     *
     * @param  Row  $row
     * @return ?End
     */
    private function end(array $row, string $side): ?array
    {
        $end = [];

        foreach ($this->ends as $kind => $known) {
            foreach ($this->pointsTo($row, $side, $kind) as $id) {
                if (! isset($known[$id])) {
                    return null;
                }

                $end[] = $known[$id];
            }
        }

        return $end;
    }

    /**
     * The numbers that one side of a NAT entry names.
     *
     * @param  Row  $row
     * @param  'subnets'|'ipaddresses'  $kind
     * @return list<int>
     */
    private function pointsTo(array $row, string $side, string $kind): array
    {
        $given = is_string($row[$side] ?? null) ? json_decode($row[$side], true) : ($row[$side] ?? null);

        return array_map(intval(...), array_values(is_array($given) ? (array) ($given[$kind] ?? []) : []));
    }

    /**
     * The side with private addresses. When both have them, or neither, phpIPAM's kind says which side is inside.
     *
     * @param  End  $source
     * @param  End  $destination
     * @return 'src'|'dst'
     */
    private function privateSide(array $source, array $destination, string $type): string
    {
        $isPrivate = fn (array $end): bool => array_all($end, fn (array $one): bool => $one['span']->first->isPrivate());

        return match (true) {
            $isPrivate($source) !== $isPrivate($destination) => $isPrivate($source) ? 'src' : 'dst',
            default => $type === 'destination' ? 'dst' : 'src',
        };
    }

    /**
     * @param  list<Span>  $private
     * @param  list<Span>  $public
     */
    private function natError(string $section, Kind $kind, array $private, array $public, ?Ports $ports): ?string
    {
        foreach ($ports === null ? [] : $this->forwards as $other) {
            $same = $other['section'] === $section && $other['ports']->touches($ports)
                && array_any($other['public'], fn (Span $one): bool => array_any($public, fn (Span $span): bool => $one->touches($span)));

            if ($same) {
                return __('The same port is already forwarded by ":name", and phpIPAM does not say which one is TCP or UDP.', ['name' => $other['name']]);
            }
        }

        $errors = NatRules::errors($this->sections[self::key($section)] ?? new Section, $kind, $private, $public, Protocol::Both, $ports);

        return array_values($errors)[0] ?? null;
    }

    private function isForCustomers(string $section, Address $address): bool
    {
        $here = $this->sections[self::key($section)] ?? null;

        return $here !== null
            && array_any($this->ranges, fn (Span $range): bool => $range->contains($address))
            && $this->ispgrid->reserves($here, $address);
    }

    /**
     * Puts a row in the plan: only once, and only when it is not here yet. Says whether it is new.
     *
     * @param  'sections'|'vlans'|'blocks'|'addresses'|'nats'  $kind
     * @param  Row|string  $row
     */
    private function put(string $kind, string $key, string $what, string $twice, array|string $row): bool
    {
        if (isset($this->seen[$kind][$key])) {
            $this->look($what, $twice);

            return false;
        }

        $this->seen[$kind][$key] = true;

        if (isset($this->here[$kind][$key])) {
            $this->present[$kind]++;

            return false;
        }

        $this->add[$kind][] = $row;

        return true;
    }

    private function look(string $what, string $why): void
    {
        $this->look[] = ['what' => $what, 'why' => $why];
    }

    private function twiceIn(string $section): string
    {
        return __('Twice in the section :section. The second one is left out.', ['section' => $section]);
    }

    /**
     * All that has no field here, in one line.
     *
     * @param  list<?string>  $parts
     */
    private function note(string $what, array $parts): ?string
    {
        $note = implode('; ', array_filter($parts, fn (?string $part): bool => $part !== null && $part !== ''));

        if (mb_strlen($note) > self::MOST_NOTE) {
            $this->look($what, __('Its note is too long. The end is left out.'));
            $note = mb_substr($note, 0, self::MOST_NOTE);
        }

        return $note === '' ? null : $note;
    }

    /**
     * The fields that an ISP added to phpIPAM itself: "Rack: R2".
     *
     * @param  Row  $row
     * @return list<string>
     */
    private function ownFields(array $row): array
    {
        $own = is_array($row['custom_fields'] ?? null) ? $row['custom_fields'] : array_filter($row, fn (string $key): bool => str_starts_with($key, 'custom_'), ARRAY_FILTER_USE_KEY);
        $fields = [];

        foreach (array_keys($own) as $key) {
            $fields[str_replace('_', ' ', Str::after((string) $key, 'custom_'))] = $this->text($own, $key);
        }

        return self::labelled($fields);
    }

    /**
     * @param  array<string, string>  $fields
     * @return list<string>
     */
    private static function labelled(array $fields): array
    {
        $fields = array_filter($fields, fn (string $value): bool => $value !== '');

        return array_map(fn (string $label, string $value): string => "{$label}: {$value}", array_map(strval(...), array_keys($fields)), $fields);
    }

    /**
     * The text cut to a length, and the whole text when it was cut.
     *
     * @return array{string, ?string}
     */
    private function fitted(string $text, int $most): array
    {
        return mb_strlen($text) <= $most ? [$text, null] : [rtrim(mb_substr($text, 0, $most - 1)).'…', $text];
    }

    /**
     * @param  Row  $row
     */
    private function text(array $row, string|int $key): string
    {
        return is_scalar($row[$key] ?? null) ? Str::squish((string) $row[$key]) : '';
    }

    /**
     * @param  Row  $row
     */
    private function isSet(array $row, string $key): bool
    {
        return (int) ($row[$key] ?? 0) === 1;
    }

    /**
     * @param  list<Row>  $rows
     * @return array<int, string>
     */
    private function byId(array $rows, string $key): array
    {
        $names = [];

        foreach ($rows as $row) {
            $names[(int) ($row['id'] ?? 0)] = $this->text($row, $key);
        }

        return array_filter($names, fn (string $name): bool => $name !== '');
    }

    /**
     * Names are the same here when only their capitals or accents differ, as in the database: "Büro" is "BURO".
     */
    public static function key(string $name): string
    {
        static $keys = [];

        return $keys[$name] ??= mb_strtolower(trim((string) preg_replace_callback('/\p{Latin}+/u', fn (array $word): string => Str::ascii($word[0]), $name)));
    }

    public static function vlanKey(int $number, string $place): string
    {
        return "{$number} ".self::key($place);
    }

    /**
     * @param  list<Span>  $private
     * @param  list<Span>  $public
     */
    private static function natKey(string $section, Kind $kind, array $private, array $public, ?Ports $publicPorts, ?Ports $privatePorts): string
    {
        $side = function (array $spans): string {
            $texts = array_map(strval(...), $spans);
            sort($texts, SORT_STRING);

            return implode(',', $texts);
        };

        return implode(' ', [$section, $kind->value, $side($private), $side($public), (string) $publicPorts, (string) $privatePorts]);
    }
}
