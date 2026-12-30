<?php

namespace Ispgrid\Ipam\Import;

use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Address as AddressRecord;
use Ispgrid\Ipam\Models\Block as BlockRecord;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Ispgrid\Ipam\Nat\Kind;
use Ispgrid\Ipam\Nat\Ports;
use Ispgrid\Ipam\Nat\Protocol;
use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;
use UnexpectedValueException;

/**
 * Saves a plan: all of it, or nothing. It only adds. What somebody added or renamed here since the plan was made stops
 * it: the database holds nothing twice, and a section or VLAN that is gone is an UnexpectedValueException.
 */
final class RunImport
{
    private const AT_ONCE = 500;

    /**
     * @return array<string, int> how many of each were added
     */
    public function handle(ImportPlan $plan): array
    {
        return DB::connection('ipam')->transaction(function () use ($plan): array {
            // Two imports take turns.
            Section::query()->lockForUpdate()->get();

            foreach ($plan->add['sections'] as $name) {
                Section::query()->create(['name' => $name]);
            }

            foreach ($plan->add['vlans'] as $vlan) {
                Vlan::query()->create($vlan);
            }

            $this->blocks($plan);
            $this->addresses($plan);
            $this->nats($plan);

            $counts = array_map(count(...), $plan->add);
            History::record('imported', 'phpIPAM', [], array_filter([
                'Sections' => $counts['sections'],
                'VLANs' => $counts['vlans'],
                'Blocks' => $counts['blocks'],
                'Addresses' => $counts['addresses'],
                'NAT entries' => $counts['nats'],
            ]), ['imported' => true]);

            return $counts;
        });
    }

    private function blocks(ImportPlan $plan): void
    {
        $sections = $this->sections();
        $vlans = Vlan::query()->get()->keyBy(fn (Vlan $vlan): string => Mapper::vlanKey($vlan->number, $vlan->place));

        foreach ($plan->add['blocks'] as $row) {
            BlockRecord::add($this->in($sections, $row['section']), $this->must(Block::parse($row['network'])), [
                'name' => $row['name'],
                'vlan_id' => $row['vlan'] === null ? null : $this->must($vlans->get(Mapper::vlanKey($row['vlan']['number'], $row['vlan']['place'])))->id,
                'device' => $row['device'],
                'every_address' => $row['everyAddress'],
                'whole' => $row['whole'],
                'note' => $row['note'],
            ]);
        }
    }

    /**
     * There can be many thousands, so they are saved in groups.
     */
    private function addresses(ImportPlan $plan): void
    {
        $sections = $this->sections();
        $now = now();

        foreach (array_chunk($plan->add['addresses'], self::AT_ONCE) as $rows) {
            AddressRecord::query()->insert(array_map(function (array $row) use ($sections, $now): array {
                $address = $this->must(Address::parse($row['address']));

                return [
                    'section_id' => $this->in($sections, $row['section'])->id,
                    'family' => $address->family(),
                    'address' => $address->bytes,
                    'state' => $row['state'],
                    'hostname' => $row['hostname'],
                    'device' => $row['device'],
                    'note' => $row['note'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }, $rows));
        }
    }

    private function nats(ImportPlan $plan): void
    {
        $sections = $this->sections();
        $spans = fn (array $texts): array => array_map(fn (string $text): Span => $this->must(Span::parse($text)), $texts);

        foreach ($plan->add['nats'] as $row) {
            Nat::add($this->in($sections, $row['section']), [
                'kind' => Kind::from($row['kind']),
                'name' => $row['name'],
                'device' => $row['device'],
                'note' => $row['note'],
                'protocol' => $row['protocol'] === null ? null : Protocol::from($row['protocol']),
                'publicPorts' => $row['publicPorts'] === null ? null : Ports::parse($row['publicPorts']),
                'privatePorts' => $row['privatePorts'] === null ? null : Ports::parse($row['privatePorts']),
            ], $spans($row['private']), $spans($row['public']));
        }
    }

    /**
     * @return array<string, Section>
     */
    private function sections(): array
    {
        return Section::query()->get()->keyBy(fn (Section $section): string => Mapper::key($section->name))->all();
    }

    /**
     * @param  array<string, Section>  $sections
     */
    private function in(array $sections, string $name): Section
    {
        return $this->must($sections[Mapper::key($name)] ?? null);
    }

    /**
     * @template T of object
     *
     * @param  ?T  $value
     * @return T
     */
    private function must(?object $value): object
    {
        return $value ?? throw new UnexpectedValueException('The plan of the import does not match the database.');
    }
}
