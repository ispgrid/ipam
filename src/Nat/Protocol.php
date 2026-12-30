<?php

namespace Ispgrid\Ipam\Nat;

enum Protocol: string
{
    case Tcp = 'tcp';
    case Udp = 'udp';
    case Both = 'tcp/udp';

    /**
     * In English, as the history keeps it.
     */
    public function name(): string
    {
        return match ($this) {
            self::Tcp => 'TCP',
            self::Udp => 'UDP',
            self::Both => 'TCP and UDP',
        };
    }

    public function label(): string
    {
        return $this === self::Both ? __('TCP and UDP') : $this->name();
    }

    public function overlaps(self $other): bool
    {
        return $this === $other || $this === self::Both || $other === self::Both;
    }
}
