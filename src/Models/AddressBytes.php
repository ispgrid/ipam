<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Ispgrid\Ipam\Net\Address;

/**
 * Keeps an address as its bytes in the database.
 *
 * @implements CastsAttributes<Address, Address>
 */
final class AddressBytes implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): Address
    {
        return Address::fromBytes((string) $value);
    }

    /**
     * @param  Address  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return $value->bytes;
    }
}
