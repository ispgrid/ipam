<?php

use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Ispgrid\Ipam\Import\PhpIpam;
use Ispgrid\Ipam\Import\PhpIpamError;

require_once __DIR__.'/../Phpipam.php';

function phpIpam(string $url = 'https://ipam.example.net', bool $selfSigned = false): PhpIpam
{
    return new PhpIpam($url, 'ispgrid', 'made-up-code', $selfSigned);
}

it('reads sections, blocks, addresses, VLANs, places, devices and NAT', function () {
    fakePhpIpam();

    $read = phpIpam()->read();
    $read['addresses'] = [...$read['addresses']];

    expect(array_map(count(...), $read))->toBe([
        'sections' => 2, 'blocks' => 9, 'addresses' => 12, 'vlans' => 3, 'places' => 2, 'vrfs' => 1, 'devices' => 2, 'states' => 5, 'nats' => 4, 'missing' => 0,
    ])->and($read['blocks'][8]['description'])->toBe('Workshop')
        // phpIPAM writes some letters as in a web page.
        ->and($read['addresses'][8]['hostname'])->toBe('R&D');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ipam.example.net/api/ispgrid/sections/' && $request->hasHeader('token', 'made-up-code'));
    Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET' || str_contains($request->url(), 'made-up-code'));
});

it('finds the API from any page of phpIPAM', function (string $url, string $asked) {
    fakePhpIpam();

    phpIpam($url)->read();

    Http::assertSent(fn (Request $request): bool => $request->url() === $asked);
})->with([
    [' https://ipam.example.net/ ', 'https://ipam.example.net/api/ispgrid/sections/'],
    ['https://example.net/phpipam/', 'https://example.net/phpipam/api/ispgrid/sections/'],
    ['https://ipam.example.net:8443/index.php?page=login', 'https://ipam.example.net:8443/api/ispgrid/sections/'],
    ['https://ipam.example.net/api/', 'https://ipam.example.net/api/ispgrid/sections/'],
    ['https://ipam.example.net/administration/api/', 'https://ipam.example.net/api/ispgrid/sections/'],
    ['https://example.net/phpipam/subnets/3/12/', 'https://example.net/phpipam/api/ispgrid/sections/'],
]);

it('follows no redirect, waits a limited time and trusts an own certificate only when told', function (bool $selfSigned) {
    $seen = [];
    Http::fake(function (Request $request, array $options) use (&$seen) {
        $seen = $options;

        return Http::response(['code' => 200, 'success' => true, 'data' => []]);
    });

    phpIpam(selfSigned: $selfSigned)->read();

    expect($seen['allow_redirects'])->toBeFalse()->and($seen['connect_timeout'])->toBe(10)->and($seen['timeout'])->toBe(120)->and($seen['verify'])->toBe(! $selfSigned);
})->with([true, false]);

it('treats phpIPAM\'s "nothing found" as an empty list', function () {
    fakePhpIpam(['sections/2/subnets' => fn () => phpIpamSaysNo(404, 'No subnets found'), 'vrf' => fn () => phpIpamSaysNo(404, 'No objects found'), 'tools/nat' => fn () => Http::response(['code' => 200, 'success' => true, 'time' => 0.01])]);

    $read = phpIpam()->read();

    expect($read['blocks'])->toHaveCount(8)->and($read['vrfs'])->toBe([])->and($read['nats'])->toBe([])->and($read['missing'])->toBe([]);
});

it('says which parts an older phpIPAM does not give', function () {
    fakePhpIpam(['tools/nat' => fn () => phpIpamSaysNo(400, 'Invalid controller'), 'addresses/all' => fn () => phpIpamSaysNo(400, 'Invalid Id'), ...array_fill_keys(array_map(fn (int $id): string => "subnets/{$id}/addresses", range(2, 9)), fn () => phpIpamSaysNo(404, 'No addresses found')), 'subnets/6/addresses' => fn () => Http::response(['code' => 200, 'success' => true, 'data' => [['id' => '9', 'subnetId' => '6', 'ip' => '10.10.0.5']]])]);

    $read = phpIpam()->read();

    expect($read['missing'])->toBe(['NAT'])->and([...$read['addresses']])->toHaveCount(1);
});

it('reads twenty thousand addresses without holding them all', function () {
    $row = fn (int $id): string => (string) json_encode([
        'id' => $id, 'subnetId' => 6, 'ip' => long2ip(ip2long('10.0.0.0') + $id), 'is_gateway' => 0, 'hostname' => "host-{$id}", 'description' => 'Customer router', 'mac' => null, 'owner' => null,
        'tag' => 2, 'deviceId' => 1, 'location' => null, 'port' => null, 'note' => null, 'lastSeen' => '1970-01-01 00:00:01', 'excludePing' => 0, 'PTRignore' => 0, 'PTR' => 0, 'editDate' => null,
    ]);
    $body = '{"code":200,"success":true,"data":['.implode(',', array_map($row, range(1, 20_000))).'],"time":0.1}';
    fakePhpIpam(['addresses/all' => fn () => Http::response($body)]);
    $before = memory_get_usage();
    memory_reset_peak_usage();
    $last = [];
    $count = 0;

    foreach (phpIpam()->read()['addresses'] as $last) {
        $count++;
    }

    expect($count)->toBe(20_000)->and($last['hostname'])->toBe('host-20000')
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(5 * strlen($body));
});

