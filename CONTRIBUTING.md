# Contributing to IPAM

Thanks for helping. This add-on follows [ISPGrid's contributing guide](https://github.com/ispgrid/ispgrid/blob/master/CONTRIBUTING.md)
(its "Write an add-on" section covers what an add-on may and may not do) and its
[Code of Conduct](https://github.com/ispgrid/ispgrid/blob/master/CODE_OF_CONDUCT.md).

- Work on a branch from `master` (no `/` in branch names) and keep commits small with a short imperative subject.
- Run the tests in an ISPGrid checkout as described in the README's "Development" section, and run ISPGrid's
  `vendor/bin/pint` on the files you changed.
- Every UI string goes through `__()` and needs an entry in each `lang/*.json` file (hi, bn, pt_BR, id, ur and ar).
- Use only ISPGrid's public add-on API. If something is missing there, open an ISPGrid issue first.
- Never write FreeRADIUS's `rad*` tables or ISPGrid's own IP tables: which IP a customer gets is ISPGrid's decision.
- Use the documentation ranges in tests, examples and screenshots: `192.0.2.0/24`, `198.51.100.0/24`,
  `203.0.113.0/24` and `2001:db8::/32`. Never a real network.

Questions go to [ISPGrid's Discussions](https://github.com/ispgrid/ispgrid/discussions), bugs to this repository's
Issues, and security problems to private reporting (Security, then Report a vulnerability).
