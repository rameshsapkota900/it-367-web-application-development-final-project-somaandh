<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One admin-editable booking rule (key → JSON value). Defaults live in config/laundry.php.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
