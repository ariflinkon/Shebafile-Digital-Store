{{-- Product sales page: review-style layout, sticky buy box, inline checkout (ProductController::show). --}}
@extends('layouts.app')

@use('App\Support\Storefront')
@php
    $p = $product;
    $name = t($p->name);
    $price = $p->price();
    // Price tiers (license / version): the default tier is shown first; the picker swaps prices in place.
    $tiers = $p->variants->where('is_active', true)->values();
    $tier = $tiers->isNotEmpty() ? $p->defaultVariant() : null;
    $regular = $tier ? (float) $tier->regular_price : (float) $p->regular_price;
    $price = $tier ? $tier->price() : $price;
    $isFree = $price <= 0;
    $onSale = $tier ? $price < $regular : $p->isOnSale();
    $fmt = Storefront::moneyFormat();
    $saleEnds = $onSale && $p->sale_ends_at?->isFuture() && $p->sale_ends_at->diffInDays() < 30 ? $p->sale_ends_at : null;
    $preorder = $p->is_preorder && $p->available_at?->isFuture() ? $p->available_at : null;
    $isCourse = $p->isCourse();
    // Phase 14: "coming soon" products cannot be bought yet; pre-orders can. Both may collect a waitlist.
    $comingSoon = ! $p->isPurchasable();
    $waitlist = $p->acceptsWaitlist();
    $launch = $comingSoon && $p->published_at?->isFuture() ? $p->published_at : null;
    $passItems = $p->type === 'membership' && feature('membership') ? $p->membershipProducts()->take(12) : collect();
    $sections = $isCourse ? $p->sections->map(fn ($s) => ['title' => $s->title, 'lessons' => $s->lessons->where('is_published', true)->values()])->filter(fn ($s) => $s['lessons']->isNotEmpty())->values() : collect();
    $loose = $isCourse ? $lessons->where('is_published', true)->whereNull('section_id')->values() : collect();
    $lessonCount = $isCourse ? $lessons->where('is_published', true)->count() : 0;
    $duration = fn (int $min) => $min >= 60
        ? __('store.product.hours', ['count' => bn_digits(rtrim(rtrim(number_format($min / 60, 1), '0'), '.'))])
        : __('store.product.minutes', ['count' => bn_digits($min)]);
    $access = $p->access_type === 'limited' && $p->access_days ? __('store.product.days', ['count' => bn_digits($p->access_days)]) : __('store.product.lifetime');
    $files = $p->activeFiles;
    $together ??= collect();
    // Version history: each file row is a version; its changelog is {bn, en} text or a list of lines.
    $changes = $files->filter(fn ($f) => filled($f->changelog))->sortByDesc(fn ($f) => $f->released_at ?? $f->updated_at)->map(function ($f) {
        $log = $f->changelog;
        $lines = is_array($log) && array_is_list($log)
            ? array_map(fn ($l) => is_array($l) ? t($l['text'] ?? $l['notes'] ?? $l) : (string) $l, $log)
            : preg_split('/\R+/', trim(t($log)));
        return ['version' => $f->version, 'name' => $f->name, 'date' => $f->released_at, 'lines' => array_values(array_filter(array_map('trim', $lines)))];
    })->filter(fn ($c) => $c['lines'])->values();
    $sample = $p->sample_file ? \App\Models\Product::imageUrl($p->sample_file) : null;
    $userEmail = $user?->email;
    $bn = app()->getLocale() === 'bn';
    $date = fn ($d) => $bn ? bn_digits($d->locale('bn')->translatedFormat('j F Y')) : $d->format('j M Y');

    $includes = array_values(array_filter([
        $isCourse && $lessonCount ? ['video', __('store.product.lessons', ['count' => bn_digits($lessonCount)]).($minutes ? ' · '.$duration($minutes) : '')] : null,
        ! $isCourse && $files->count() ? ['dl', __('store.product.files', ['count' => bn_digits($files->count())])] : null,
        ['inf', $p->access_type === 'limited' && $p->access_days ? __('store.product.includes.limited', ['days' => bn_digits($p->access_days)]) : __('store.product.includes.access')],
        $p->certificate_enabled ? ['cert', __('store.product.includes.certificate')] : null,
        $p->has_license ? ['key', __('store.product.includes.license')] : null,
        ['mail', __('store.product.includes.email')],
    ]));

    $toc = array_filter([
        'glance' => __('store.product.glance'),
        'details' => $description !== '' || $blocks ? __('store.product.details') : null,
        'bundle' => $p->type === 'bundle' && $p->bundleProducts->isNotEmpty() ? __('store.product.bundle') : null,
        'pass' => $passItems->isNotEmpty() ? __('store.product.pass_includes') : null,
        'curriculum' => $sections->isNotEmpty() || $loose->isNotEmpty() ? __('store.product.curriculum') : null,
        'preview' => $video || $gallery->isNotEmpty() || $p->live_preview_url || $sample ? __('store.product.gallery') : null,
        'reviews' => $showReviews ? __('store.product.reviews') : null,
        'questions' => feature('product_qa') ? __('store.product.questions') : null,
        'changelog' => $changes->isNotEmpty() ? __('store.product.changelog') : null,
        'faq' => __('store.product.faq'),
        'order' => $comingSoon ? __('store.product.notify_title') : __('store.product.order'),
    ]);
    $chips = array_filter([Storefront::typeLabel($p), $access, $p->certificate_enabled ? __('store.product.fact_certificate') : null, $p->has_license ? __('store.product.fact_license') : null, $preorder ? __('store.product.preorder') : null, $comingSoon ? __('store.product.coming_soon') : null]);
    // Ratings imported from the old shop have a count but no review rows; bars and paging use the real rows.
    $reviewTotal = array_sum($distribution);
