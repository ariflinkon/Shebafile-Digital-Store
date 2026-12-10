<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One buyer e-mail given view access to one private Google Drive file or folder. */
class DriveGrant extends Model
{
    protected $fillable = ['entitlement_id', 'product_file_id', 'email', 'drive_id', 'permission_id', 'status', 'error', 'attempts'];

    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ProductFile::class, 'product_file_id');
    }
}
