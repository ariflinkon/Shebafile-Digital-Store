{{-- Applies the remembered menu width before the page paints (no jump). --}}
<script>try { const w = localStorage.getItem('sf-admin-sidebar'); if (w) document.documentElement.style.setProperty('--sidebar-width', w); } catch (_) {}</script>
