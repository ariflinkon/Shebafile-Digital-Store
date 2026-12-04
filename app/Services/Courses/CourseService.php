<?php

namespace App\Services\Courses;

use App\Models\CourseCertificate;
use App\Models\CourseLesson;
use App\Models\Entitlement;
use App\Models\LessonProgress;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;

/** Enrolment (= an active purchase), the lesson list, progress and certificates. */
class CourseService
{
    /** The purchase that gives this user the course, or null. The earliest one decides drip dates. */
    public function enrollment(?User $user, Product $product): ?Entitlement
    {
        if (! $user) {
            return null;
        }

        return Entitlement::query()->active()->ownedBy($user)->where('product_id', $product->id)->oldest('id')->first();
    }

    /** Published lessons in course order (by section, then lesson). */
    public function lessons(Product $product): Collection
    {
        $sectionOrder = $product->sections()->pluck('sort', 'id');

        return $product->lessons()->where('is_published', true)->with('section')->get()
            ->sort(fn (CourseLesson $a, CourseLesson $b) => $this->position($a, $sectionOrder) <=> $this->position($b, $sectionOrder))
            ->values();
    }

    /** Lessons without a section come first, then sections in order. */
    protected function position(CourseLesson $lesson, Collection $sectionOrder): array
    {
        return [$lesson->section_id ? 1 : 0, $sectionOrder[$lesson->section_id] ?? 0, $lesson->section_id ?? 0, $lesson->sort, $lesson->id];
    }

    /** Lessons grouped for the sidebar: [['section' => ?CourseSection, 'lessons' => Collection]]. */
    public function curriculum(Product $product): Collection
    {
        return $this->lessons($product)->groupBy(fn (CourseLesson $l) => $l->section_id ?? 0)
            ->map(fn (Collection $lessons) => ['section' => $lessons->first()->section, 'lessons' => $lessons])
            ->values();
    }

    /** @return array{completed: array<int>, total: int, done: int, percent: int} */
    public function progress(User $user, Product $product, ?Collection $lessons = null): array
    {
        $lessons ??= $this->lessons($product);
        $completed = LessonProgress::query()->where('user_id', $user->id)->where('product_id', $product->id)
            ->whereNotNull('completed_at')->pluck('lesson_id')->intersect($lessons->pluck('id'))->values()->all();
        $total = $lessons->count();
        $done = count($completed);

        return ['completed' => $completed, 'total' => $total, 'done' => $done, 'percent' => $total ? (int) floor($done * 100 / $total) : 0];
    }

    /** Where "Continue" goes: the first open lesson not completed yet (or the first lesson). */
    public function nextLesson(User $user, Product $product, Entitlement $enrollment): ?CourseLesson
    {
        $lessons = $this->lessons($product);
        $completed = $this->progress($user, $product, $lessons)['completed'];

        return $lessons->first(fn (CourseLesson $l) => ! in_array($l->id, $completed, true) && $l->isOpenFor($enrollment->created_at))
            ?? $lessons->first();
    }

    public function markViewed(User $user, CourseLesson $lesson): void
    {
        LessonProgress::query()->updateOrCreate(
            ['user_id' => $user->id, 'lesson_id' => $lesson->id],
            ['product_id' => $lesson->product_id, 'last_viewed_at' => now()],
        );
    }

    /** Mark done (or not done). Completing the last lesson issues the certificate. */
    public function setCompleted(User $user, CourseLesson $lesson, bool $completed = true): ?CourseCertificate
    {
        LessonProgress::query()->updateOrCreate(
            ['user_id' => $user->id, 'lesson_id' => $lesson->id],
            ['product_id' => $lesson->product_id, 'completed_at' => $completed ? now() : null],
        );

        return $completed ? $this->issueCertificateIfComplete($user, $lesson->product) : null;
    }

    public function issueCertificateIfComplete(User $user, Product $product): ?CourseCertificate
    {
        if (! $product->certificate_enabled || ! setting('courses.certificates', true)) {
            return null;
        }
        $progress = $this->progress($user, $product);
        if ($progress['total'] === 0 || $progress['done'] < $progress['total']) {
            return null;
        }

        return CourseCertificate::query()->firstOrCreate(
            ['user_id' => $user->id, 'product_id' => $product->id],
            ['code' => CourseCertificate::newCode(), 'student_name' => $user->name, 'course_name' => $product->name, 'issued_at' => now()],
        );
    }

    public function certificate(User $user, Product $product): ?CourseCertificate
    {
        return CourseCertificate::query()->where('user_id', $user->id)->where('product_id', $product->id)->first();
    }

    /** Courses this user is enrolled in, with progress. */
    public function myCourses(User $user): Collection
    {
        return Entitlement::query()->active()->ownedBy($user)
            ->whereHas('product', fn ($q) => $q->where('type', 'course'))
            ->with('product')->oldest('id')->get()->unique('product_id')
            ->map(fn (Entitlement $e) => [
                'entitlement' => $e,
                'product' => $e->product,
                'progress' => $this->progress($user, $e->product),
                'certificate' => $this->certificate($user, $e->product),
            ])->values();
    }
}
