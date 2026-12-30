<section class="grid grid-cols-1 gap-6">
    @include('ipam::parts.style')

    <div>
        <x-ui.link href="{{ route('ipam.index') }}" wire:navigate class="text-sm">{{ __('IPAM') }}</x-ui.link>
        <div class="mt-1 flex flex-wrap items-start justify-between gap-4">
            <div>
                <x-ui.heading level="1" size="xl">{{ __('Sections') }}</x-ui.heading>
                <x-ui.text muted class="mt-1">{{ __('Each section is a separate world, so two POPs can both use 10.0.0.0/24.') }}</x-ui.text>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-ui.button variant="secondary" href="{{ route('ipam.import') }}" wire:navigate>{{ __('Bring data over from phpIPAM') }}</x-ui.button>
                <x-ui.button icon="plus" wire:click="create">{{ __('Add section') }}</x-ui.button>
            </div>
        </div>
    </div>

    @include('ipam::parts.overlaps', ['overlaps' => $this->overlaps, 'mayEdit' => true, 'link' => false])

    @if ($this->sections->count() > 1)
        <div class="max-w-sm">
            <x-ui.select
                name="ranges"
                wire:change="showRanges($event.target.value)"
                :label="__('Show ISPGrid\'s IP ranges in')"
                :options="$this->sections->pluck('name', 'id')->all()"
                :selected="$this->sections->firstWhere('is_ispgrid', true)?->id"
                :description="__('IPAM compares them with your records in this section only.')"
            />
        </div>
    @endif

    <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
        @foreach ($this->sections as $section)
            <div wire:key="section-{{ $section->id }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                <span class="flex flex-wrap items-baseline gap-2">
                    <x-ui.link href="{{ route('ipam.index', ['section' => $section->id]) }}" wire:navigate>{{ $section->name }}</x-ui.link>
                    <span class="text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count block|:count blocks', $section->blocks_count, ['count' => number_format($section->blocks_count)]) }}</span>
                    @if ($section->is_ispgrid && $loop->count > 1)
                        <x-ui.badge color="green">ISPGrid</x-ui.badge>
                    @endif
                </span>
                <span class="flex gap-1">
                    <x-ui.button size="sm" variant="ghost" wire:click="edit({{ $section->id }})">{{ __('Rename') }}</x-ui.button>
                    <x-ui.button
                        size="sm"
                        variant="ghost"
                        icon="trash"
                        class="text-red-600 dark:text-red-400"
                        wire:click="delete({{ $section->id }})"
                        wire:confirm="{{ __('Delete the section :name?', ['name' => $section->name]) }}"
                    >{{ __('Delete') }}</x-ui.button>
                </span>
            </div>
        @endforeach
    </div>

    <x-ui.modal name="ipam-section-form">
        <form wire:submit="save" class="grid grid-cols-1 gap-5">
            <x-ui.heading size="lg">{{ $editingId === null ? __('Add section') : __('Rename section') }}</x-ui.heading>
            <x-ui.input wire:model="name" :label="__('Name')" maxlength="60" required autocomplete="off" />

            <div class="flex justify-end gap-2">
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</section>
