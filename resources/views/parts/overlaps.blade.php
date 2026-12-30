{{-- IP ranges of ISPGrid that are also in another section: $overlaps of Overlap, $mayEdit, $link to the page Sections. --}}
@if ($overlaps !== [])
    <x-ui.alert variant="warning">
        <p class="font-medium">{{ __('ISPGrid can give these addresses to customers, but they are also written down in IPAM.') }}</p>
        <ul class="grid grid-cols-1 gap-1">
            @foreach ($overlaps as $overlap)
                <li wire:key="overlap-{{ $overlap->range->id }}-{{ $overlap->section->id }}">
                    <span dir="ltr" class="font-mono break-all">{{ $overlap->span }}</span>
                    {{ $overlap->range->name }},
                    <a href="{{ $overlap->href() }}" wire:navigate class="font-medium underline underline-offset-4">{{ $overlap->section->name }}</a>@if ($overlap->addresses > 0): {{ trans_choice(':count address written down|:count addresses written down', $overlap->addresses, ['count' => number_format($overlap->addresses)]) }}@endif
                </li>
            @endforeach
        </ul>
        @if ($mayEdit)
            <p>
                {{ __('IPAM compares addresses within one section only. Show ISPGrid\'s ranges in the section named here, and each address that is in both is marked ":check".', ['check' => __('Check')]) }}
                @if ($link)
                    <a href="{{ route('ipam.sections') }}" wire:navigate class="font-medium underline underline-offset-4">{{ __('Sections') }}</a>
                @endif
            </p>
        @endif
    </x-ui.alert>
@endif
