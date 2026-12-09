<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * One lesson. Videos are embedded from YouTube (unlisted), Vimeo (private, domain-locked),
 * Bunny Stream (signed token URLs) or uploaded privately and streamed through a signed link.
 */
class CourseLesson extends Model
{
    public const TYPES = ['video', 'text', 'file'];

    public const PROVIDERS = ['youtube', 'vimeo', 'bunny', 'upload'];

    protected $fillable = [
        'product_id', 'section_id', 'title', 'type', 'content', 'video_provider', 'video_ref', 'duration_minutes',
        'product_file_id', 'is_preview', 'drip_days', 'is_published', 'sort',
    ];

    protected $attributes = ['type' => 'video', 'is_preview' => false, 'is_published' => true, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'content' => 'array',
            'is_preview' => 'boolean',
            'is_published' => 'boolean',
            'duration_minutes' => 'integer',
            'drip_days' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ProductFile::class, 'product_file_id');
    }

    /** When a dripped lesson opens for someone enrolled at $enrolledAt (null = open now). */
    public function opensAt(?CarbonInterface $enrolledAt): ?CarbonInterface
    {
        return $this->drip_days && $enrolledAt ? $enrolledAt->copy()->addDays($this->drip_days) : null;
    }

    public function isOpenFor(?CarbonInterface $enrolledAt): bool
    {
        $opens = $this->opensAt($enrolledAt);

        return $opens === null || $opens->isPast();
    }

    /** iframe URL for embedded players, or a signed streaming URL for uploads. */
    public function playerUrl(): ?string
    {
        $ref = trim((string) $this->video_ref);
        if ($this->type !== 'video' || $ref === '') {
            return null;
        }

        return match ($this->video_provider) {
            'youtube' => 'https://www.youtube-nocookie.com/embed/'.rawurlencode(self::youtubeId($ref)).'?rel=0&modestbranding=1',
            'vimeo' => 'https://player.vimeo.com/video/'.rawurlencode(self::vimeoId($ref)).'?dnt=1',
            'bunny' => $this->bunnyUrl($ref),
            'upload' => URL::temporarySignedRoute('learn.video', now()->addHours((int) setting('courses.video_link_hours', 4)), [
                'product' => $this->product->slug,
                'lesson' => $this->id,
            ]),
            default => null,
        };
    }

    /** Bunny Stream token authentication: sha256(token_key + video_id + expires). */
    protected function bunnyUrl(string $videoId): ?string
    {
        $library = setting('courses.bunny_library_id');
        if (! $library) {
            return null;
        }
        $url = 'https://iframe.mediadelivery.net/embed/'.rawurlencode((string) $library).'/'.rawurlencode($videoId);
        if ($key = setting('courses.bunny_token_key')) {
            $expires = now()->addHours((int) setting('courses.video_link_hours', 4))->timestamp;
            $url .= '?token='.hash('sha256', $key.$videoId.$expires).'&expires='.$expires;
        }

        return $url;
    }

    public static function youtubeId(string $ref): string
    {
        return preg_match('~(?:youtu\.be/|v=|embed/|shorts/)([A-Za-z0-9_-]{6,})~', $ref, $m) ? $m[1] : $ref;
    }

    public static function vimeoId(string $ref): string
    {
        return preg_match('~vimeo\.com/(?:video/)?(\d+)~', $ref, $m) ? $m[1] : $ref;
    }
}
