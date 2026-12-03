<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A persisted system setting. Values are stored as text and decoded by
 * App\Services\Settings\SettingsService according to the setting's type;
 * definitions and defaults live in config/erp.php ("settings").
 *
 * Read and write settings only through SettingsService (or the setting()
 * helper) so the cache stays consistent and changes are audited.
 *
 * @property int $id
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property string $type
 * @property bool $is_public
 */
class Setting extends Model
{
    public const TYPE_STRING = 'string';

    public const TYPE_INTEGER = 'integer';

    public const TYPE_DECIMAL = 'decimal';

    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_JSON = 'json';

    public const TYPE_FILE = 'file';

    public const TYPES = [
        self::TYPE_STRING,
        self::TYPE_INTEGER,
        self::TYPE_DECIMAL,
        self::TYPE_BOOLEAN,
        self::TYPE_JSON,
        self::TYPE_FILE,
    ];

    protected $fillable = ['group', 'key', 'value', 'type', 'is_public'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }
}
