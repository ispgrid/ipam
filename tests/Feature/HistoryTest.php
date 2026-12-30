<?php

use App\Models\User;
use App\Support\ActivityFormatter;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Section;
use Spatie\Activitylog\Models\Activity;

it('writes what changed, by whom, with the old and new values', function () {
    $staff = User::factory()->create();
    $this->actingAs($staff);

    History::record(
        'block-changed',
        '192.0.2.0/24',
        old: ['Name' => 'Servers', 'VLAN' => '10', 'Note' => null],
        new: ['Name' => 'Servers', 'VLAN' => '20', 'Note' => 'Rack 4'],
        about: ['section' => 1, 'block' => '192.0.2.0/24'],
    );

    $activity = Activity::query()->where('log_name', 'ipam')->sole();

    expect($activity->event)->toBe('ipam-block-changed')
        ->and($activity->causer->is($staff))->toBeTrue()
        ->and($activity->subject_type)->toBeNull()
        ->and(ActivityFormatter::changes($activity))->toEqualCanonicalizing([
            ['field' => 'VLAN', 'old' => '10', 'new' => '20'],
            ['field' => 'Note', 'old' => null, 'new' => 'Rack 4'],
            ['field' => 'Block', 'old' => null, 'new' => '192.0.2.0/24'],
        ]);
});

it('writes nothing when nothing changed', function () {
    History::record('block-changed', '192.0.2.0/24', ['Name' => 'Servers'], ['Name' => 'Servers'], ['section' => 1]);

    expect(Activity::query()->where('log_name', 'ipam')->exists())->toBeFalse();
});

it('writes the filled fields of something new, and what was there of something deleted', function () {
    History::record('address-added', '192.0.2.5', [], ['Name' => 'mail', 'Note' => ''], ['section' => 1]);
    History::record('address-deleted', '192.0.2.5', ['Name' => 'mail', 'Note' => ''], [], ['section' => 1]);

    [$added, $deleted] = Activity::query()->where('log_name', 'ipam')->orderBy('id')->get()->all();

    expect(ActivityFormatter::changes($added))->toEqualCanonicalizing([
        ['field' => 'Address', 'old' => null, 'new' => '192.0.2.5'],
        ['field' => 'Name', 'old' => null, 'new' => 'mail'],
    ])->and(ActivityFormatter::changes($deleted))->toEqualCanonicalizing([
        ['field' => 'Name', 'old' => 'mail', 'new' => null],
        ['field' => 'Address', 'old' => null, 'new' => '192.0.2.5'],
    ]);
});

it('shows a block and an address their own part, newest first', function () {
    $this->actingAs(User::factory()->create(['name' => 'Asha']));
    $inBlock = ['section' => 1, 'block' => '192.0.2.0/24'];

    History::record('block-added', '192.0.2.0/24', [], ['Name' => 'Servers'], $inBlock);
    History::record('address-added', '192.0.2.5', [], ['Name' => 'mail'], [...$inBlock, 'address' => '192.0.2.5']);
    History::record('address-changed', '192.0.2.5', ['Name' => 'mail'], ['Name' => 'mx1'], [...$inBlock, 'address' => '192.0.2.5']);
    History::record('address-added', '192.0.2.6', [], ['Name' => 'web'], [...$inBlock, 'address' => '192.0.2.6']);
    History::record('address-added', '192.0.2.5', [], ['Name' => 'other section'], [...$inBlock, 'section' => 2, 'address' => '192.0.2.5']);

    $ofAddress = History::for(['section' => 1, 'address' => '192.0.2.5']);

    expect($ofAddress)->toHaveCount(2)
        ->and($ofAddress[0]['who'])->toBe('Asha')
        ->and($ofAddress[0]['what'])->toBe('IPAM address changed')
        ->and($ofAddress[0]['changes'])->toBe([['field' => 'Name', 'old' => 'mail', 'new' => 'mx1']])
        ->and($ofAddress[1]['what'])->toBe('IPAM address added')
        ->and(History::for($inBlock))->toHaveCount(4)
        ->and(History::for($inBlock, limit: 1))->toHaveCount(1);
});

it('still names a staff member who was deleted', function () {
    $staff = User::factory()->create(['name' => 'Ravi']);
    $this->actingAs($staff);
    History::record('block-added', '192.0.2.0/24', [], ['Name' => 'Servers'], ['section' => 1, 'block' => '192.0.2.0/24']);

    $staff->delete();

    expect(History::for(['section' => 1, 'block' => '192.0.2.0/24'])[0]['who'])->toBe('Ravi');
});

it('gives each event a label in the activity log', function () {
    foreach (History::EVENTS as $event) {
        $label = ActivityFormatter::eventLabel(new Activity(['event' => "ipam-{$event}"]));

        expect($label)->toStartWith('IPAM ');
    }
});

it('refuses an event it has no label for', function () {
    History::record('block-painted', '192.0.2.0/24', [], ['Name' => 'x'], ['section' => 1]);
})->throws(InvalidArgumentException::class);

it('names the section when there is more than one', function () {
    $section = Section::ispgrid();
    History::record('block-added', '10.0.0.0/24', [], ['Name' => 'Servers'], ['section' => $section->id, 'block' => '10.0.0.0/24']);
    Section::query()->create(['name' => 'POP B']);
    History::record('block-changed', '10.0.0.0/24', ['Name' => 'Servers'], ['Name' => 'Old servers'], ['section' => $section->id, 'block' => '10.0.0.0/24']);

    expect(History::for(['section' => $section->id])->pluck('item')->all())->toBe(['10.0.0.0/24 (Main)', '10.0.0.0/24']);
});

it('leaves out what an earlier IPAM on this server did, removed with its data', function () {
    $section = Section::ispgrid();
    $about = ['section' => $section->id, 'nat' => 1];

    $this->travelTo($section->created_at->subDay(), fn () => History::record('nat-added', 'Old camera server', [], ['Device' => 'old-1'], $about));
    History::record('nat-added', 'Web server', [], ['Device' => 'core-1'], $about);

    expect(History::for($about)->pluck('item')->all())->toBe(['Web server'])
        ->and(Activity::query()->where('log_name', 'ipam')->count())->toBe(2);
});
