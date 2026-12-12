{{--
    Admin look, matched to the storefront (v2): Plus Jakarta Sans + Anek Bangla, small 4px corners,
    violet-tinted greys, and a narrow Midnight Indigo sidebar from the top of the page with the
    white logo and "ShebaFile Admin" under it.
--}}
<style>
    :root {
        --font-family: "Plus Jakarta Sans", "Anek Bangla", ui-sans-serif, system-ui, sans-serif;
        /* Small corners everywhere (large radius looks generic). */
        --radius-sm: 2px;
        --radius-md: 3px;
        --radius-lg: 4px;
        --radius-xl: 4px;
        --radius-2xl: 6px;
        --sf-indigo: {{ config('shebafile.brand.midnight_indigo', '#1B1356') }};
        --sf-indigo-2: #24186B;
        --sf-purple: {{ config('shebafile.brand.royal_purple', '#771095') }};
        --sf-violet: {{ config('shebafile.brand.deep_violet', '#402B99') }};
        --sf-lavender: {{ config('shebafile.brand.lavender', '#EFE3F6') }};
        --sf-accent: #C24BE6;
        --sf-line: #E3DFEE;
        --sf-soft: #F6F3FB;
        --sf-side-bg: var(--sf-indigo);
        --sf-side-text: rgb(255 255 255 / .8);
        --sf-side-muted: rgb(255 255 255 / .52);
        --sf-side-hover: rgb(255 255 255 / .07);
        --sf-side-line: rgb(255 255 255 / .1);
    }
    .fi-body { background: var(--sf-soft); color: var(--sf-indigo); letter-spacing: -.005em; }
    .dark .fi-body { background: #0D0A2B; color: #F1ECFB; }

    /* ── Sidebar: dark, full height, logo on top ───────────────────────────── */
    .fi-sidebar, .fi-main-sidebar, .dark .fi-sidebar { background: var(--sf-side-bg) !important; border: 0 !important; }
    .fi-sidebar.fi-sidebar-open { box-shadow: none; }
    .fi-sidebar-header-ctn, .fi-sidebar-header, .dark .fi-sidebar-header {
        background: var(--sf-side-bg) !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important;
    }
    .fi-sidebar-header { height: auto; min-height: 4.75rem; padding: 1.15rem 1rem .9rem 1.1rem; justify-content: space-between; border-bottom: 1px solid var(--sf-side-line); }
    .fi-sidebar-header-logo-ctn { flex: 1; min-width: 0; }
    .sf-brand { display: inline-flex; flex-direction: column; gap: .35rem; line-height: 1; }
    .sf-brand img { display: block; height: 1.9rem; width: auto; }
    .sf-brand-sub { font-size: .78rem; font-weight: 600; letter-spacing: .02em; color: var(--sf-side-muted); padding-left: .1rem; }
    .fi-sidebar .sf-brand-color, .fi-simple-layout .sf-brand-white, .fi-simple-layout .sf-brand-sub { display: none; }
    .fi-simple-layout .sf-brand img { height: 2.4rem; }
    /* Collapse button to the right of the logo */
    .fi-sidebar-header .fi-sidebar-close-collapse-sidebar-btn { order: 2; margin-inline-start: .5rem; }
    .fi-sidebar-header .fi-icon-btn, .fi-sidebar-header .fi-icon-btn .fi-icon { color: var(--sf-side-text) !important; }
    .fi-sidebar-header .fi-icon-btn:hover { background: var(--sf-side-hover) !important; }

    /* ── Top bar: only the notifications bell and the profile menu, at the top right ──
       The dark sidebar keeps the full height (with the logo); the bar sits to its right. */
    .fi-topbar { background: #fff; box-shadow: none !important; border-bottom: 1px solid var(--sf-line); --tw-ring-shadow: 0 0 #0000 !important; }
    .dark .fi-topbar { background: #120E38; border-color: #29235A; }
    .fi-topbar-end { gap: .35rem; }
    .fi-topbar .sf-brand-white, .fi-topbar .sf-brand-sub, .dark .fi-topbar .sf-brand-color { display: none; }
    .dark .fi-topbar .sf-brand-white { display: block; }
    .fi-topbar .fi-user-menu-trigger .fi-avatar { box-shadow: 0 0 0 2px var(--sf-lavender); }
    @media (min-width: 64rem) {
        .fi-body-has-topbar .fi-main-sidebar { top: 0 !important; height: 100dvh !important; margin-top: calc(-1 * var(--topbar-height, 4rem)); z-index: 31; }
        .fi-body-has-topbar .fi-sidebar-header { display: flex !important; }
        .fi-topbar { padding-inline-start: calc(var(--sidebar-width, 15.5rem) + 1rem); }
        body:has(.fi-main-sidebar:not(.fi-sidebar-open)) .fi-topbar { padding-inline-start: calc(var(--collapsed-sidebar-width, 4.5rem) + 1rem); }
        .fi-topbar .fi-logo, .fi-topbar-start > a { display: none !important; }
    }

    /* Media library */
    .fi-ta-record-content-ctn, .fi-ta-record-content { min-width: 0; }
    .sf-trunc, .sf-trunc * { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
    .sf-media-prev { aspect-ratio: 4 / 3; width: 100%; border-radius: 4px; overflow: hidden; background: var(--sf-soft); border: 1px solid var(--sf-line); display: grid; place-items: center; }
    .sf-media-prev.sm { width: 3.25rem; height: 3.25rem; aspect-ratio: auto; }
    .sf-media-prev img { width: 100%; height: 100%; object-fit: cover; }
    .sf-media-ext { display: grid; justify-items: center; gap: .35rem; color: var(--sf-violet); }
    .sf-media-ext .fi-icon { width: 2rem; height: 2rem; }
    .sf-media-prev.sm .fi-icon { width: 1.25rem; height: 1.25rem; }
    .sf-media-prev.sm b { font-size: .6rem; }
    .sf-media-ext b { font-size: .72rem; letter-spacing: .04em; }
    .dark .sf-media-prev { background: #16113F; border-color: #29235A; }

    /* Search in the sidebar */
    .fi-sidebar-header-controls { padding: .75rem .75rem 0; border: 0 !important; }
    .fi-sidebar-header-controls::after { display: none; }
    .fi-sidebar .fi-global-search-field .fi-input-wrp {
        background: rgb(255 255 255 / .07) !important; --tw-ring-color: var(--sf-side-line) !important; box-shadow: inset 0 0 0 1px var(--sf-side-line) !important;
    }
    .fi-sidebar .fi-global-search-field input { color: #fff !important; }
    .fi-sidebar .fi-global-search-field input::placeholder { color: var(--sf-side-muted) !important; }
    .fi-sidebar .fi-global-search-field .fi-icon { color: var(--sf-side-muted) !important; }

    /* Navigation */
    .fi-sidebar-nav { padding: 1rem .7rem 1.25rem; gap: 1.1rem; scrollbar-color: rgb(255 255 255 / .15) transparent; }
    .fi-sidebar-nav-groups { margin-inline: 0; gap: 1.1rem; }
    .fi-sidebar-item-btn { padding: .48rem .65rem; border-radius: 3px; }
    .fi-sidebar-item-btn > .fi-icon,
    .fi-sidebar-group-btn .fi-icon,
    .fi-sidebar-group-dropdown-trigger-btn .fi-icon,
    .fi-sidebar-database-notifications-btn > .fi-icon { color: var(--sf-side-muted) !important; }
    .fi-sidebar-item-label,
    .fi-sidebar-database-notifications-btn-label { color: var(--sf-side-text) !important; font-weight: 500; }
    .fi-sidebar-group-label { color: var(--sf-side-muted) !important; font-size: .7rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }
    .fi-sidebar-group-collapse-btn .fi-icon { color: var(--sf-side-muted) !important; }
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:hover,
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:focus-visible,
    .fi-sidebar-group-dropdown-trigger-btn:hover,
    .fi-sidebar-database-notifications-btn:hover { background: var(--sf-side-hover) !important; }
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:hover > .fi-sidebar-item-label,
    .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:hover > .fi-icon { color: #fff !important; }
    /* Active item: purple fill with a bright left edge, like the storefront account menu. */
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--sf-purple) !important; box-shadow: inset 3px 0 0 var(--sf-accent); }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-icon,
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label { color: #fff !important; }
    .fi-sidebar-group.fi-active .fi-sidebar-group-dropdown-trigger-btn { background: var(--sf-purple) !important; }
    .fi-sidebar-group.fi-active .fi-sidebar-group-dropdown-trigger-btn .fi-icon { color: #fff !important; }
    .fi-sidebar-item-badge-ctn .fi-badge { background: rgb(255 255 255 / .12) !important; color: #fff !important; --tw-ring-color: transparent !important; }
    .fi-sidebar-item-grouped-border-part { background: var(--sf-side-muted) !important; }
    .fi-sidebar-item-grouped-border-part-not-first,
    .fi-sidebar-item-grouped-border-part-not-last { background: rgb(255 255 255 / .15) !important; }

    /* User menu at the bottom of the sidebar */
    .fi-sidebar-footer { border-top: 1px solid var(--sf-side-line) !important; padding: .6rem .7rem; }
    .fi-sidebar .fi-user-menu-trigger, .fi-sidebar .fi-user-menu .fi-dropdown-trigger > button { color: var(--sf-side-text) !important; }
    .fi-sidebar .fi-user-menu-trigger:hover { background: var(--sf-side-hover) !important; }
    .fi-sidebar .fi-user-menu-trigger .fi-icon, .fi-sidebar .fi-user-menu-trigger-text { color: var(--sf-side-text) !important; }

    /* Mobile: the open-menu button over the page */
    .fi-layout-sidebar-toggle-btn-ctn { background: var(--sf-indigo); }
    .fi-layout-sidebar-toggle-btn .fi-icon { color: #fff !important; }

    /* ── Content: storefront cards, small corners, hairline borders ─────────── */
    .fi-header-heading { font-weight: 800; letter-spacing: -.02em; color: var(--sf-indigo); }
    .dark .fi-header-heading { color: #F1ECFB; }
    .fi-header-subheading, .fi-breadcrumbs { color: #6E6893; }
    .fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-fo-repeater-item, .fi-in-repeatable-item,
    .fi-modal-window, .fi-dropdown-panel, .fi-wi-chart .fi-section {
        box-shadow: none !important; --tw-ring-color: var(--sf-line) !important;
    }
    .dark .fi-section, .dark .fi-ta-ctn, .dark .fi-wi-stats-overview-stat, .dark .fi-modal-window, .dark .fi-dropdown-panel {
        background: #16113F !important; --tw-ring-color: #29235A !important;
    }
    .fi-section-header-heading, .fi-ta-header-heading, .fi-modal-heading { font-weight: 700; color: var(--sf-indigo); }
    .dark .fi-section-header-heading, .dark .fi-ta-header-heading, .dark .fi-modal-heading { color: #F1ECFB; }
    .fi-wi-stats-overview-stat-value { font-weight: 800; letter-spacing: -.02em; color: var(--sf-indigo); }
    .dark .fi-wi-stats-overview-stat-value { color: #F1ECFB; }
    .fi-ta-header-cell { background: var(--sf-soft); }
    .dark .fi-ta-header-cell { background: #120E38; }
    .fi-ta-header-cell-label { font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #6E6893; }
    .fi-btn { font-weight: 700; }
    .fi-badge { font-weight: 700; }
    .fi-input-wrp:not(:focus-within) { --tw-ring-color: #D9D3E8; }
    .dark .fi-input-wrp:not(:focus-within) { --tw-ring-color: #29235A; }
    .fi-tabs { box-shadow: none !important; --tw-ring-color: var(--sf-line) !important; }

    /* Sign-in pages: brand colour band like the storefront's account pages */
    .fi-simple-layout { background: linear-gradient(180deg, var(--sf-indigo) 0 38%, var(--sf-soft) 38% 100%); }
    .dark .fi-simple-layout { background: linear-gradient(180deg, var(--sf-indigo) 0 38%, #0D0A2B 38% 100%); }
    .fi-simple-main { box-shadow: 0 18px 50px rgb(27 19 86 / .16) !important; --tw-ring-color: var(--sf-line) !important; }
</style>
