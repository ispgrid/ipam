<?php

namespace Ispgrid\Ipam;

use App\Support\Permissions;

/**
 * The add-on's permission boxes. None is given to a role on install: Admin has every box, and operators tick the
 * rest on Roles. A new box also gets its row in a migration.
 */
final class Abilities
{
    public const VIEW = 'view-ipam';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::VIEW];
    }

    public static function register(Permissions $permissions): void
    {
        $permissions->register(self::VIEW, fn (): string => __('View IPAM'), fn (): string => __('Network'));
    }
}
