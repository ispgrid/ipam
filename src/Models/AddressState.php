<?php

namespace Ispgrid\Ipam\Models;

/**
 * What a recorded address is. An address without a record is free, unless ISPGrid gives it to customers.
 */
enum AddressState: string
{
    case Used = 'used';
    case Reserved = 'reserved';
    case Gateway = 'gateway';

    public function label(): string
    {
        return match ($this) {
            self::Used => __('Used'),
            self::Reserved => __('Reserved'),
            self::Gateway => __('Gateway'),
        };
    }
}
