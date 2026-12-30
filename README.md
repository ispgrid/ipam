# IPAM for ISPGrid

IP address management inside [ISPGrid](https://github.com/ispgrid/ispgrid): your IP blocks, single addresses, VLANs and
NAT in one place, next to the customers who use them. It takes over the data of a phpIPAM, so you need no extra server
for it.

> [!WARNING]
> **Not released yet.** Version 0.1.0 is being tested. Wait for it before you install this on a server you need.

<p align="center">
  <a href="art/screenshots/desktop-blocks.png"><img src="art/screenshots/desktop-blocks.png" alt="IPAM: blocks inside each other, with name, VLAN and how full each is, and the free space with a button to add a block there"></a><br>
  <sub>Every block inside its larger one, how full it is, and what is still free. All data in these pictures is made up.</sub>
</p>

<table>
  <tr>
    <td width="50%"><a href="art/screenshots/desktop-block.png"><img src="art/screenshots/desktop-block.png" alt="One block with its addresses, the free stretches and the next free address"></a><br><sub><b>One block:</b> its addresses, free stretches as one line, the next free one, and what NAT does with them.</sub></td>
    <td width="50%"><a href="art/screenshots/desktop-range.png"><img src="art/screenshots/desktop-range.png" alt="An IP range of ISPGrid with the customer of each static IP"></a><br><sub><b>Your customers' static IPs:</b> ISPGrid's own IP ranges appear by themselves, with a link to each customer.</sub></td>
  </tr>
  <tr>
    <td><a href="art/screenshots/desktop-nat.png"><img src="art/screenshots/desktop-nat.png" alt="NAT entries: many behind one, one to one and a port forward"></a><br><sub><b>NAT:</b> one to one, many behind one (CGNAT) and port forwards.</sub></td>
    <td><a href="art/screenshots/desktop-search.png"><img src="art/screenshots/desktop-search.png" alt="Search for one address: what it is, its block and its NAT entry"></a><br><sub><b>Search:</b> one box for an address, a name, a device, a VLAN or a customer.</sub></td>
  </tr>
  <tr>
    <td><a href="art/screenshots/desktop-add-block.png"><img src="art/screenshots/desktop-add-block.png" alt="Adding a block: choose a size and the first free place is filled in"></a><br><sub><b>Add a block:</b> choose a size, and the first free place is filled in.</sub></td>
    <td><a href="art/screenshots/desktop-address.png"><img src="art/screenshots/desktop-address.png" alt="The window of one address with its NAT entry and history"></a><br><sub><b>An address:</b> what it is, its NAT entries and who changed it.</sub></td>
  </tr>
  <tr>
    <td><a href="art/screenshots/desktop-vlans.png"><img src="art/screenshots/desktop-vlans.png" alt="VLANs with their place and the blocks on them"></a><br><sub><b>VLANs:</b> the same number can be in use at two places.</sub></td>
    <td><a href="art/screenshots/desktop-import.png"><img src="art/screenshots/desktop-import.png" alt="The import from phpIPAM: how many of each are new, and what to look at before copying"></a><br><sub><b>From phpIPAM:</b> look first, then copy. What does not fit is listed.</sub></td>
  </tr>
</table>

<p align="center">
  <img src="art/screenshots/phone-blocks.png" width="240" alt="The blocks on a phone">
  <img src="art/screenshots/phone-block.png" width="240" alt="One block on a phone">
  <img src="art/screenshots/phone-search.png" width="240" alt="Search on a phone, in dark mode">
</p>

## What it does

- **Blocks** of IPv4 and IPv6. You type 203.0.113.64/27, and it finds its place by itself: which block is inside which
  follows from the numbers. A block can have a name, a VLAN, a router and a note. A pool that a router hands out can be
  ticked "Used as a whole".
- **Addresses:** used, reserved or a gateway, with a name, a device and a note. The next free one is filled in.
- **ISPGrid's IP ranges and static IPs** (Network, then IP ranges) show up by themselves. They are read at that moment
  and never copied, so they cannot be out of date. IPAM refuses an address that ISPGrid could give to a customer: take it
  out on IP ranges first. If one was written down in both, it is marked "Check".
- **NAT** as a record: one to one, many behind one, and port forwards with their ports. Two forwards of the same port and
  protocol are refused. It does not change your router, and it does not log which customer used which port.
- **VLANs** by number and place, with the blocks on them.
- **Sections,** as in phpIPAM: the same private block can be in two sections, never twice in one. One section also shows
  ISPGrid's IP ranges, and you choose which. IPAM warns you when addresses of such a range are written down in another
  section.
- **History:** who changed what, on each block, address and NAT entry and in ISPGrid's Activity log.
- English, Hindi, Bengali, Portuguese (Brazil), Indonesian, Urdu and Arabic.

It does not decide which IP a customer gets: that stays in ISPGrid. It does not ping or scan your network.

## Coming from phpIPAM

Add-ons, IPAM, Sections, then "Bring data over from phpIPAM". phpIPAM is only read, never changed.

1. Your phpIPAM must open with **https**: its API gives data to an app code only over https. A certificate that it made
   itself is fine, tick the box for it.
2. In phpIPAM, switch the API on (Administration, phpIPAM settings), then make an app under Administration, API:
   permissions **Read**, security **SSL with App code token**.
3. Type the address, app id and app code into the page. You see how many of each are new and what needs a look. Nothing
   is saved until you press "Copy to ISPGrid", and then all of it or nothing.

Sections, blocks, addresses, VLANs and their domains, devices (as names) and NAT come over. MAC, owner, port and your own
fields go into the note. Blocks of a VRF get a section of their own. phpIPAM does not record whether a port forward is TCP
or UDP, so it becomes both. Users, scan results, DNS, racks and circuits are not copied.

Run it again whenever you like: it adds what is missing and overwrites nothing. The app code is not stored. Tested with
phpIPAM 1.9.5 and with up to 100,000 addresses.

## Permissions

| Box | Allows |
|---|---|
| View IPAM | Every page, read only (ticks "View NAS, pools, IP ranges and address lists" too) |
| Edit IPAM | Add, change and delete, and bring data over from phpIPAM (ticks View IPAM too) |

Admin has both, and no other role gets one on install: tick them on Roles. Customers' names show only to staff who
also have "View customers".

## Install

Needs ISPGrid 0.1.41 or newer to show its IP ranges and customers' static IPs. On an older one everything else works.

```bash
sudo ispgrid addon add ispgrid/ipam
```

Its data is in a database of its own, `ispgrid_ipam`, which the nightly backup keeps too. `sudo ispgrid addon remove
ispgrid/ipam` leaves the data, and `--delete-data` removes it.

## Development

It is developed against ISPGrid's `master` branch. In an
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
| `src/Nat/` | The kinds of NAT, ports, and what an entry must keep to |
| `src/Import/` | The import from phpIPAM: reading, planning and saving |
| `src/Models/` | The records in the add-on's own database, `ispgrid_ipam` |
| `config/` | Where that database is, when it is not on ISPGrid's own server |
| `database/migrations/` | That database with its tables, and the permission rows |
| `resources/views/livewire/` | The pages: a class and a view next to it |
| `routes/` | The page addresses, all under `/ipam` |
| `lang/` | One file per language |
| `art/` | The pictures on this page |
| `tests/` | Pest tests, run inside an ISPGrid checkout |

## Built with

Runs inside [ISPGrid](https://github.com/ispgrid/ispgrid) and uses what it is built with: [Laravel](https://laravel.com),
[Livewire](https://livewire.laravel.com), [Alpine.js](https://alpinejs.dev), [Tailwind CSS](https://tailwindcss.com) and
[Heroicons](https://heroicons.com).

Tests use [Pest](https://pestphp.com). Each project keeps its own licence; this add-on is not affiliated with or
endorsed by any of them, nor by [phpIPAM](https://phpipam.net), whose API the import reads. It holds no code of phpIPAM.

## License

MIT
