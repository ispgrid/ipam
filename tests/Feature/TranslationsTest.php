<?php

use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Nat\Kind;

/*
| Every string this add-on shows has an entry in each language the panel offers, here or in core's own file.
| The languages come from core's config, so an add-on is checked against the languages of the core it runs on.
*/
it('ships every string it shows in every panel language', function () {
    $root = dirname(__DIR__, 2);
    // The history translates the names of a record's fields.
    $strings = ["ISPGrid's ranges", ...array_keys((new Block)->details()), 'Status', 'Device', 'Number', 'Place', ...array_keys((new Nat(['kind' => Kind::OneToOne]))->details())];

    foreach (['src', 'resources'] as $folder) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            preg_match_all("/(?:__|trans_choice|Title)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file->getPathname()), $matches);
            $strings = [...$strings, ...array_map(fn (string $s): string => stripslashes($s), $matches[1])];
        }
    }

    $read = fn (string $path): array => is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
    $missing = [];

    foreach (array_keys(config('app.locales')) as $locale) {
        if ($locale === 'en') {
            continue;
        }

        $known = array_merge($read(base_path("lang/{$locale}.json")), $read("{$root}/lang/{$locale}.json"));

        foreach (array_diff(array_unique($strings), array_keys($known)) as $string) {
            $missing[] = "{$locale}: {$string}";
        }
    }

    expect($missing)->toBe([]);
});
