<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One platform-wide setting (System Settings). Read through App\Services\PlatformSettings. */
class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];
}
