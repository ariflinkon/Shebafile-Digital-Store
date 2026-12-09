{{-- Blog post card. Expects $post (with category loaded); optional $big. --}}
@php($cover = \App\Support\Thumbnails::url($post->cover_image, ($big ?? false) ? 720 : 480) ?? $post->coverUrl())
<article @class(['bcard', 'big' => $big ?? false])>
    <a class="bimg" href="{{ $post->url() }}" tabindex="-1" aria-hidden="true">
        @if ($cover)<img src="{{ $cover }}" alt="" width="800" height="450" loading="lazy" decoding="async">@else<span class="noimg"><x-ico n="news"/></span>@endif
    </a>
    <div class="bb">
        @if ($post->category)<a class="bcat" href="{{ $post->category->url() }}">{{ t($post->category->name) }}</a>@endif
        <h3><a href="{{ $post->url() }}">{{ t($post->title) }}</a></h3>
        <p>{{ \App\Support\Storefront::excerpt(t($post->excerpt) ?: t($post->body), ($big ?? false) ? 220 : 130) }}</p>
        <div class="bmeta">
            @if ($post->published_at)<time datetime="{{ $post->published_at->toDateString() }}">{{ bn_digits($post->published_at->translatedFormat('j M Y')) }}</time>@endif
            @if ($post->reading_minutes)<span><x-ico n="clock"/>{{ __('content.blog.minutes', ['count' => bn_digits($post->reading_minutes)]) }}</span>@endif
        </div>
    </div>
</article>
