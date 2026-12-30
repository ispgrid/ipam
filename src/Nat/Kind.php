<?php

namespace Ispgrid\Ipam\Nat;

enum Kind: string
{
    case OneToOne = 'one-to-one';
    case ManyBehindOne = 'many-behind-one';
    case PortForward = 'port-forward';

    /**
     * In English, as the history keeps it.
     */
    public function name(): string
    {
        return match ($this) {
            self::OneToOne => 'One to one',
            self::ManyBehindOne => 'Many behind one',
            self::PortForward => 'Port forward',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::OneToOne => __('One to one'),
            self::ManyBehindOne => __('Many behind one'),
            self::PortForward => __('Port forward'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::OneToOne => 'blue',
            self::ManyBehindOne => 'zinc',
            self::PortForward => 'green',
        };
    }

    /**
     * What the form says under the private side.
     */
    public function privateHint(): string
    {
        return match ($this) {
            self::OneToOne => __('One address or a whole block'),
            self::ManyBehindOne => __('One or more blocks, with commas between them'),
            self::PortForward => __('Where it goes to'),
        };
    }

    /**
     * What the form says under the public side.
     */
    public function publicHint(): string
    {
        return match ($this) {
            self::OneToOne => __('The same size as the private side'),
            self::ManyBehindOne => __('One or more addresses, or a range such as 203.0.113.90-203.0.113.95'),
            self::PortForward => __('The address people connect to'),
        };
    }
}
