<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row per settings group; `value` is a JSON document. Use App\Support\Settings to read/write. */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];
}
