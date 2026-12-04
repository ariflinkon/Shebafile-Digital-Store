<?php

namespace App\Http\Controllers\Learn;

use App\Http\Controllers\Controller;
use App\Models\CourseCertificate;
use App\Models\CourseLesson;
use App\Models\Product;
use App\Services\Courses\CourseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The course player. Only enrolled students (an active purchase) see lessons;
 * lessons marked "free preview" are open to everyone.
 */
class CourseController extends Controller
{
    public function __construct(protected CourseService $courses) {}

    /** Account → My courses */
    public function index(Request $request): View
    {
        return view('account.courses', ['courses' => $this->courses->myCourses($request->user())]);
    }

    /** "Start / continue" → the next lesson. */
    public function start(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isCourse(), 404);
        $enrollment = $this->courses->enrollment($request->user(), $product);
        if (! $enrollment) {
            return redirect()->route('account.courses')->withErrors(['course' => __('learn.not_enrolled')]);
        }

        $next = $this->courses->nextLesson($request->user(), $product, $enrollment);
        if (! $next) {
            return redirect()->route('account.courses')->with('status', __('learn.no_lessons'));
        }

        return redirect()->route('learn.lesson', [$product->slug, $next->id]);
    }

    public function lesson(Request $request, Product $product, CourseLesson $lesson): View|RedirectResponse|Response
    {
        $this->ensureLessonOf($product, $lesson);
        $user = $request->user('web');
        $enrollment = $this->courses->enrollment($user, $product);

        if (! $enrollment && ! $lesson->is_preview) {
            if (! $user) {
                return redirect()->guest(route('login'));
            }

            return response()->view('learn.locked', ['product' => $product, 'reason' => 'not_enrolled'], 403);
        }
        if ($enrollment && ! $lesson->isOpenFor($enrollment->created_at)) {
            return response()->view('learn.locked', [
                'product' => $product,
                'reason' => 'drip',
                'opensAt' => $lesson->opensAt($enrollment->created_at),
            ], 403);
        }

        $lessons = $this->courses->lessons($product);
        $progress = $enrollment ? $this->courses->progress($user, $product, $lessons) : null;
        if ($enrollment) {
            $this->courses->markViewed($user, $lesson);
        }
        $index = $lessons->search(fn (CourseLesson $l) => $l->id === $lesson->id);

        return view('learn.lesson', [
            'product' => $product,
            'lesson' => $lesson->setRelation('product', $product)->load('file'),
            'curriculum' => $this->courses->curriculum($product),
            'enrollment' => $enrollment,
            'progress' => $progress,
            'previous' => $index > 0 ? $lessons[$index - 1] : null,
            'next' => $lessons[$index + 1] ?? null,
            'certificate' => $enrollment ? $this->courses->certificate($user, $product) : null,
            'watermark' => $enrollment && setting('courses.watermark', true) ? $user->email : null,
        ]);
    }

    public function complete(Request $request, Product $product, CourseLesson $lesson): RedirectResponse
    {
        $this->ensureLessonOf($product, $lesson);
        $enrollment = $this->courses->enrollment($request->user(), $product);
        abort_unless($enrollment && $lesson->isOpenFor($enrollment->created_at), 403);

        $done = $request->boolean('completed', true);
        $certificate = $this->courses->setCompleted($request->user(), $lesson, $done);

        if ($certificate && $certificate->wasRecentlyCreated) {
            return redirect()->route('certificate.show', $certificate)->with('status', __('learn.certificate_issued'));
        }
        $next = $done ? $this->courses->nextLesson($request->user(), $product, $enrollment) : null;

        return redirect()->route('learn.lesson', [$product->slug, $next && $next->id !== $lesson->id ? $next->id : $lesson->id])
            ->with('status', $done ? __('learn.marked_done') : __('learn.marked_not_done'));
    }

    /** Privately uploaded video, streamed (with seeking) through a signed, expiring link. */
    public function video(Request $request, Product $product, CourseLesson $lesson): Response
    {
        $this->ensureLessonOf($product, $lesson);
        abort_unless($lesson->video_provider === 'upload' && $lesson->video_ref, 404);
        abort_unless($lesson->is_preview || $this->courses->enrollment($request->user('web'), $product), 403);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($lesson->video_ref), 404);

        return response()->file($disk->path($lesson->video_ref), [
            'Content-Type' => $disk->mimeType($lesson->video_ref) ?: 'video/mp4',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** Public, printable certificate; the code lets anyone verify it. */
    public function certificate(CourseCertificate $certificate): View
    {
        return view('learn.certificate', ['certificate' => $certificate]);
    }

    protected function ensureLessonOf(Product $product, CourseLesson $lesson): void
    {
        abort_unless($product->isCourse() && $lesson->product_id === $product->id && $lesson->is_published, 404);
    }
}