@endphp

@section('title', t($p->seo['title'] ?? null) ?: $name)
@section('description', t($p->seo['description'] ?? null) ?: Storefront::excerpt($p->short_description, 200))
@section('og_type', 'product')
@if ($image)@section('og_image', $image)@endif
@if ($p->visibility === 'hidden' || ($p->seo['noindex'] ?? false))@section('noindex', '1')@endif

@push('head')
<script type="application/ld+json">{!! json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'image' => $image,
    'description' => Storefront::excerpt($p->short_description, 300) ?: null, 'sku' => $p->sku ?: (string) $p->id,
    'brand' => ['@type' => 'Brand', 'name' => 'ShebaFile'],
    'offers' => ['@type' => 'Offer', 'url' => $p->url(), 'priceCurrency' => 'BDT', 'price' => number_format($price, 2, '.', ''),
        'availability' => $preorder ? 'https://schema.org/PreOrder' : 'https://schema.org/InStock'],
    'aggregateRating' => $showReviews && $p->rating_count ? ['@type' => 'AggregateRating', 'ratingValue' => (float) $p->rating_avg, 'reviewCount' => $p->rating_count] : null,
]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
<section class="ph dots">
    <div class="wrap prh">
        <div>
            <nav class="bc" aria-label="breadcrumb">
                <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
                @if ($category)
                    @if ($category->parent_id && ($parentCat = \App\Support\Storefront::categoryTree()->firstWhere('id', $category->parent_id)))
                        <a href="{{ route('category.show', $parentCat->slug) }}">{{ t($parentCat->name) }}</a><x-ico n="right"/>
                    @endif
                    <a href="{{ route('category.show', $category->slug) }}">{{ t($category->name) }}</a>
                @else
                    <a href="{{ route('shop') }}">{{ __('store.shop.title') }}</a>
                @endif
            </nav>
            <div class="chips">@foreach ($chips as $chip)<span>{{ $chip }}</span>@endforeach</div>
            <h1>{{ $name }}</h1>
            @if ($short = Storefront::excerpt($p->short_description, 260))<p class="sub">{{ $short }}</p>@endif
            <div class="meta">
                @if ($showReviews && $p->rating_count)
                    <a href="#reviews">@include('partials.store.stars', ['rating' => $p->rating_avg])<b>{{ bn_digits(number_format($p->rating_avg, 1)) }}</b> ({{ __('store.product.reviews_count', ['count' => bn_digits($p->rating_count)]) }})</a>
                @endif
                @if ($p->sales_count >= 10)
                    <span><x-ico n="users"/>{{ __($isCourse ? 'store.product.students' : 'store.product.buyers', ['count' => Storefront::num($p->sales_count)]) }}</span>
                @endif
                <span><x-ico n="clock"/>{{ __('store.product.updated', ['date' => $date($p->updated_at)]) }}</span>
                @if ($lessonCount)<span><x-ico n="video"/>{{ __('store.product.lessons', ['count' => bn_digits($lessonCount)]) }}@if ($minutes) · {{ $duration($minutes) }}@endif</span>@endif
            </div>
        </div>
        <div class="pv">
            @include('partials.store.thumb', ['src' => $image, 'type' => $p->type, 'w' => 720, 'eager' => true, 'alt' => $name])
            @if ($video || $gallery->isNotEmpty())
                <a class="pvb" href="#preview"><x-ico n="play"/>{{ __('store.product.preview') }}</a>
            @endif
        </div>
    </div>
</section>

