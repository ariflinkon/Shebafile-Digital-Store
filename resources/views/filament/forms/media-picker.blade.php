{{-- Media library grid for App\Filament\Support\MediaPicker: $items (plain arrays), $multiple. State = path or list of paths. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle(@js($getStatePath())),
            q: '',
            multiple: @js($multiple),
            has(path) { return this.multiple ? (this.state || []).includes(path) : this.state === path },
            toggle(path) {
                if (! this.multiple) { this.state = this.state === path ? null : path; return; }
                const list = Array.isArray(this.state) ? [...this.state] : [];
                const i = list.indexOf(path);
                i === -1 ? list.push(path) : list.splice(i, 1);
                this.state = list;
            },
            get count() { return this.multiple ? (this.state || []).length : (this.state ? 1 : 0) },
        }"
        class="sfmp"
    >
        <div class="sfmp-bar">
            <input type="search" x-model.debounce.150ms="q" class="sfmp-q" placeholder="{{ __('Search by file name…') }}" aria-label="{{ __('Search') }}">
            <span class="sfmp-count" x-text="count + ' ' + @js(__('selected'))"></span>
        </div>
        @if (empty($items))
            <p class="sfmp-empty">{{ __('The media library is empty. Upload files from your computer, or add them in Media.') }}</p>
        @else
            <ul class="sfmp-grid" role="listbox" @if ($multiple) aria-multiselectable="true" @endif>
                @foreach ($items as $item)
                    <li x-show="! q || @js(mb_strtolower($item['name'].' '.$item['path'])).includes(q.toLowerCase())">
                        <button type="button" class="sfmp-it" role="option" x-on:click="toggle(@js($item['path']))"
                            x-bind:class="{ 'on': has(@js($item['path'])) }" x-bind:aria-selected="has(@js($item['path']))" title="{{ $item['path'] }}">
                            <span class="sfmp-th">
                                @if ($item['thumb'])
                                    <img src="{{ $item['thumb'] }}" alt="" loading="lazy" decoding="async">
                                @else
                                    <span class="sfmp-ext">{{ $item['ext'] ?: 'FILE' }}</span>
                                @endif
                                <span class="sfmp-tick" aria-hidden="true"><svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg></span>
                            </span>
                            <span class="sfmp-nm">{{ \Illuminate\Support\Str::limit($item['name'], 34) }}</span>
                            <span class="sfmp-mt">{{ $item['meta'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    <style>
        .sfmp-bar{display:flex;gap:12px;align-items:center;margin-bottom:12px}
        .sfmp-q{flex:1;min-width:0;padding:8px 12px;border:1px solid var(--sf-line,#E3DFEE);border-radius:4px;background:transparent;font-size:14px;color:inherit}
        .sfmp-q:focus{outline:2px solid var(--sf-purple,#771095);outline-offset:-1px}
        .sfmp-count{font-size:13px;font-weight:600;color:var(--sf-purple,#771095);white-space:nowrap}
        .sfmp-grid{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:10px;max-height:60vh;overflow:auto;padding:2px}
        .sfmp-it{display:flex;flex-direction:column;gap:4px;width:100%;padding:6px;border:1px solid var(--sf-line,#E3DFEE);border-radius:4px;background:transparent;text-align:left;cursor:pointer;color:inherit}
        .sfmp-it:hover{border-color:var(--sf-violet,#402B99)}
        .sfmp-it.on{border-color:var(--sf-purple,#771095);box-shadow:0 0 0 2px var(--sf-purple,#771095)}
        .sfmp-th{position:relative;display:grid;place-items:center;aspect-ratio:10/7;background:var(--sf-soft,#F6F3FB);border-radius:3px;overflow:hidden}
        .dark .sfmp-th{background:rgb(255 255 255 / .05)}
        .sfmp-th img{width:100%;height:100%;object-fit:cover}
        .sfmp-ext{font-size:13px;font-weight:700;color:var(--sf-violet,#402B99)}
        .sfmp-tick{position:absolute;top:6px;right:6px;width:22px;height:22px;border-radius:3px;background:var(--sf-purple,#771095);color:#fff;display:none;place-items:center}
        .sfmp-tick svg{width:16px;height:16px}
        .sfmp-it.on .sfmp-tick{display:grid}
        .sfmp-nm{font-size:12.5px;font-weight:600;line-height:1.3;word-break:break-all}
        .sfmp-mt{font-size:11.5px;opacity:.65}
        .sfmp-empty{font-size:14px;opacity:.75;padding:24px 0;text-align:center}
    </style>
</x-dynamic-component>
