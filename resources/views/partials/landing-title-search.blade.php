@include('admin.partials.title-search', ['public' => true])
<style>
    .landing-search-icon { position: absolute; inset-inline-start: 1rem; top: 50%; transform: translateY(-50%); display: flex; color: var(--brand-accent); pointer-events: none; }
    .landing-search-icon svg { width: 1.15rem; height: 1.15rem; }
    .landing-title-search #title-query { padding: .65rem 1rem .65rem 2.75rem; font-size: 1rem; background: var(--brand-surface); color: var(--brand-text); border: 2px solid var(--brand-accent); box-shadow: var(--brand-shadow); }
    .landing-title-search #title-query::placeholder { color: var(--brand-text); font-weight: 500; opacity: 1; }
    .landing-title-search #title-results { width: 100%; }
</style>
