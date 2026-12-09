{{-- Drag the sidebar's right edge to make it wider or narrower (desktop). The width is remembered in this browser. --}}
<div class="sf-resizer" title="{{ __('Drag to resize the menu. Double-click to reset.') }}" aria-hidden="true"></div>
<style>
    .sf-resizer { display: none; }
    @media (min-width: 64rem) {
        .sf-resizer { display: block; position: fixed; top: 0; bottom: 0; left: calc(var(--sidebar-width) - 3px); width: 6px; cursor: col-resize; z-index: 40; }
        .sf-resizer:hover, .sf-resizer.is-dragging { background: rgb(119 16 149 / .45); }
        html.sf-resizing, html.sf-resizing * { cursor: col-resize !important; user-select: none !important; }
        .fi-body:has(.fi-sidebar:not(.fi-sidebar-open)) .sf-resizer { display: none; }
    }
</style>
<script>
(() => {
    if (window.__sfResizer) return; window.__sfResizer = true;
    const KEY = 'sf-admin-sidebar', MIN = 180, MAX = 480, root = document.documentElement;
    document.addEventListener('mousedown', (e) => {
        const bar = e.target.closest('.sf-resizer'); if (!bar) return;
        e.preventDefault(); bar.classList.add('is-dragging'); root.classList.add('sf-resizing');
        const move = (ev) => { const w = Math.min(MAX, Math.max(MIN, ev.clientX)); root.style.setProperty('--sidebar-width', w + 'px'); };
        const up = () => {
            bar.classList.remove('is-dragging'); root.classList.remove('sf-resizing');
            document.removeEventListener('mousemove', move); document.removeEventListener('mouseup', up);
            try { localStorage.setItem(KEY, root.style.getPropertyValue('--sidebar-width')); } catch (_) {}
        };
        document.addEventListener('mousemove', move); document.addEventListener('mouseup', up);
    });
    document.addEventListener('dblclick', (e) => {
        if (!e.target.closest('.sf-resizer')) return;
        root.style.removeProperty('--sidebar-width'); try { localStorage.removeItem(KEY); } catch (_) {}
    });
})();
</script>
