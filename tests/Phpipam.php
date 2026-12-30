<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A made-up phpIPAM that answers with the files in tests/fixtures/phpipam.
 *
 * @param  array<string, mixed>  $instead  other answers by path: "vlan" => Http::response(...)
 */
function fakePhpIpam(array $instead = []): void
{
    $files = [
        'sections' => 'sections', 'sections/1/subnets' => 'subnets-1', 'sections/2/subnets' => 'subnets-2',
        'addresses/all' => 'addresses', 'addresses/tags' => 'tags', 'vlan' => 'vlan', 'l2domains' => 'l2domains',
        'vrf' => 'vrf', 'devices' => 'devices', 'tools/nat' => 'nat',
    ];

    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($files, $instead) {
        $path = trim((string) str((string) parse_url($request->url(), PHP_URL_PATH))->after('/api/ispgrid/'), '/');

        return value($instead[$path] ?? Http::response(phpIpamFile($files[$path] ?? throw new InvalidArgumentException("No answer for {$request->url()}"))));
    });
}

/**
 * @return array<string, mixed>
 */
function phpIpamFile(string $name): array
{
    return json_decode((string) file_get_contents(__DIR__."/fixtures/phpipam/{$name}.json"), true);
}

/**
 * phpIPAM's way to say no: the code is in the answer and in the status.
 */
function phpIpamSaysNo(int $code, string $message): mixed
{
    return Http::response(['code' => $code, 'success' => false, 'message' => $message, 'time' => 0.01], $code);
}
