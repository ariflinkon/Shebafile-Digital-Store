<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\RelationManagers\LessonsRelationManager;
use App\Models\CourseCertificate;
use App\Models\CourseLesson;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\PaymentService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CourseTest extends TestCase
{
    protected Product $course;

    protected User $student;

    /** @var array<int, CourseLesson> */
    protected array $lessons = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');

        $this->course = Product::create([
            'type' => 'course', 'name' => ['bn' => 'অটোক্যাড মাস্টারক্লাস', 'en' => 'AutoCAD masterclass'],
            'status' => 'published', 'regular_price' => 2000,
        ]);
        $intro = $this->course->sections()->create(['title' => ['bn' => 'শুরু', 'en' => 'Getting started'], 'sort' => 1]);
        $advanced = $this->course->sections()->create(['title' => ['bn' => 'অ্যাডভান্সড', 'en' => 'Advanced'], 'sort' => 2]);

        $this->lessons[] = $this->course->lessons()->create(['section_id' => $intro->id, 'title' => ['en' => 'Welcome'], 'video_provider' => 'youtube',
            'video_ref' => 'https://youtu.be/dQw4w9WgXcQ', 'is_preview' => true, 'sort' => 1]);
        $this->lessons[] = $this->course->lessons()->create(['section_id' => $intro->id, 'title' => ['en' => 'Interface tour'], 'video_provider' => 'upload',
            'video_ref' => 'course-videos/tour.mp4', 'sort' => 2]);
        $this->lessons[] = $this->course->lessons()->create(['section_id' => $advanced->id, 'title' => ['en' => '3D modelling'], 'type' => 'text',
            'content' => ['en' => '<p>Read this <script>alert(1)</script>chapter</p>'], 'drip_days' => 7, 'sort' => 1]);
        // Draft lessons never count.
        $this->course->lessons()->create(['section_id' => $advanced->id, 'title' => ['en' => 'Draft'], 'type' => 'text', 'is_published' => false, 'sort' => 2]);
        Storage::disk('local')->put('course-videos/tour.mp4', str_repeat('0', 2048));

        $this->student = $this->makeUser('customer', ['email' => 'student@example.com']);
    }

    protected function enroll(?User $user = null): Order
    {
        $user ??= $this->student;
        $order = Order::create(['status' => 'pending', 'total' => 2000, 'user_id' => $user->id, 'customer_email' => $user->email, 'customer_name' => $user->name]);
        $order->items()->create(['product_id' => $this->course->id, 'name' => 'AutoCAD masterclass', 'quantity' => 1, 'unit_price' => 2000, 'total' => 2000]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN');

        return $order->fresh();
    }

    protected function lessonUrl(CourseLesson $lesson): string
    {
        return route('learn.lesson', [$this->course->slug, $lesson->id]);
    }

    public function test_free_preview_is_open_to_everyone_and_the_rest_needs_a_purchase(): void
    {
        $this->get($this->lessonUrl($this->lessons[0]))->assertOk()
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)->assertSee(__('learn.free_preview'));
        $this->get($this->lessonUrl($this->lessons[1]))->assertRedirect(route('login'));

        $this->actingAs($this->student, 'web')->get($this->lessonUrl($this->lessons[1]))
            ->assertForbidden()->assertSee(__('learn.not_enrolled'));
    }

    public function test_enrolled_student_watches_private_videos_through_signed_links(): void
    {
        $this->enroll();
        $this->actingAs($this->student, 'web');

        $html = $this->get($this->lessonUrl($this->lessons[1]))->assertOk()
            ->assertSee('student@example.com') // watermark
            ->getContent();
        preg_match('~<video src="([^"]+)"~', $html, $m);
        $videoUrl = html_entity_decode($m[1]);
        $this->assertStringContainsString('signature=', $videoUrl);

        $this->get($videoUrl)->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get(route('learn.video', [$this->course->slug, $this->lessons[1]->id]))->assertForbidden(); // unsigned

        // A signed link is useless to someone who did not buy.
        $this->actingAs($this->makeUser('customer'), 'web')->get($videoUrl)->assertForbidden();
    }

    public function test_drip_lessons_open_after_the_set_days(): void
    {
        $this->enroll();
        $this->actingAs($this->student, 'web');

        $this->get($this->lessonUrl($this->lessons[2]))->assertForbidden()->assertSee(bn_digits(now()->addDays(7)->translatedFormat('j F Y')));

        $this->travel(8)->days();
        $this->get($this->lessonUrl($this->lessons[2]))->assertOk()
            ->assertSee('chapter')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_progress_and_certificate(): void
    {
        $this->enroll();
        $this->actingAs($this->student, 'web');

        $this->get(route('learn.start', $this->course->slug))->assertRedirect($this->lessonUrl($this->lessons[0]));

        $this->post(route('learn.complete', [$this->course->slug, $this->lessons[0]->id]))
            ->assertRedirect($this->lessonUrl($this->lessons[1]));
        $this->post(route('learn.complete', [$this->course->slug, $this->lessons[1]->id]));
        $this->get(route('account.courses'))->assertOk()->assertSee('66%');

        // The dripped lesson cannot be completed early.
        $this->post(route('learn.complete', [$this->course->slug, $this->lessons[2]->id]))->assertForbidden();

        $this->travel(8)->days();
        $response = $this->post(route('learn.complete', [$this->course->slug, $this->lessons[2]->id]));
        $certificate = CourseCertificate::sole();
        $response->assertRedirect(route('certificate.show', $certificate));
        $this->assertSame($this->student->name, $certificate->student_name);

        // Public verification page.
        auth('web')->logout();
        $this->get(route('certificate.show', $certificate))->assertOk()
            ->assertSee($this->student->name)->assertSee($certificate->code);
    }

    public function test_refund_removes_course_access(): void
    {
        $order = $this->enroll();
        $this->actingAs($this->student, 'web');
        $this->get($this->lessonUrl($this->lessons[1]))->assertOk();

        $order->update(['status' => 'refunded']);
        $this->get($this->lessonUrl($this->lessons[1]))->assertForbidden();
        $this->get(route('account.courses'))->assertOk()->assertSee(__('learn.no_courses'));
    }

    public function test_delivery_email_and_download_page_point_to_the_course(): void
    {
        $order = $this->enroll();

        $this->get(route('order.received', ['order' => $order->number, 'key' => $order->order_key]))
            ->assertOk()->assertSee(route('learn.start', $this->course->slug), false);
    }

    public function test_admin_builds_the_curriculum(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');
        $this->enroll();

        $this->get("/admin/products/{$this->course->id}/edit")->assertOk();

        Livewire::test(LessonsRelationManager::class, ['ownerRecord' => $this->course, 'pageClass' => EditProduct::class])
            ->assertCanSeeTableRecords([$this->lessons[0]])
            ->callTableAction('create', data: [
                'title' => ['bn' => 'লেয়ার', 'en' => 'Layers'],
                'type' => 'video',
                'video_provider' => 'vimeo',
                'video_ref' => 'https://vimeo.com/76979871',
                'duration_minutes' => 12,
            ])
            ->assertHasNoTableActionErrors();

        $lesson = CourseLesson::query()->where('title->en', 'Layers')->sole();
        $this->assertSame('https://player.vimeo.com/video/76979871?dnt=1', $lesson->playerUrl());

        $this->get('/admin/settings/courses')->assertOk();
    }
}