<div class="band prband">
    <div class="wrap prl">
        <nav class="toc" aria-label="{{ __('store.product.on_page') }}">
            <b>{{ __('store.product.on_page') }}</b>
            @foreach ($toc as $id => $label)
                <a href="#{{ $id }}" @class(['on' => $loop->first])>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="pbody">
            {{-- At a glance --}}
            <section id="glance">
                <h2>{{ __('store.product.glance') }}</h2>
                <div class="facts">
                    <div><x-ico n="{{ Storefront::typeIcon($p) }}" class="two"/><span><small>{{ __('store.product.fact_type') }}</small><b>{{ Storefront::typeLabel($p) }}</b></span></div>
                    @if ($lessonCount)
                        <div><x-ico n="video" class="two"/><span><small>{{ __('store.product.fact_lessons') }}</small><b>{{ bn_digits($lessonCount) }}</b></span></div>
                        @if ($minutes)<div><x-ico n="clock" class="two"/><span><small>{{ __('store.product.fact_duration') }}</small><b>{{ $duration($minutes) }}</b></span></div>@endif
                    @elseif ($files->count())
                        <div><x-ico n="dl" class="two"/><span><small>{{ __('store.product.fact_files') }}</small><b>{{ bn_digits($files->count()) }}</b></span></div>
                    @endif
                    <div><x-ico n="inf" class="two"/><span><small>{{ __('store.product.fact_access') }}</small><b>{{ $access }}</b></span></div>
                    <div><x-ico n="mail" class="two"/><span><small>{{ __('store.product.fact_delivery') }}</small><b>{{ __('store.product.by_email') }}</b></span></div>
                    @if ($p->has_license)
                        <div><x-ico n="key" class="two"/><span><small>{{ __('store.product.fact_license') }}</small><b>{{ $p->license_activation_limit ? __('store.product.devices', ['count' => bn_digits($p->license_activation_limit)]) : __('store.product.license_key') }}</b></span></div>
                    @endif
                    @if ($p->certificate_enabled)
                        <div><x-ico n="cert" class="two"/><span><small>{{ __('store.product.fact_certificate') }}</small><b>{{ __('store.product.yes') }}</b></span></div>
                    @endif
                </div>
                @if ($preorder)
                    <div class="alert info"><x-ico n="clock"/>{{ __('store.product.preorder_note', ['date' => $date($preorder)]) }}</div>
                @endif
            </section>

            {{-- Description and landing sections built in the admin --}}
            @if ($description !== '' || $blocks)
                <section id="details">
                    <h2>{{ __('store.product.details') }}</h2>
                    @if ($description !== '')<div @class(['prose' => ! ($p->meta['description_is_html'] ?? false), 'dhtml' => $p->meta['description_is_html'] ?? false])>{!! $description !!}</div>@endif
                    @if ($blocks)
                        <div class="pblocks">
                            @foreach ($blocks as $b)
                                @includeIf('blocks.'.$b['type'], ['block' => $b['data'], 'id' => $b['id'], 'context' => $p])
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif

            @if (isset($toc['bundle']))
                <section id="bundle">
                    <h2>{{ __('store.product.bundle') }}</h2>
                    @php($worth = $p->bundleProducts->sum(fn ($b) => $b->price()))
                    @if ($worth > $price)<p class="muted">{{ __('store.product.bundle_worth', ['amount' => money($worth)]) }}</p>@endif
                    <div class="blist">
                        @foreach ($p->bundleProducts as $item)
                            <a class="li" href="{{ $item->url() }}">
                                @include('partials.store.thumb', ['src' => Storefront::image($item, 96), 'type' => $item->type, 'w' => 56])
                                <span><b>{{ t($item->name) }}</b><small>{{ Storefront::typeLabel($item) }}</small></span>
                                <s class="num">{{ money($item->price()) }}</s>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if (isset($toc['pass']))
                <section id="pass">
                    <h2>{{ __('store.product.pass_includes') }}</h2>
                    <p class="muted">{{ __('store.product.pass_note') }}</p>
                    <div class="blist">
                        @foreach ($passItems as $item)
                            <a class="li" href="{{ $item->url() }}">
                                @include('partials.store.thumb', ['src' => Storefront::image($item, 96), 'type' => $item->type, 'w' => 56])
                                <span><b>{{ t($item->name) }}</b><small>{{ Storefront::typeLabel($item) }}</small></span>
                                <s class="num">{{ money($item->price()) }}</s>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if (isset($toc['curriculum']))
                <section id="curriculum">
                    <h2>{{ __('store.product.curriculum') }}</h2>
                    <p class="muted lead-s">{{ __('store.product.curriculum_summary', ['sections' => bn_digits(max(1, $sections->count())), 'lessons' => bn_digits($lessonCount)]) }}@if ($minutes) · {{ $duration($minutes) }}@endif</p>
                    @foreach ($sections->when($loose->isNotEmpty(), fn ($c) => $c->push(['title' => __('store.product.curriculum'), 'lessons' => $loose])) as $i => $section)
                        @php($secMin = (int) $section['lessons']->sum('duration_minutes'))
                        <details class="mod" @if (! $i) open @endif>
                            <summary><span class="n">{{ bn_digits($i + 1) }}</span>{{ t($section['title']) }}<small>{{ __('store.product.section_summary', ['lessons' => bn_digits($section['lessons']->count())]) }}@if ($secMin) · {{ $duration($secMin) }}@endif</small></summary>
                            <ol>
                                @foreach ($section['lessons'] as $lesson)
                                    <li>
                                        @if ($lesson->is_preview)
                                            <x-ico n="play"/><a href="{{ route('learn.lesson', [$p->slug, $lesson->id]) }}">{{ t($lesson->title) }}</a><em>{{ __('store.product.free_lesson') }}</em>
                                        @else
                                            <x-ico n="lock"/>{{ t($lesson->title) }}
                                        @endif
                                        @if ($lesson->duration_minutes)<span>{{ bn_digits($lesson->duration_minutes) }}′</span>@endif
                                    </li>
                                @endforeach
                            </ol>
                        </details>
                    @endforeach
                </section>
            @elseif ($files->count() > 1)
                <section id="files">
                    <h2>{{ __('store.product.files_title') }}</h2>
                    <ul class="flist">
                        @foreach ($files as $file)
                            <li><x-ico n="dl"/><span>{{ $file->name }}@if ($file->version) <small>v{{ $file->version }}</small>@endif</span>@if ($file->size)<small>{{ bn_digits(\Illuminate\Support\Number::fileSize($file->size, 1)) }}</small>@endif</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if (isset($toc['preview']))
                <section id="preview">
                    <h2>{{ __('store.product.gallery') }}</h2>
                    @if ($video)
                        @if ($video['embed'])
                            <div class="vid">
                                <button type="button" data-embed="{{ $video['embed'] }}" aria-label="{{ __('store.product.play_video') }}" @if ($video['poster']) style="background-image:url('{{ $video['poster'] }}')" @endif>
                                    <span><x-ico n="play"/></span>
                                </button>
                            </div>
                        @else
                            <a class="btn out" href="{{ $video['url'] }}" target="_blank" rel="noopener"><x-ico n="play"/>{{ __('store.product.watch_video') }}</a>
                        @endif
                    @endif
                    @if ($gallery->isNotEmpty())
                        <div class="pgal">
                            @foreach ($gallery as $img)
                                <a href="{{ $img['full'] }}" target="_blank" rel="noopener"><img src="{{ $img['thumb'] }}" alt="{{ $name }}" width="240" height="180" loading="lazy" decoding="async"></a>
                            @endforeach
                        </div>
                    @endif
                    @if ($p->live_preview_url || $sample)
                        <div class="row mt-s">
                            @if ($p->live_preview_url)<a class="btn out sm" href="{{ $p->live_preview_url }}" target="_blank" rel="noopener nofollow"><x-ico n="eye"/>{{ __('store.product.live_preview') }}</a>@endif
                            @if ($sample)<a class="btn out sm" href="{{ $sample }}" target="_blank" rel="noopener"><x-ico n="pdf"/>{{ __('store.product.sample') }}</a>@endif
                        </div>
                    @endif
                </section>
            @endif

            {{-- Reviews: summary + first five rendered here; filters and "more" come from the JSON endpoint --}}
            @if ($showReviews)
                <section id="reviews" data-reviews="{{ route('reviews.index', $p->slug) }}">
                    <h2>{{ __('store.product.reviews') }}</h2>
                    @if ($p->rating_count)
                        <div class="score">
                            <div class="bigs"><b>{{ bn_digits(number_format($p->rating_avg, 1)) }}</b>@include('partials.store.stars', ['rating' => $p->rating_avg])<small>{{ __('store.product.reviews_count', ['count' => bn_digits($p->rating_count)]) }}</small></div>
                            @if ($reviewTotal)<div>
                                @foreach ([5, 4, 3, 2, 1] as $star)
                                    @php($n = $distribution[$star] ?? 0)
                                    <button type="button" class="rbar" data-stars="{{ $star }}" aria-label="{{ __('store.product.stars_n', ['n' => bn_digits($star)]) }}">
                                        <span>{{ bn_digits($star) }}★</span><span class="bar"><i style="width:{{ $p->rating_count ? round($n / max(1, array_sum($distribution)) * 100) : 0 }}%"></i></span><span>{{ bn_digits($n) }}</span>
                                    </button>
                                @endforeach
                            </div>@endif
                        </div>
                    @endif
                    @if ($reviewTotal > 1)
                        <div class="rtools">
                            <div class="seg sm" role="group">
                                <button type="button" class="on" data-rsort="newest">{{ __('store.product.sort_newest') }}</button>
                                <button type="button" data-rsort="highest">{{ __('store.product.sort_highest') }}</button>
                                <button type="button" data-rsort="lowest">{{ __('store.product.sort_lowest') }}</button>
                            </div>
                            <button type="button" class="lk" data-stars="" hidden>{{ __('store.product.all_stars') }}</button>
                        </div>
                    @endif
                    <div class="rvs" data-list data-verified="{{ __('store.product.verified') }}" data-reply="{{ __('store.product.seller_reply') }}" data-locale="{{ $bn ? 'bn-BD' : 'en-GB' }}">
                        @forelse ($reviews as $r)
                            <article class="rv">
                                <header>@include('partials.store.stars', ['rating' => $r->rating])<b>{{ $r->displayName() }}</b>@if ($r->verified_purchase)<span class="vb"><x-ico n="seal"/>{{ __('store.product.verified') }}</span>@endif<time datetime="{{ $r->created_at->toDateString() }}">{{ $date($r->created_at) }}</time></header>
                                @if ($r->title)<h3>{{ $r->title }}</h3>@endif
                                @if ($r->body)<p>{{ $r->body }}</p>@endif
                                @if ($r->reply)<div class="reply"><b>{{ __('store.product.seller_reply') }}</b><p>{{ $r->reply }}</p></div>@endif
                            </article>
                        @empty
                            @unless ($p->rating_count)<p class="muted">{{ __('store.product.no_reviews') }}</p>@endunless
                        @endforelse
                    </div>
                    @if ($reviewTotal > $reviews->count())
                        <button type="button" class="btn out sm" data-more="2">{{ __('store.product.load_more') }}</button>
                    @endif

                    <div class="rform">
                        @if ($reviewBlock === null)
                            <details @if ($errors->has('rating')) open @endif>
                                <summary class="btn sm"><x-ico n="pen"/>{{ __('store.product.write_review') }}</summary>
                                <form method="post" action="{{ route('reviews.store', $p->slug) }}" class="stack" data-once>
                                    @csrf
                                    <fieldset class="rate">
                                        <legend>{{ __('store.product.pick_rating') }}</legend>
                                        @foreach ([5, 4, 3, 2, 1] as $star)
                                            <input type="radio" name="rating" value="{{ $star }}" id="rate{{ $star }}" @checked((int) old('rating') === $star) required><label for="rate{{ $star }}" title="{{ __('store.product.stars_n', ['n' => bn_digits($star)]) }}"><x-ico n="starf"/></label>
                                        @endforeach
                                    </fieldset>
                                    @error('rating')<p class="err">{{ $message }}</p>@enderror
                                    <div class="fld"><label class="l" for="rv-title">{{ __('store.product.review_title') }}</label><input class="f" id="rv-title" name="title" maxlength="120" value="{{ old('title') }}"></div>
                                    <div class="fld"><label class="l" for="rv-body">{{ __('store.product.review_body') }}</label><textarea class="f" id="rv-body" name="body" rows="4" maxlength="3000">{{ old('body') }}</textarea></div>
                                    <div class="capt">{{ captcha('review') }}</div>
                                    @error('captcha')<p class="err small">{{ $message }}</p>@enderror
                                    <button class="btn" type="submit">{{ __('store.product.submit_review') }}</button>
                                </form>
                            </details>
                        @elseif ($reviewBlock === 'login')
                            <p class="muted">{{ __('reviews.blocked.login') }} <a class="lk" href="{{ route('login') }}">{{ __('store.product.login_to_review') }}</a></p>
                        @elseif ($reviewBlock === 'buyers_only')
                            <p class="muted">{{ __('reviews.blocked.buyers_only') }}</p>
                        @endif
                    </div>
                </section>
            @endif

            @if (feature('product_qa'))
                <section id="questions" data-questions="{{ route('questions.index', $p->slug) }}">
                    <h2>{{ __('store.product.questions') }}</h2>
                    <div data-list>
                        @forelse ($questions as $q)
                            <details class="q" data-id="{{ $q->id }}" @if ($loop->first) open @endif>
                                <summary>{{ $q->question }}<x-ico n="down"/></summary>
                                <p>{{ $q->answer }}</p>
                            </details>
                        @empty
                            <p class="muted">{{ __('store.product.no_questions') }}</p>
                        @endforelse
                    </div>
                    @if ($questions->count() >= 5)
                        <button type="button" class="btn out sm" data-more="1">{{ __('store.product.load_more') }}</button>
                    @endif
                    <details class="ask">
                        <summary class="btn out sm"><x-ico n="chat"/>{{ __('store.product.ask') }}</summary>
                        <form method="post" action="{{ route('questions.store', $p->slug) }}" class="stack" data-ajax data-reset>
                            @csrf
                            <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
                            <div class="fld"><label class="l" for="qa-q">{{ __('store.product.your_question') }}</label><textarea class="f" id="qa-q" name="question" rows="3" minlength="5" maxlength="1000" required></textarea></div>
                            @guest('web')
                                <div class="two-col">
                                    <div class="fld"><label class="l" for="qa-n">{{ __('store.product.your_name') }}</label><input class="f" id="qa-n" name="name" required maxlength="120" autocomplete="name"></div>
                                    <div class="fld"><label class="l" for="qa-e">{{ __('store.product.your_email') }}</label><input class="f" id="qa-e" type="email" name="email" required maxlength="191" autocomplete="email"></div>
                                </div>
                            @endguest
                            <p class="muted small">{{ __('store.product.ask_note') }}</p>
                            <button class="btn" type="submit">{{ __('store.product.ask') }}</button>
                            <output class="msg" aria-live="polite"></output>
                        </form>
                    </details>
                </section>
            @endif

            <section id="faq">
                <h2>{{ __('store.product.faq') }}</h2>
                @foreach (__('store.product.faqs') as $faq)
                    <details class="q" @if ($loop->first) open @endif><summary>{{ $faq['q'] }}<x-ico n="down"/></summary><p>{{ $faq['a'] }}</p></details>
                @endforeach
            </section>

            {{-- Inline checkout: this product only, same rules as the checkout page --}}
            @if ($comingSoon)
            <section id="order" class="wl">
                <div class="wlbox">
                    <span class="wlic"><x-ico n="bell" class="two"/></span>
                    <div>
                        <h2>{{ __('store.product.notify_title') }}</h2>
                        <p class="muted">{{ $launch ? __('store.product.launch_on', ['date' => $date($launch)]) : __('store.product.notify_text') }}</p>
                    </div>
                </div>
                @if ($waitlist)
                    @include('partials.store.waitlist-form', ['big' => true])
                @else
                    <p class="muted">{{ __('store.product.notify_closed') }}</p>
                @endif
            </section>
            @else
            <section id="order">
                @php($bumpPos = setting('checkout.bump_position') ?: 'after_fields')
                @php($notePos = setting('checkout.note_position') ?: 'above_button')
                <h2>{{ __('store.product.order') }}</h2>
                <form class="ic-co" method="post" action="{{ route('checkout.express', $p->id) }}" data-once data-capture="{{ route('checkout.capture') }}">
                    @csrf
                    <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
                    @if ($tier)<input type="hidden" name="variant" value="{{ $tier->id }}" data-variant-input>@endif
                    <div class="stack">
                        @if ($errors->any() && ! $errors->has('rating'))
                            <div class="alert err-box">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                        @endif
                        @if ($bumpPos === 'top')@include('shop.partials.bumps')@endif
                        <div class="fld"><label class="l" for="co-name">{{ __('store.product.your_name') }} <i>*</i></label><input class="f" id="co-name" name="name" required maxlength="120" autocomplete="name" value="{{ old('name', $user?->name) }}"></div>
                        <div class="fld"><label class="l" for="co-email">{{ __('checkout.email') }} <i>*</i></label><input class="f" id="co-email" type="email" name="email" required maxlength="191" autocomplete="email" placeholder="{{ __('store.product.email_note') }}" value="{{ old('email', $userEmail) }}" @if ($user) readonly @endif></div>
                        @include('partials.store.checkout-fields', ['prefix' => 'ic', 'compact' => true, 'except' => $notePos === 'after_fields' ? [] : ['note']])
                        @if ($bumpPos === 'after_fields')@include('shop.partials.bumps')@endif
                        <label class="ck sm"><input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent'))>{{ __('checkout.marketing_consent') }}</label>
                        @if ($terms = setting('checkout.terms_page_url'))
                            <label class="ck sm"><input type="checkbox" name="terms" value="1" required><a href="{{ $terms }}" target="_blank" rel="noopener">{{ __('checkout.terms') }}</a></label>
                        @endif
                        <div class="capt">{{ captcha('checkout') }}</div>
                        @error('captcha')<p class="err small">{{ $message }}</p>@enderror
                        @if ($notePos === 'above_button')@include('partials.store.checkout-fields', ['prefix' => 'ic', 'only' => ['note']])@endif
                        @if ($bumpPos === 'above_button')@include('shop.partials.bumps')@endif
                        <button class="btn wide xl" type="submit"><x-ico n="lock"/>
                            @if ($isFree && $bumps->isEmpty())
                                {{ __('store.product.get_free') }}
                            @else
                                <span>{{ __('store.product.pay', ['amount' => '']) }}</span><span data-total-text>{{ money($price) }}</span>
                            @endif
                        </button>
                        <div class="secure"><x-ico n="shield"/>{{ __('store.product.secure') }}</div>
                        @if ($bumpPos === 'below_button')@include('shop.partials.bumps')@endif
                    </div>
                    <div class="ic-sum">
                        <img class="paywith" src="/store/img/pay/checkout-pay-with.webp" width="1600" height="276" alt="EPS: bKash, Nagad, Rocket, Visa, Mastercard" loading="lazy">
                        <div class="li">
                            @include('partials.store.thumb', ['src' => Storefront::image($p, 96), 'type' => $p->type, 'w' => 56])
                            <span><b>{{ $name }}</b><small>@if ($tier)<span data-tier-name>{{ t($tier->name) }}</span> · @endif{{ $access }}</small></span>
                            <b class="num" data-tier-price>{{ $isFree ? __('store.free') : money($price) }}</b>
                        </div>
                        <div class="tot"><div class="gt"><span>{{ __('store.product.total') }}</span><span class="num" data-total-text data-total="{{ $price }}" data-format='@json($fmt)'>{{ $isFree ? __('store.free') : money($price) }}</span></div></div>
                        @guest('web')<p class="muted small">{{ __('checkout.have_account') }} <a class="lk" href="{{ route('login') }}">{{ __('store.login') }}</a></p>@endguest
                    </div>
                </form>
            </section>
            @endif

            @if ($together->isNotEmpty())
                @php($fbtTotal = $p->price() + $together->sum(fn ($x) => $x->price()))
                <section id="together" class="fbt">
                    <h2>{{ __('store.product.together') }}</h2>
                    <form method="post" action="{{ route('cart.add', $p->id) }}" data-fbt>
                        @csrf
                        @if ($tier)<input type="hidden" name="variant" value="{{ $tier->id }}" data-variant-input>@endif
                        <div class="fbtrow">
                            @foreach ($together->prepend($p) as $item)
                                @php($thumb = Storefront::image($item, 240))
                                @if (! $loop->first)<span class="fbtplus" aria-hidden="true"><x-ico n="plus"/></span>@endif
                                <label @class(['fbti', 'self' => $loop->first])>
                                    @if ($loop->first)
                                        <input type="checkbox" checked disabled data-fbt-price="{{ $price }}" data-fbt-self>
                                    @else
                                        <input type="checkbox" name="with[]" value="{{ $item->id }}" checked data-fbt-price="{{ $item->price() }}">
                                    @endif
                                    <span class="fbtimg">@if ($thumb)<img src="{{ $thumb }}" alt="" width="240" height="180" loading="lazy">@else<x-ico n="{{ Storefront::typeIcon($item) }}"/>@endif</span>
                                    <span class="fbtn">@if ($loop->first)<small>{{ __('store.product.this_item') }}</small>@else<a href="{{ $item->url() }}">{{ t($item->name) }}</a>@endif
                                        @if ($loop->first){{ t($item->name) }}@endif</span>
                                    <b>{{ $item->price() > 0 ? money($item->price()) : __('store.free') }}</b>
                                </label>
                            @endforeach
                        </div>
                        <div class="fbtbar">
                            <span>{{ __('store.product.together_total') }} <b data-fbt-total data-format='@json(Storefront::moneyFormat())'>{{ money($fbtTotal) }}</b></span>
                            <button class="btn" type="submit"><x-ico n="cart"/>{{ __('store.product.together_add') }}</button>
                        </div>
                    </form>
                </section>
            @endif

            @if ($changes->isNotEmpty())
                <section id="changelog">
                    <h2>{{ __('store.product.changelog') }}</h2>
                    <ol class="chlog">
                        @foreach ($changes as $c)
                            <li>
                                <div class="chh"><b>{{ $c['version'] ? 'v'.$c['version'] : $c['name'] }}</b>@if ($loop->first)<span class="pill p-ok">{{ __('store.product.latest') }}</span>@endif @if ($c['date'])<time datetime="{{ $c['date']->toDateString() }}">{{ $date($c['date']) }}</time>@endif</div>
                                <ul>@foreach ($c['lines'] as $line)<li>{{ ltrim($line, "-*• \t") }}</li>@endforeach</ul>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($related->isNotEmpty())
                <section id="related">
                    <h2>{{ __('store.product.related') }}</h2>
                    <div class="grid g3">@foreach ($related as $item)<x-product-card :product="$item"/>@endforeach</div>
                </section>
            @endif
            @if ($recent->isNotEmpty())
                <section>
                    <h2>{{ __('store.product.recent') }}</h2>
                    <div class="grid g3">@foreach ($recent->take(3) as $item)<x-product-card :product="$item"/>@endforeach</div>
                </section>
            @endif
        </div>

        {{-- Sticky buy box --}}
        <aside class="buy">
            @if ($saleEnds)
                <div data-countdown-wrap>
                    <div class="cdl"><x-ico n="clock"/>{{ __('store.product.sale_ends') }}</div>
                    <div class="cd" data-countdown="{{ $saleEnds->toIso8601String() }}" data-bn="{{ $bn ? 1 : 0 }}">
                        @if ($saleEnds->diffInHours() >= 24)<span data-cd="d">00<small>{{ __('store.product.cd_days') }}</small></span>@endif
                        <span data-cd="h">00<small>{{ __('store.product.cd_hours') }}</small></span>
                        <span data-cd="m">00<small>{{ __('store.product.cd_minutes') }}</small></span>
                        @if ($saleEnds->diffInHours() < 24)<span data-cd="s">00<small>{{ __('store.product.cd_seconds') }}</small></span>@endif
                    </div>
                </div>
            @endif
            @unless ($comingSoon)
            <div class="bp"><b data-tier-price>{{ $isFree ? __('store.free') : money($price) }}</b><s data-tier-was @if (! $onSale) hidden @endif>{{ $onSale ? money($regular) : '' }}</s></div>
            @if ($onSale && ! $tier)<div class="sv">{{ __('store.product.save', ['percent' => bn_digits($p->discountPercent()), 'amount' => money($regular - $price)]) }}</div>@endif
            @if ($tier)
                <fieldset class="tiers" data-tiers data-format='@json($fmt)' data-free="{{ __('store.free') }}">
                    <legend>{{ __('store.product.choose_tier') }}</legend>
                    @foreach ($tiers as $t)
                        @php($tp = $t->price())
                        <label class="tier">
                            <input type="radio" name="tier" value="{{ $t->id }}" data-price="{{ $tp }}" data-regular="{{ (float) $t->regular_price }}" data-name="{{ t($t->name) }}" @checked($t->id === $tier->id)>
                            <span class="tn"><b>{{ t($t->name) }}</b>@if ($t->activation_limit)<small>{{ trans_choice('store.product.activations', $t->activation_limit, ['count' => bn_digits($t->activation_limit)]) }}</small>@endif</span>
                            <span class="tp"><b>{{ $tp > 0 ? money($tp) : __('store.free') }}</b>@if ($tp < (float) $t->regular_price)<s>{{ money($t->regular_price) }}</s>@endif</span>
                        </label>
                    @endforeach
                </fieldset>
            @endif
            @if ($preorder)<div class="pre"><x-ico n="clock"/>{{ __('store.product.available_from', ['date' => $date($preorder)]) }}</div>@endif
            <ul>
                @foreach ($includes as [$icon, $text])<li><x-ico n="{{ $icon }}" class="two"/>{{ $text }}</li>@endforeach
            </ul>
            @endunless
            @if ($comingSoon)
                <div class="pre"><x-ico n="clock"/>{{ $launch ? __('store.product.launch_on', ['date' => $date($launch)]) : __('store.product.coming_soon') }}</div>
                <ul>
                    @foreach ($includes as [$icon, $text])<li><x-ico n="{{ $icon }}" class="two"/>{{ $text }}</li>@endforeach
                </ul>
                @if ($waitlist)
                    <a class="btn wide xl" href="#order"><x-ico n="bell"/>{{ __('store.product.notify_me') }}</a>
                @endif
            @else
            <div class="bbtn">
                <a class="btn wide xl" href="#order">{{ $isFree ? __('store.product.get_free') : __('store.buy_now') }}</a>
                <div class="row">
                    <form method="post" action="{{ route('cart.add', $p->id) }}" data-cart>@csrf
                        @if ($tier)<input type="hidden" name="variant" value="{{ $tier->id }}" data-variant-input>@endif
                        <button class="btn out wide" type="submit"><x-ico n="cart"/>{{ __('store.add_to_cart') }}</button>
                    </form>
                    @if (feature('wishlist'))
                        <form method="post" action="{{ route('wishlist.toggle', $p->id) }}" data-wish class="wshb">@csrf
                            <button type="submit" @class(['btn out', 'on' => $wishlisted]) aria-pressed="{{ $wishlisted ? 'true' : 'false' }}" aria-label="{{ $wishlisted ? __('store.wishlist_remove') : __('store.wishlist_add') }}" title="{{ $wishlisted ? __('store.wishlist_remove') : __('store.wishlist_add') }}"><x-ico n="heart"/></button>
                        </form>
                    @endif
                </div>
            </div>
            @if ($waitlist)
                <details class="wlmini">
                    <summary><x-ico n="bell"/>{{ __('store.product.notify_release') }}</summary>
                    @include('partials.store.waitlist-form', ['big' => false])
                </details>
            @endif
            @endif
            <div class="g"><x-ico n="shield"/>{{ __('store.product.guarantee') }}</div>
        </aside>
    </div>
</div>

<div class="mcta">
    @if ($comingSoon)
        <div><b>{{ __('store.product.coming_soon') }}</b></div>
        @if ($waitlist)<a class="btn" href="#order"><x-ico n="bell"/>{{ __('store.product.notify_me') }}</a>@endif
    @else
        <div><b data-tier-price>{{ $isFree ? __('store.free') : money($price) }}</b><s data-tier-was @if (! $onSale) hidden @endif>{{ $onSale ? money($regular) : '' }}</s></div>
        <a class="btn" href="#order">{{ $isFree ? __('store.product.get_free') : __('store.buy_now') }}</a>
    @endif
</div>
@endsection
