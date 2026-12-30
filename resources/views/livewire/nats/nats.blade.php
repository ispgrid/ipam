<div class="grid grid-cols-1 gap-3">
    @if ($this->nats->isEmpty())
        <x-ui.card>
            <x-ui.text muted>{{ __('No NAT entries yet.') }}</x-ui.text>
        </x-ui.card>
    @else
        @include('ipam::parts.nats', ['nats' => $this->nats, 'mayEdit' => $this->mayEdit])
        {{ $this->nats->links() }}
    @endif

    <x-ui.text muted>{{ __('This is a record. It does not change the router.') }}</x-ui.text>

    @if ($this->mayEdit)
        <livewire:ipam::nat-form />
    @endif
</div>
