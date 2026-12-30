<?php

use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Section;

it('says which addresses ISPGrid could give to a customer', function (string $address, bool $reserves) {
    ispgridRange('203.0.113.0/28', gateway: '203.0.113.1');
    giveToCustomer('203.0.113.2');
    takeOutInIspgrid('203.0.113.3');

    expect(app(IspgridRanges::class)->reserves(Section::ispgrid(), address($address)))->toBe($reserves);
})->with([
    'a free one' => ['203.0.113.4', true],
    'one a customer has' => ['203.0.113.2', true],
    'one taken out' => ['203.0.113.3', false],
    'the gateway' => ['203.0.113.1', false],
    'the first address' => ['203.0.113.0', false],
    'outside the range' => ['203.0.113.16', false],
    'IPv6' => ['2001:db8::1', false],
]);

it('reserves nothing in another section', function () {
    ispgridRange('203.0.113.0/28', gateway: '203.0.113.1');

    expect(app(IspgridRanges::class)->reserves(Section::query()->create(['name' => 'POP B']), address('203.0.113.4')))->toBeFalse();
});

it('has nothing to say without the hook of ISPGrid 0.1.41', function () {
    ispgridRange('203.0.113.0/28', gateway: '203.0.113.1');
    $ranges = new IspgridRanges(null);

    expect($ranges->available())->toBeFalse()
        ->and($ranges->ranges())->toBe([])
        ->and($ranges->addresses(span('203.0.113.0/28')))->toBe([])
        ->and($ranges->reserves(Section::ispgrid(), address('203.0.113.4')))->toBeFalse()
        ->and(app(IspgridRanges::class)->available())->toBeTrue();
});
