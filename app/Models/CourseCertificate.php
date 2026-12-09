<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Issued once when a student completes every lesson. Anyone can verify it by its code. */
class CourseCertificate extends Model
{
    protected $fillable = ['code', 'user_id', 'product_id', 'student_name', 'course_name', 'issued_at'];

    protected function casts(): array
    {
        return ['course_name' => 'array', 'issued_at' => 'datetime'];
    }

    public static function newCode(): string
    {
        do {
            $code = 'SFC-'.strtoupper(Str::random(10));
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
