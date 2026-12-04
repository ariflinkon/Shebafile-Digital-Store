<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\ReviewSettings;
use App\Filament\Resources\ProductQuestions\Pages\ManageProductQuestions;
use App\Filament\Resources\Reviews\Pages\ManageReviews;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\User;
use App\Notifications\QuestionAnswered;
use App\Services\Checkout\PaymentService;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewsWishlistTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->product = Product::create(['name' => ['bn' => 'ইনভয়েস অ্যাপ', 'en' => 'Invoice app'], 'slug' => 'invoice-app', 'status' => 'published', 'regular_price' => 1000]);
    }

    protected function buyer(string $name = 'Karim Ahmed'): User
    {
        $user = $this->makeUser('customer', ['name' => $name]);
        $order = Order::create(['status' => 'pending', 'total' => 1000, 'user_id' => $user->id, 'customer_email' => $user->email, 'customer_name' => $name]);
        $order->items()->create(['product_id' => $this->product->id, 'name' => 'Invoice app', 'quantity' => 1, 'unit_price' => 1000, 'total' => 1000]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN'.$order->id);

        return $user;
    }

    protected function admin(string $role = 'admin'): User
    {
        $admin = $this->makeUser($role);
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        return $admin;
    }

    public function test_only_buyers_can_review_and_reviews_wait_for_approval(): void
    {
        $this->post('/product/invoice-app/reviews', ['rating' => 5])->assertRedirect(route('login'));

        $stranger = $this->makeUser('customer');
        $this->actingAs($stranger)->from('/product/invoice-app')
            ->post('/product/invoice-app/reviews', ['rating' => 5, 'body' => 'Great'])->assertSessionHasErrors('rating');
        $this->assertSame(0, Review::count());

        $buyer = $this->buyer();
        $this->actingAs($buyer)->postJson('/product/invoice-app/reviews', ['rating' => 4, 'title' => 'Works', 'body' => 'Saved me hours'])
            ->assertOk()->assertJson(['status' => 'pending']);
        $review = Review::sole();
        $this->assertTrue($review->verified_purchase);
        $this->assertNotNull($review->order_id);
        $this->assertSame(0, $this->product->fresh()->rating_count);

        // Not shown until approved.
        $this->getJson('/product/invoice-app/reviews')->assertOk()->assertJsonCount(0, 'data');
        $review->update(['status' => 'approved']);
        $this->assertSame(1, $this->product->fresh()->rating_count);
        $this->assertEquals(4.0, $this->product->fresh()->rating_avg);
        $this->getJson('/product/invoice-app/reviews')->assertOk()
            ->assertJsonPath('data.0.name', 'Karim A.')->assertJsonPath('data.0.verified', true)
            ->assertJsonPath('distribution.4', 1)->assertJsonPath('count', 1);

        // Editing the review is allowed once per product and sends it back for approval.
        $this->actingAs($buyer)->postJson('/product/invoice-app/reviews', ['rating' => 2])->assertOk();
        $this->assertSame(1, Review::count());
        $this->assertSame('pending', $review->fresh()->status);
        $this->assertSame(0, $this->product->fresh()->rating_count);
    }

    public function test_auto_approve_and_open_reviews_settings(): void
    {
        app(Settings::class)->setGroup('reviews', ['buyers_only' => false, 'auto_approve' => true, 'auto_approve_min_rating' => 4]);

        // Not a buyer: allowed to review, but never auto-approved.
        $this->actingAs($this->makeUser('customer'))->postJson('/product/invoice-app/reviews', ['rating' => 5])->assertJson(['status' => 'pending']);
        $this->actingAs($this->buyer('Rahim'))->postJson('/product/invoice-app/reviews', ['rating' => 5])->assertJson(['status' => 'approved']);
        $this->actingAs($this->buyer('Salma'))->postJson('/product/invoice-app/reviews', ['rating' => 3])->assertJson(['status' => 'pending']);
        $this->assertSame(1, $this->product->fresh()->rating_count);

        $this->product->update(['allow_reviews' => false]);
        $this->actingAs($this->buyer('Nadia'))->postJson('/product/invoice-app/reviews', ['rating' => 5])->assertUnprocessable();
    }

    public function test_questions_are_asked_answered_and_emailed(): void
    {
        $this->post('/product/invoice-app/questions', ['question' => 'Does it work offline?', 'name' => 'Bot', 'email' => 'bot@example.com', 'website' => 'spam'])
            ->assertSessionHasErrors('website');
        $this->postJson('/product/invoice-app/questions', ['question' => 'Does it work offline?', 'name' => 'Rina Akter', 'email' => 'Rina@Example.com'])->assertOk();

        $question = ProductQuestion::sole();
        $this->assertSame('rina@example.com', $question->email);
        $this->assertSame('pending', $question->status);
        $this->getJson('/product/invoice-app/questions')->assertJsonCount(0, 'data');

        $this->admin();
        Livewire::test(ManageProductQuestions::class)
            ->callAction(TestAction::make('answer')->table($question), ['answer' => 'Yes, fully offline.', 'publish' => true])
            ->assertHasNoActionErrors();
        $this->assertSame('published', $question->fresh()->status);
        Notification::assertSentOnDemand(QuestionAnswered::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'rina@example.com');

        $this->getJson('/product/invoice-app/questions')->assertJsonPath('data.0.answer', 'Yes, fully offline.')->assertJsonPath('data.0.name', 'Rina');

        // Editing an answer does not e-mail the customer again.
        Livewire::test(ManageProductQuestions::class)
            ->callAction(TestAction::make('answer')->table($question), ['answer' => 'Yes, it works offline.', 'publish' => true]);
        Notification::assertSentOnDemandTimes(QuestionAnswered::class, 1);
    }

    public function test_wishlist_toggle(): void
    {
        $user = $this->makeUser('customer');
        $this->post('/wishlist/'.$this->product->id)->assertRedirect(route('login'));

        $this->actingAs($user)->postJson('/wishlist/'.$this->product->id)->assertOk()->assertJson(['saved' => true, 'count' => 1]);
        $this->assertTrue($user->wishlist()->whereKey($this->product->id)->exists());
        $this->actingAs($user)->postJson('/wishlist/'.$this->product->id)->assertJson(['saved' => false, 'count' => 0]);

        app(Settings::class)->setGroup('features', ['wishlist' => false]);
        $this->actingAs($user)->postJson('/wishlist/'.$this->product->id)->assertNotFound();
    }

    public function test_admin_moderates_reviews(): void
    {
        $review = Review::create(['product_id' => $this->product->id, 'user_id' => $this->buyer()->id, 'rating' => 5, 'body' => 'Excellent tool']);
        $this->admin();

        $this->get('/admin/reviews')->assertOk()->assertSee('Excellent tool');
        $this->get('/admin/product-questions')->assertOk();
        $this->get('/admin/settings/reviews')->assertOk();

        Livewire::test(ManageReviews::class)->callAction(TestAction::make('approve')->table($review))->assertHasNoActionErrors();
        $this->assertSame('approved', $review->fresh()->status);
        $this->assertSame(1, $this->product->fresh()->rating_count);

        Livewire::test(ManageReviews::class)
            ->callAction(TestAction::make('reply')->table($review), ['reply' => 'Thank you!'])->assertHasNoActionErrors();
        $this->assertSame('Thank you!', $review->fresh()->reply);
        $this->getJson('/product/invoice-app/reviews')->assertJsonPath('data.0.reply', 'Thank you!');

        Livewire::test(ManageReviews::class)->callAction(TestAction::make('reject')->table($review));
        $this->assertSame(0, $this->product->fresh()->rating_count);

        Livewire::test(ReviewSettings::class)->set('data.buyers_only', false)->call('save')->assertHasNoErrors();
        $this->assertFalse(setting('reviews.buyers_only'));
    }

    public function test_review_permissions(): void
    {
        $this->admin('content-editor');
        $this->get('/admin/reviews')->assertOk();
        $this->get('/admin/settings/reviews')->assertForbidden();
        $this->admin('support');
        $this->get('/admin/product-questions')->assertOk();
        $this->admin('accountant');
        $this->get('/admin/reviews')->assertForbidden();
    }
}
