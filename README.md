# IPAM for ISPGrid

An add-on for [ISPGrid](https://github.com/ispgrid/ispgrid) for IP address management: a record of an ISP's IP blocks
and what each one is used for.

> [!WARNING]
> **In development: nothing to use yet.** The add-on has its menu entry, its permission and an empty page. There is no
> release, so do not install it on a server you need.

## What it does

- **A page of its own:** Add-ons, then IPAM. It is empty for now.
- **Permissions:** "View IPAM" and "Edit IPAM" on the Roles screen. Admin has both; no other role gets one on install.
- English, Hindi, Bengali, Portuguese (Brazil), Indonesian, Urdu and Arabic.

ISPGrid itself already keeps the IP ranges your customers get their static IPs from (Network, then IP ranges). This
add-on does not change them, and it does not decide which IP a customer gets.

## Development

It is developed against ISPGrid's `master` branch (v0.1.39 at the start). In an
[ISPGrid checkout](https://github.com/ispgrid/ispgrid) next to this repository:

```bash
cp composer.json composer.lock ../addon-backup/      # restore them when you are done
composer config repositories.ispgrid-ipam '{"type": "path", "url": "../ispgrid-ipam", "options": {"symlink": true}}'
composer require ispgrid/ipam:@dev
ISPGRID_ADDONS=on php vendor/bin/pest --test-directory=vendor/ispgrid/ipam/tests vendor/ispgrid/ipam/tests
vendor/bin/pint ../ispgrid-ipam/src ../ispgrid-ipam/config ../ispgrid-ipam/database ../ispgrid-ipam/routes ../ispgrid-ipam/tests ../ispgrid-ipam/resources
```

Do not commit the changed `composer.json` and `composer.lock` in the ISPGrid checkout. See
[Contributing](CONTRIBUTING.md) for the rules.

| Folder | What is in it |
|---|---|
| `src/` | The provider, which registers everything with ISPGrid, the permission names and the history |
| `src/Net/` | IPv4 and IPv6 arithmetic: addresses, blocks and first-to-last ranges |
| `src/Tree/` | Which block is inside which, how full each is and what is free |
| `src/Models/` | The records in the add-on's own database, `ispgrid_ipam` |
| `config/` | Where that database is, when it is not on ISPGrid's own server |
| `database/migrations/` | That database with its tables, and the permission rows |
| `resources/views/livewire/` | The pages: a class and a view next to it |
| `routes/` | The page addresses, all under `/ipam` |
| `lang/` | One file per language |
| `tests/` | Pest tests, run inside an ISPGrid checkout |

## Built with

Runs inside [ISPGrid](https://github.com/ispgrid/ispgrid) and uses what it is built with: [Laravel](https://laravel.com),
[Livewire](https://livewire.laravel.com), [Alpine.js](https://alpinejs.dev), [Tailwind CSS](https://tailwindcss.com) and
[Heroicons](https://heroicons.com).

Tests use [Pest](https://pestphp.com). Each project keeps its own licence; this add-on is not affiliated with or
endorsed by any of them.

## License

MIT
