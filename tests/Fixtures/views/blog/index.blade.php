{{-- Test stand-in. --}}
@foreach ($posts as $post)<article>{{ t($post->title) }}</article>@endforeach
