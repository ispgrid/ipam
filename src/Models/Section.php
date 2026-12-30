<?php

namespace Ispgrid\Ipam\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A separate world of addresses: the same private block may be in two sections, never twice in one. One section also
 * shows the IP ranges of ISPGrid.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_ispgrid
 */
class Section extends Model
{
    protected $connection = 'ipam';

    protected $fillable = ['name', 'is_ispgrid'];

    /**
     * The section that shows the IP ranges of ISPGrid.
     */
    public static function ispgrid(): self
    {
        return self::query()->where('is_ispgrid', true)->sole();
    }

    public function getIsIspgridAttribute(mixed $value): bool
    {
        return (bool) $value;
    }

    /**
     * Kept as null instead of 0, so the unique index allows any number of other sections.
     */
    public function setIsIspgridAttribute(bool $value): void
    {
        $this->attributes['is_ispgrid'] = $value ? 1 : null;
    }
}
