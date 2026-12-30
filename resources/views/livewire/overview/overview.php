<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use Ispgrid\Ipam\Abilities;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The add-on's first page. The logic lives here; the view next to it only shows what this class gives it.
 */
new #[Title('IPAM')] class extends Component
{
    use AuthorizesEveryRequest;

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    /**
     * Runs when the page opens and again on every later request of the open page.
     */
    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::VIEW);
    }
};
