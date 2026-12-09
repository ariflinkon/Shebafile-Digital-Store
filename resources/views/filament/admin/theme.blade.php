{{-- Admin look: deep Midnight Indigo sidebar, kept narrow so pages get the width. --}}
<style>
    .fi-sidebar,
    .fi-body-has-topbar .fi-sidebar-header,
    :not(.fi-body-has-topbar) .fi-sidebar-header {
        --sf-side-bg: {{ config('shebafile.brand.midnight_indigo', '#1B1356') }};
        --sf-side-text: rgb(255 255 255 / .78);
        --sf-side-muted: rgb(255 255 255 / .5);
        --sf-side-hover: rgb(255 255 255 / .07);
        --sf-side-active: {{ config('shebafile.brand.royal_purple', '#771095') }};
    }
    .fi-sidebar, .fi-body .fi-sidebar, .dark .fi-sidebar { background: var(--sf-side-bg) !important; }
    .fi-sidebar.fi-sidebar-open { box-shadow: none; }
    .fi-sidebar-header { background: var(--sf-side-bg) !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important; }
    .fi-sidebar-nav { padding: 1.25rem .75rem; gap: 1.25rem; scrollbar-color: rgb(255 255 255 / .15) transparent; }
    .fi-sidebar-nav-groups { margin-inline: 0; gap: 1.25rem; }
    .fi-sidebar-item-btn { padding: .45rem .6rem; }
    .fi-sidebar-item-btn > .fi-icon,
    .fi-sidebar-group-btn .fi-icon,
    .fi-sidebar-group-dropdown-trigger-btn .fi-icon,
    .fi-sidebar-database-notifications-btn > .fi-icon { color: var(--sf-side-muted) !important; }
    .fi-sidebar-item-label,
    .fi-sidebar-database-notifications-btn-label { color: var(--sf-side-text) !important; }
    .fi-sidebar-group-label { color: var(--sf-side-muted) !important; font-size: .72rem; letter-spacing: .06em; text-transform: uppercase; }
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:hover,
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:focus-visible,
    .fi-sidebar-group-dropdown-trigger-btn:hover,
    .fi-sidebar-database-notifications-btn:hover { background: var(--sf-side-hover) !important; }
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:hover > .fi-sidebar-item-label,
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:hover > .fi-icon { color: #fff !important; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--sf-side-active) !important; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-icon,
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label { color: #fff !important; }
    .fi-sidebar-group.fi-active .fi-sidebar-group-dropdown-trigger-btn { background: var(--sf-side-active) !important; }
    .fi-sidebar-group.fi-active .fi-sidebar-group-dropdown-trigger-btn .fi-icon { color: #fff !important; }
    .fi-sidebar-item-grouped-border-part { background: var(--sf-side-muted) !important; }
    .fi-sidebar-item-grouped-border-part-not-first,
    .fi-sidebar-item-grouped-border-part-not-last { background: rgb(255 255 255 / .15) !important; }
    .fi-sidebar-footer, .fi-sidebar-header-controls::after { border-color: rgb(255 255 255 / .1) !important; }
    .fi-sidebar-header .fi-icon-btn, .fi-sidebar-header .fi-icon-btn .fi-icon { color: var(--sf-side-text); }
    /* Mobile drawer header: show the logo in white on the dark background. */
    .fi-sidebar-header .fi-logo { filter: brightness(0) invert(1); }
</style>
