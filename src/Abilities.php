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

    public const EDIT = 'edit-ipam';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::VIEW, self::EDIT];
    }

    /**
     * View IPAM ticks ISPGrid's own network box too, because the pages show ISPGrid's IP ranges.
     */
    public static function register(Permissions $permissions): void
    {
        $area = fn (): string => __('Network');

        $permissions->register(self::VIEW, fn (): string => __('View IPAM'), $area, 'view-network');
        $permissions->register(self::EDIT, fn (): string => __('Edit IPAM'), $area, self::VIEW);
    }
}
