<section class="grid grid-cols-1 gap-6">
    @include('ipam::parts.style')

    <div>
        <x-ui.link href="{{ route('ipam.index') }}" wire:navigate class="text-sm">{{ __('IPAM') }}</x-ui.link>
        <x-ui.heading level="1" size="xl" class="mt-1">{{ __('Bring data over from phpIPAM') }}</x-ui.heading>
        <x-ui.text muted class="mt-1">{{ __('phpIPAM is only read, never changed. It can keep running until you are happy.') }}</x-ui.text>
    </div>

    <ol class="ipam-steps text-sm">
        @foreach ($this->steps as $key => $label)
            <li @if ($key === $step) aria-current="step" @endif @class([
                'border-deep-green font-medium dark:border-signal' => $key === $step,
                'border-zinc-200 text-zinc-600 dark:border-zinc-700 dark:text-zinc-400' => $key !== $step,
            ])>{{ $label }}</li>
        @endforeach
    </ol>

    @if ($step === 'look' && $this->plan !== null)
        @if ($this->plan->addsNothing())
            <x-ui.alert variant="success">{{ __('Everything is already here.') }}</x-ui.alert>
        @else
            <x-ui.alert>{{ __('Nothing is saved yet.') }}</x-ui.alert>
        @endif

        <div class="ipam-counts">
            @foreach ($this->counts as $count)
                <x-ui.stat compact :label="$count['label']" :value="number_format($count['new'])" :hint="$count['present'] > 0 ? __(':count already here', ['count' => number_format($count['present'])]) : null" />
            @endforeach
        </div>

        @if ($this->plan->look !== [])
            <div class="grid grid-cols-1 gap-3">
                <x-ui.heading size="lg">{{ __('Please look at these :count', ['count' => number_format(count($this->plan->look))]) }}</x-ui.heading>
                <div class="ipam-split ipam-scroll divide-y divide-zinc-200 overflow-y-auto rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900" tabindex="0">
                    @foreach ($this->plan->look as $row)
                        <div wire:key="look-{{ $loop->index }}" class="ipam-row">
                            <span dir="auto" class="font-medium">{{ $row['what'] }}</span>
                            <span>{{ $row['why'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-1">
            <x-ui.text muted>{{ __('Not copied: users, scan results, DNS, racks, circuits and folders. The blocks inside folders are copied.') }}</x-ui.text>
            @if ($this->forwardsPorts)
                <x-ui.text muted>{{ __('phpIPAM does not say whether a port forward is TCP or UDP, so both are set.') }}</x-ui.text>
            @endif
        </div>

        <div class="flex flex-wrap gap-2">
            @unless ($this->plan->addsNothing())
                <x-ui.button wire:click="copy" wire:loading.attr="disabled" wire:target="copy">{{ __('Copy to ISPGrid') }}</x-ui.button>
            @endunless
            <x-ui.button variant="secondary" wire:click="back">{{ __('Back') }}</x-ui.button>
        </div>
    @elseif ($step === 'copy')
        <x-ui.alert variant="success">{{ $this->copiedText }}</x-ui.alert>

        @include('ipam::parts.overlaps', ['overlaps' => $this->overlaps, 'mayEdit' => true, 'link' => false])

        <div class="grid grid-cols-1 gap-1">
            @if ($this->rangesSection !== null)
                <x-ui.text>
                    {{ __('ISPGrid\'s ranges show in the section :name.', ['name' => $this->rangesSection]) }}
                    <x-ui.link href="{{ route('ipam.sections') }}" wire:navigate>{{ __('Choose another section') }}</x-ui.link>
                </x-ui.text>
            @endif
            <x-ui.text muted>{{ __('Changed something in phpIPAM since? Run it again: it adds only what is missing and overwrites nothing.') }}</x-ui.text>
        </div>

        <div class="flex flex-wrap gap-2">
            <x-ui.button href="{{ route('ipam.index') }}" wire:navigate>{{ __('See the blocks') }}</x-ui.button>
            <x-ui.button variant="secondary" wire:click="back">{{ __('Read again') }}</x-ui.button>
        </div>
    @else
        @if ($problem !== '')
            <x-ui.alert variant="danger">{{ $problem }}</x-ui.alert>
        @elseif ($step === 'look')
            <x-ui.alert variant="danger">{{ __('Too much time has passed. Read phpIPAM again.') }}</x-ui.alert>
        @endif

        <x-ui.card>
            <form wire:submit="read" class="grid grid-cols-1 gap-5">
                <x-ui.input wire:model="url" type="url" :label="__('Address of phpIPAM')" :description="__('It must open with https.')" placeholder="https://ipam.example.net" maxlength="255" class="font-mono" autocomplete="off" spellcheck="false" required />
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-ui.input wire:model="appId" :label="__('App id')" :description="__('In phpIPAM: Administration, API. Read permission is enough. App security: SSL with App code token.')" maxlength="64" dir="ltr" class="font-mono" autocomplete="off" spellcheck="false" required />
                    <x-ui.input wire:model="code" type="password" :label="__('App code')" :description="__('Used for this copy only. Never stored.')" maxlength="255" dir="ltr" autocomplete="new-password" required />
                </div>
                <x-ui.checkbox wire:model="selfSigned" :label="__('Accept its own certificate')" :description="__('For a phpIPAM that made its certificate itself.')" />

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="read">{{ __('Read phpIPAM') }}</x-ui.button>
                    <x-ui.text muted wire:loading wire:target="read">{{ __('Reading. This can take a minute.') }}</x-ui.text>
                </div>
            </form>
        </x-ui.card>
    @endif
</section>
