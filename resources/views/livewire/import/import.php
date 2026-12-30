<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\Import\ImportPlan;
use Ispgrid\Ipam\Import\Mapper;
use Ispgrid\Ipam\Import\PhpIpam;
use Ispgrid\Ipam\Import\PhpIpamError;
use Ispgrid\Ipam\Import\RunImport;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Overlap;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Three steps: connect, look, copy. What was read waits in the cache for an hour, for this member of staff only and
 * without the app code.
 */
new #[Title('Bring data over from phpIPAM')] class extends Component
{
    use AuthorizesEveryRequest;

    public string $url = '';

    public string $appId = '';

    public string $code = '';

    public bool $selfSigned = false;

    #[Locked]
    public string $step = 'connect';

    #[Locked]
    public string $problem = '';

    /**
     * How many of each were copied.
     *
     * @var array<string, int>
     */
    #[Locked]
    public array $copied = [];

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::EDIT);
    }

    /**
     * What was read and waits to be copied.
     */
    #[Computed]
    public function plan(): ?ImportPlan
    {
        return $this->step === 'look' ? ImportPlan::unpack(Cache::get(self::waiting())) : null;
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function steps(): array
    {
        return ['connect' => __('1. Connect'), 'look' => __('2. Look'), 'copy' => __('3. Copy')];
    }

    /**
     * @return list<array{label: string, new: int, present: int}>
     */
    #[Computed]
    public function counts(): array
    {
        $labels = ['sections' => __('Sections'), 'blocks' => __('Blocks'), 'addresses' => __('Addresses'), 'vlans' => __('VLANs'), 'nats' => __('NAT')];

        return array_map(fn (string $kind, string $label): array => [
            'label' => $label,
            'new' => count($this->plan?->add[$kind] ?? []),
            'present' => $this->plan?->present[$kind] ?? 0,
        ], array_keys($labels), $labels);
    }

    #[Computed]
    public function forwardsPorts(): bool
    {
        return array_any($this->plan?->add['nats'] ?? [], fn (array $nat): bool => $nat['protocol'] !== null);
    }

    #[Computed]
    public function copiedText(): string
    {
        $many = fn (string $text, string $kind): string => trans_choice($text, $this->copied[$kind] ?? 0, ['count' => number_format($this->copied[$kind] ?? 0)]);

        return __('Copied: :sections, :blocks, :addresses, :vlans and :nats.', [
            'sections' => $many(':count section|:count sections', 'sections'),
            'blocks' => $many(':count block|:count blocks', 'blocks'),
            'addresses' => $many(':count address|:count addresses', 'addresses'),
            'vlans' => $many(':count VLAN|:count VLANs', 'vlans'),
            'nats' => $many(':count NAT entry|:count NAT entries', 'nats'),
        ]);
    }

    /**
     * The section with ISPGrid's IP ranges, when there is more than one to choose from.
     */
    #[Computed]
    public function rangesSection(): ?string
    {
        return Section::query()->count() > 1 ? Section::ispgrid()->name : null;
    }

    /**
     * @return list<Overlap>
     */
    #[Computed]
    public function overlaps(): array
    {
        return Overlap::all();
    }

    public function read(Mapper $mapper): void
    {
        $this->authorize(Abilities::EDIT);
        $this->problem = '';
        $this->validate([
            'url' => ['required', 'string', 'max:255'],
            'appId' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', 'max:255'],
        ], attributes: ['url' => __('Address of phpIPAM'), 'appId' => __('App id'), 'code' => __('App code')]);

        try {
            $plan = $mapper->plan((new PhpIpam($this->url, $this->appId, trim($this->code), $this->selfSigned))->read());
        } catch (PhpIpamError $error) {
            $this->problem = $error->getMessage();

            return;
        }

        if ($plan->isEmpty()) {
            $this->problem = __('phpIPAM gave nothing. Check that the app may read its sections.');

            return;
        }

        Cache::put(self::waiting(), $plan->pack(), now()->addHour());
        $this->reset('code');
        $this->step = 'look';
    }

    public function copy(RunImport $import): void
    {
        $this->authorize(Abilities::EDIT);
        $plan = $this->plan;
        // Taken out first, so a second click copies nothing twice.
        Cache::forget(self::waiting());

        if ($plan === null) {
            $this->startAgain(__('Too much time has passed. Read phpIPAM again.'));

            return;
        }

        try {
            $this->copied = $import->handle($plan);
            $this->step = 'copy';
        } catch (UniqueConstraintViolationException|UnexpectedValueException) {
            $this->startAgain(__('Somebody changed something here in the meantime. Nothing was saved. Read phpIPAM again.'));
        }
    }

    public function back(): void
    {
        Cache::forget(self::waiting());
        $this->startAgain();
    }

    private function startAgain(string $problem = ''): void
    {
        $this->reset('code', 'copied');
        $this->step = 'connect';
        $this->problem = $problem;
        unset($this->plan);
    }

    private static function waiting(): string
    {
        return 'ipam:import:'.auth()->id();
    }
};
