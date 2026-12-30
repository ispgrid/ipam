<?php

use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function sections(): Testable
{
    return Livewire::test('ipam::sections');
}

it('opens only with Edit IPAM', function () {
    $this->actingAs(staffWith(Abilities::VIEW));
    $this->get('/ipam/sections')->assertForbidden();

    $this->actingAs(staffWith(Abilities::EDIT));
    $this->get('/ipam/sections')->assertOk()->assertSee('Main');
});

it('adds and renames a section', function () {
    $this->actingAs(staffWith(Abilities::EDIT));

    sections()->call('create')->assertDispatched('modal-open', name: 'ipam-section-form')
        ->set('name', ' POP B ')->call('save')->assertHasNoErrors()->assertSee('POP B')
        ->call('edit', Section::query()->where('name', 'POP B')->sole()->id)->assertSet('name', 'POP B')
        ->set('name', 'POP C')->call('save')->assertHasNoErrors()->assertSee('POP C');

    $section = Section::query()->where('name', 'POP C')->sole();

    expect($section->is_ispgrid)->toBeFalse()
        ->and(History::for(['section' => $section->id])->pluck('what')->all())->toBe(['IPAM section changed', 'IPAM section added']);
});

it('refuses a name that is empty, too long or taken', function (string $name) {
    $this->actingAs(staffWith(Abilities::EDIT));

    sections()->call('create')->set('name', $name)->call('save')->assertHasErrors('name');

    expect(Section::query()->count())->toBe(1);
})->with(['empty' => '  ', 'too long' => str_repeat('a', 61), 'taken' => 'main']);

it('says it was just added when somebody else was faster', function () {
    $this->actingAs(staffWith(Abilities::EDIT));
    Section::creating(function (): void {
        DB::connection('ipam')->table('sections')->insertOrIgnore(['name' => 'POP B']);
    });

    sections()->call('create')->set('name', 'POP B')->call('save')->assertHasErrors('name')->assertSee('POP B was just added by someone else.');
});

it('has one select for the section with ISPGrid\'s ranges, and marks that section in the list', function () {
    $this->actingAs(staffWith(Abilities::EDIT));
    $label = 'Show ISPGrid\'s IP ranges in';

    // Nothing to choose from yet.
    sections()->assertDontSee($label);

    $other = Section::query()->create(['name' => 'POP B']);
    Section::query()->create(['name' => 'POP C']);
    $page = sections()->assertSee($label)->assertDontSeeHtml('type="radio"')
        ->assertSeeHtmlInOrder(['<option value="'.Section::ispgrid()->id.'" selected>Main', '<option value="'.$other->id.'" >POP B', 'POP C', 'Main', 'ISPGrid</', 'POP B', 'POP C']);

    $page->call('showRanges', $other->id)
        ->assertSeeHtmlInOrder(['Main', '<option value="'.$other->id.'" selected>POP B', 'POP C', 'Main', 'POP B', 'ISPGrid</', 'POP C']);

    expect(substr_count($page->html(), '<select'))->toBe(1)->and(substr_count($page->html(), 'ISPGrid</'))->toBe(1);
});

it('moves ISPGrid\'s ranges to another section', function () {
    $main = Section::ispgrid();
    $other = Section::query()->create(['name' => 'POP B']);
    $this->actingAs(staffWith(Abilities::EDIT));

    sections()->call('showRanges', $other->id);

    expect(Section::ispgrid()->id)->toBe($other->id)
        ->and($main->refresh()->is_ispgrid)->toBeFalse()
        ->and(History::for(['section' => $other->id])->sole()['changes'])->toBe([['field' => "ISPGrid's ranges", 'old' => null, 'new' => 'Yes']]);
});

it('deletes an empty section', function () {
    $other = Section::query()->create(['name' => 'POP B']);
    $this->actingAs(staffWith(Abilities::EDIT));

    sections()->call('delete', $other->id)->assertDispatched('toast', message: 'Section deleted.', variant: 'success');

    expect(Section::query()->pluck('name')->all())->toBe(['Main']);
});

it('refuses to delete a section that is not empty or that shows ISPGrid\'s ranges', function (Closure $fill, string $message) {
    $section = $fill();
    $this->actingAs(staffWith(Abilities::EDIT));

    sections()->call('delete', $section->id)->assertDispatched('toast', message: $message, variant: 'danger');

    expect($section->fresh())->not->toBeNull();
})->with([
    'blocks' => [fn () => tap(Section::query()->create(['name' => 'POP B']), fn (Section $section) => addBlock('10.0.0.0/24', [], $section)), 'POP B is not empty: 1 block, 0 addresses, 0 NAT entries.'],
    'addresses' => [fn () => tap(Section::query()->create(['name' => 'POP B']), fn (Section $section) => addAddress('10.0.0.1', [], $section)), 'POP B is not empty: 0 blocks, 1 address, 0 NAT entries.'],
    'NAT' => [fn () => tap(Section::query()->create(['name' => 'POP B']), fn (Section $section) => (new Nat)->forceFill(['section_id' => $section->id, 'kind' => 'one-to-one'])->save()), 'POP B is not empty: 0 blocks, 0 addresses, 1 NAT entry.'],
    'ISPGrid\'s ranges' => [fn () => Section::ispgrid(), 'ISPGrid\'s ranges show in Main. Choose another section for them first.'],
]);

it('refuses every change once Edit IPAM is taken away', function (string $method, array $arguments) {
    $other = Section::query()->create(['name' => 'POP B']);
    $this->actingAs(staffWith(Abilities::EDIT));
    $page = sections()->call('create')->set('name', 'POP C');

    $this->actingAs(staffWith(Abilities::VIEW));
    $page->call($method, ...array_map(fn (string $argument): int => $other->id, $arguments))->assertForbidden();

    expect(Section::query()->pluck('name')->sort()->values()->all())->toBe(['Main', 'POP B'])->and(Section::ispgrid()->name)->toBe('Main');
})->with([['save', []], ['delete', ['id']], ['showRanges', ['id']]]);
