<?php

namespace Ispgrid\Ipam\Import;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Reads everything the import needs from phpIPAM's API, with an app code. It only ever asks: phpIPAM is not changed.
 *
 * @phpstan-type Rows list<array<string, mixed>>
 * @phpstan-type Read array{sections: Rows, blocks: Rows, addresses: iterable<array<string, mixed>>, vlans: Rows, places: Rows, vrfs: Rows, devices: Rows, states: Rows, nats: Rows, missing: list<string>}
 */
final readonly class PhpIpam
{
    /**
     * The pages of phpIPAM that staff may have open when they copy its address.
     */
    private const PAGES = '~/(?:index\.php|api|login|dashboard|administration|subnets)(?:/.*)?$~i';

    /**
     * One row in a list of rows, as it is written: { ... }, also with other brackets or text in it.
     */
    private const ROW = '/\G[\s,\[]*+(\{(?:[^{}"]++|"(?:[^"\\\\]++|\\\\.)*+"|(?1))*+\})/s';

    private SensitiveParameterValue $code;

    public function __construct(private string $url, private string $appId, #[SensitiveParameter] string $code, private bool $selfSigned)
    {
        $this->code = new SensitiveParameterValue($code);
    }

    /**
     * The addresses can be read once, one after the other: there can be too many to hold them all.
     *
     * @return Read
     *
     * @throws PhpIpamError
     */
    public function read(): array
    {
        $sections = $this->rows('sections/');
        $blocks = [];

        foreach ($sections as $section) {
            array_push($blocks, ...$this->rows('sections/'.(int) ($section['id'] ?? 0).'/subnets/'));
        }

        $nats = $this->ask('tools/nat/');

        return [
            'sections' => $sections,
            'blocks' => $blocks,
            'addresses' => $this->ask('addresses/all/') ?? $this->addressesOf($blocks),
            'vlans' => $this->withId($this->rows('vlan/'), 'vlanId'),
            'places' => $this->rows('l2domains/'),
            'vrfs' => $this->withId($this->rows('vrf/'), 'vrfId'),
            'devices' => $this->rows('devices/'),
            'states' => [...$this->ask('addresses/tags/') ?? []],
            'nats' => [...$nats ?? []],
            'missing' => $nats === null ? ['NAT'] : [],
        ];
    }

    /**
     * An older phpIPAM gives addresses only block by block.
     *
     * @param  Rows  $blocks
     * @return Generator<int, array<string, mixed>>
     */
    private function addressesOf(array $blocks): Generator
    {
        foreach ($blocks as $block) {
            if ((int) ($block['isFolder'] ?? 0) === 0) {
                yield from $this->rows('subnets/'.(int) ($block['id'] ?? 0).'/addresses/');
            }
        }
    }

    /**
     * @param  Rows  $rows
     * @return Rows
     */
    private function withId(array $rows, string $key): array
    {
        return array_map(fn (array $row): array => ['id' => $row[$key] ?? $row['id'] ?? null] + $row, $rows);
    }

    /**
     * @return Rows
     */
    private function rows(string $path): array
    {
        return [...$this->ask($path) ?? throw $this->error(400, '')];
    }

    /**
     * The rows phpIPAM has there, none when it says "not found", or null when this phpIPAM does not know the question.
     *
     * @return ?Generator<int, array<string, mixed>>
     */
    private function ask(string $path): ?Generator
    {
        $body = $this->get($path)->body();
        $data = preg_match('/"data"\s*:\s*(?=[\[{])/', $body, $found, PREG_OFFSET_CAPTURE) === 1 ? $found[0][1] + strlen($found[0][0]) : null;
        // Without the data, which can be too large to read at once.
        $answer = json_validate($body) ? json_decode($data === null ? $body : substr($body, 0, $data).'null}', true) : null;

        if (! is_array($answer) || ! is_numeric($answer['code'] ?? null)) {
            throw new PhpIpamError(__('This address gives a web page, not data. Write the address that opens phpIPAM.'));
        }

        $code = (int) $answer['code'];
        $message = is_string($answer['message'] ?? null) ? $answer['message'] : '';

        if ($code === 404 || ($code === 400 && ! str_contains($message, 'application id'))) {
            return $code === 404 ? $this->each('[]') : null;
        }

        if ($code !== 200) {
            throw $this->error($code, $message);
        }

        return $data === null ? $this->each('[]') : $this->each($body, $data);
    }

    /**
     * The rows of the list that starts here, or the one row.
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function each(string $json, int $at = 0): Generator
    {
        $isList = $json[$at] === '[';

        while (preg_match(self::ROW, $json, $found, 0, $at) === 1) {
            $at += strlen($found[0]);
            $row = json_decode($found[1], true);
            array_walk_recursive($row, function (mixed &$value): void {
                // phpIPAM gives text as it stands in a web page: "R&amp;D".
                $value = is_string($value) ? html_entity_decode($value, ENT_QUOTES | ENT_HTML5) : $value;
            });

            yield $row;
        }

        if ($isList && preg_match('/\G[\s,\[]*+\]/', $json, $found, 0, $at) !== 1) {
            throw new PhpIpamError(__('phpIPAM gave a list that cannot be read. Nothing was saved.'));
        }
    }

    private function get(string $path): Response
    {
        $url = "{$this->base()}/api/".rawurlencode($this->appId)."/{$path}";

        try {
            return Http::withHeaders(['token' => (string) $this->code->getValue()])
                ->acceptJson()
                ->withOptions(['verify' => ! $this->selfSigned])
                ->withoutRedirecting()
                ->connectTimeout(10)
                // A phpIPAM with many thousands of addresses needs a while.
                ->timeout(120)
                ->get($url);
        } catch (ConnectionException $failure) {
            $problem = preg_match('/cURL error (\d+)/', $failure->getMessage(), $found) === 1 ? (int) $found[1] : 0;
        }

        // The failure itself is not passed on: it may hold the request.
        throw new PhpIpamError(match ($problem) {
            CURLE_OPERATION_TIMEOUTED => __('phpIPAM did not answer in time. Try again.'),
            CURLE_SSL_CACERT, CURLE_SSL_PEER_CERTIFICATE => __('The certificate of phpIPAM is not trusted. If it made the certificate itself, tick the box below.'),
            default => __('phpIPAM cannot be reached at this address.'),
        });
    }

    /**
     * Where phpIPAM is, without the page that was open: https://example.net/phpipam
     */
    private function base(): string
    {
        $parts = parse_url(trim($this->url));

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            throw new PhpIpamError(__('phpIPAM gives its data only over https. Open it with https first.'));
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new PhpIpamError(__('Write the address without a login.'));
        }

        $path = rtrim((string) preg_replace(self::PAGES, '', $parts['path'] ?? ''), '/');

        return "https://{$parts['host']}".(isset($parts['port']) ? ":{$parts['port']}" : '').$path;
    }

    private function error(int $code, string $message): PhpIpamError
    {
        return new PhpIpamError(match (true) {
            $code === 400 && str_contains($message, 'application id') => __('phpIPAM does not know this app id. Check it under Administration, API.'),
            $code === 401, $code === 403, str_contains($message, 'enc_request') => __('phpIPAM refused the app code. Its app must have the security "SSL with App code token".'),
            $code === 503 && str_contains($message, 'SSL') => __('phpIPAM does not see that you use https. Its web server or proxy has to tell it.'),
            $code === 503 && str_contains($message, 'disabled') => __('The API of phpIPAM is switched off. Switch it on in phpIPAM\'s settings.'),
            default => __('phpIPAM answered with error :code. Nothing was saved.', ['code' => $code]),
        });
    }
}
