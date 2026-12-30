{{-- Layout only, for what ISPGrid's built CSS has no classes for: the lines of the lists, as columns on a computer and
     stacked on a phone. Colors and text come from ISPGrid's classes. --}}
<style>
    .ipam-row { display: grid; gap: .25rem 1rem; align-items: center; padding: .625rem 1rem; }
    .ipam-row > * { min-width: 0; overflow-wrap: anywhere; }
    .ipam-in { padding-inline-start: calc(var(--depth, 0) * 1.375rem); }
    .ipam-tree > .ipam-row { grid-template-columns: minmax(0, 1.75fr) minmax(0, 1.4fr) 5.5rem minmax(0, 1.3fr); }
    .ipam-tree > .ipam-free > :nth-child(2) { grid-column: 2 / 4; }
    .ipam-addresses > .ipam-row { grid-template-columns: minmax(0, 1.3fr) 7.5rem minmax(0, 1.2fr) minmax(0, 1.5fr); }
    .ipam-vlans > .ipam-row { grid-template-columns: 4rem minmax(0, 1fr) minmax(0, 1.3fr) minmax(0, 2fr); }
    .ipam-nats > .ipam-row { grid-template-columns: 8.5rem minmax(0, 1.3fr) minmax(0, 1.6fr) minmax(0, 1.2fr); }
    .ipam-label { display: none; }
    .ipam-steps { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .375rem; }
    .ipam-steps > li { border-top-width: 3px; padding-top: .375rem; }
    .ipam-scroll { max-height: 26rem; }
    .ipam-counts { display: grid; grid-template-columns: repeat(auto-fit, minmax(8.5rem, 1fr)); gap: .75rem; }
    .ipam-found > .ipam-row { grid-template-columns: 5.5rem minmax(0, 1.2fr) minmax(0, 1.8fr); }
    .ipam-split > .ipam-row { grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); }

    @media (max-width: 47.99rem) {
        .ipam-row[data-head] { display: none; }
        .ipam-row[data-head] + .ipam-row { border-top-width: 0; }
        .ipam-in { padding-inline-start: calc(min(var(--depth, 0), 5) * .875rem); }
        .ipam-tree > .ipam-row { grid-template-columns: minmax(0, 1fr) auto; padding-inline-start: calc(1rem + min(var(--depth, 0), 5) * .875rem); }
        .ipam-tree > .ipam-row > .ipam-in { padding-inline-start: 0; }
        .ipam-tree > .ipam-row > :nth-child(2) { grid-area: 2 / 1 / 3 / 3; }
        .ipam-tree > .ipam-row > :nth-child(3) { grid-area: 1 / 2; }
        .ipam-tree > .ipam-row > :nth-child(4) { grid-area: 3 / 1 / 4 / 3; }
        .ipam-tree > .ipam-free > :nth-child(3) { grid-area: 3 / 1 / 4 / 3; }
        .ipam-tree > .ipam-row > :empty { display: none; }
        .ipam-addresses > .ipam-row { grid-template-columns: minmax(0, 1fr) auto; }
        .ipam-addresses > .ipam-row > :nth-child(n + 3) { grid-column: 1 / 3; }
        .ipam-addresses > .ipam-row > :empty { display: none; }
        .ipam-nats > .ipam-row { grid-template-columns: minmax(0, 1fr); }
        .ipam-label { display: block; }
        .ipam-found > .ipam-row { grid-template-columns: 4.5rem minmax(0, 1fr); }
        .ipam-found > .ipam-row > :nth-child(3) { grid-column: 2 / 3; }
        .ipam-vlans > .ipam-row { grid-template-columns: 4rem minmax(0, 1fr); }
        .ipam-vlans > .ipam-row > :nth-child(n + 3) { grid-column: 1 / 3; }
        .ipam-split > .ipam-row { grid-template-columns: minmax(0, 1fr); }
    }
</style>