it('reads any text in a list as it stands', function (string $data, array $rows) {
    fakePhpIpam(['addresses/all' => fn () => Http::response('{"code":200,"success":true,"data":'.$data.',"time":0.1}')]);

    expect([...phpIpam()->read()['addresses']])->toBe($rows);
})->with([
    'brackets and quotes in a note' => ['[{"id":1,"note":"a \\" }] , {\\"data\\":[ \\\\"},{"id":2,"note":"b"}]', [['id' => 1, 'note' => 'a " }] , {"data":[ \\'], ['id' => 2, 'note' => 'b']]],
    'own fields as an object' => ['[ {"id": 1, "custom_fields": {"Rack": "R&amp;D", "More": []}} ,'."\n".' {"id": 2} ]', [['id' => 1, 'custom_fields' => ['Rack' => 'R&D', 'More' => []]], ['id' => 2]]],
    'one row without a list' => ['{"id":1,"note":"b"}', [['id' => 1, 'note' => 'b']]],
    'nothing' => ['[]', []],
]);

it('refuses a list that it cannot read to its end', function (string $answer, string $message) {
    fakePhpIpam(['addresses/all' => fn () => Http::response($answer)]);

    expect(fn () => [...phpIpam()->read()['addresses']])->toThrow(PhpIpamError::class, $message);
})->with([
    'cut off' => ['{"code":200,"success":true,"data":[{"id":1},{"id":2', 'This address gives a web page, not data.'],
    'something else in it' => ['{"code":200,"success":true,"data":[{"id":1},7,{"id":2}],"time":0.1}', 'phpIPAM gave a list that cannot be read. Nothing was saved.'],
]);

it('says what is wrong', function (string $url, ?Closure $answer, string $message) {
    fakePhpIpam($answer === null ? [] : ['sections' => $answer]);

    expect(fn () => phpIpam($url)->read())->toThrow(PhpIpamError::class, $message);
})->with([
    'no https' => ['http://ipam.example.net', null, 'phpIPAM gives its data only over https. Open it with https first.'],
    'no address' => ['ipam', null, 'phpIPAM gives its data only over https. Open it with https first.'],
    'a login in the address' => ['https://admin:secret@ipam.example.net', null, 'Write the address without a login.'],
    'certificate not trusted' => ['https://ipam.example.net', fn () => fn () => Http::failedConnection('cURL error 60: SSL certificate problem: self-signed certificate'), 'The certificate of phpIPAM is not trusted.'],
    'time out' => ['https://ipam.example.net', fn () => fn () => Http::failedConnection('cURL error 28: Operation timed out after 30000 milliseconds'), 'phpIPAM did not answer in time.'],
    'nobody there' => ['https://ipam.example.net', fn () => fn () => Http::failedConnection('cURL error 7: Failed to connect'), 'phpIPAM cannot be reached at this address.'],
    'wrong app id' => ['https://ipam.example.net', fn () => fn () => phpIpamSaysNo(400, 'Invalid application id'), 'phpIPAM does not know this app id.'],
    'wrong code' => ['https://ipam.example.net', fn () => fn () => phpIpamSaysNo(403, 'Invalid token'), 'phpIPAM refused the app code.'],
    'API switched off' => ['https://ipam.example.net', fn () => fn () => phpIpamSaysNo(503, 'API server disabled'), 'The API of phpIPAM is switched off.'],
    'no https behind a proxy' => ['https://ipam.example.net', fn () => fn () => phpIpamSaysNo(503, 'SSL connection is required for API'), 'phpIPAM does not see that you use https.'],
    'a web page' => ['https://ipam.example.net', fn () => fn () => Http::response('<html>Login</html>'), 'This address gives a web page, not data.'],
    'another address' => ['https://ipam.example.net', fn () => fn () => Http::response('', 302, ['Location' => 'https://elsewhere.example.net']), 'This address gives a web page, not data.'],
]);

it('stops when one of the answers is an error', function () {
    fakePhpIpam(['vlan' => fn () => phpIpamSaysNo(500, 'Database error')]);

    expect(fn () => phpIpam()->read())->toThrow(PhpIpamError::class, 'phpIPAM answered with error 500. Nothing was saved.');
});

it('never shows or logs the code', function (Closure $answer) {
    fakePhpIpam(['sections' => $answer]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message;
    });

    try {
        phpIpam()->read();
        $error = null;
    } catch (PhpIpamError $error) {
        report($error);
    }

    expect($error)->not->toBeNull()
        ->and((string) $error)->not->toContain('made-up-code')
        ->and($error?->getPrevious())->toBeNull()
        ->and(implode($logged))->not->toContain('made-up-code')
        ->and(print_r(phpIpam(), true))->not->toContain('made-up-code');
})->with([
    'refused' => [fn () => fn () => phpIpamSaysNo(403, 'Invalid token made-up-code')],
    'not reached' => [fn () => fn () => Http::failedConnection('cURL error 7: made-up-code')],
]);
