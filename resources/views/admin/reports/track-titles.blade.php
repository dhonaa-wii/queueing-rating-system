<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $track }} · Research titles</title>
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    @include('partials.theme-head')
    <style>
        main { padding: clamp(1rem, 3vw, 3rem); }
        header, .toolbar, .row-actions { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem; }
        header { justify-content: space-between; margin-bottom: 1rem; }
        h1 { font-size: 1.4rem; font-weight: 650; }
        .jump-search { position: relative; width: min(24rem, 100%); justify-self: center; }
        @media screen {
            header { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 24rem) minmax(0, 1fr); }
            header h1 { overflow-wrap: anywhere; }
            .toolbar { justify-content: flex-end; }
        }
        @media screen and (max-width: 55rem) {
            header { grid-template-columns: 1fr; }
            .toolbar { justify-content: center; }
        }
        #jump-results { position: absolute; top: calc(100% + .35rem); right: 0; width: min(26rem, 85vw); max-height: 45vh; overflow: auto; z-index: 2; padding: .3rem; border-radius: .65rem; border: 1px solid var(--brand-border); background: var(--brand-surface); box-shadow: var(--brand-shadow); }
        #jump-results a { display: block; padding: .45rem .65rem; color: var(--brand-text); text-decoration: none; border-radius: .35rem; }
        #jump-results a:is(:hover,:focus-visible) { background: var(--brand-accent-tint); }
        .table-wrap { overflow-x: auto; border: 1px solid var(--brand-border); border-radius: .6rem; }
        .track-table { width: 100%; min-width: 44rem; font-size: .85rem; }
        .track-table th, .track-table td { vertical-align: top; padding: .7rem .85rem; overflow-wrap: anywhere; }
        .track-table th { background: var(--brand-surface-alt); text-transform: uppercase; letter-spacing: .05em; font-size: .7rem; color: var(--brand-muted); }
        .track-table td { border-top: 1px solid var(--brand-border); }
        .track-table th:nth-child(2) { width: 8rem; }
        .track-table th:nth-child(3) { width: 37%; }
        .track-table tr:focus { outline: 2px solid var(--brand-accent); outline-offset: -2px; background: var(--brand-accent-tint); }
        .category { font-size: .78rem; color: var(--brand-muted); }
        .reference { font-size: .78rem; color: var(--brand-accent); font-weight: 600; }
        .row-actions { float: right; margin: 0 0 .4rem .7rem; }
        .row-actions .btn { font-size: .72rem; padding: .15rem .5rem; }
        .remark { white-space: pre-line; }
        @media print {
            .no-print, body.print-one .track-table tbody tr:not(.print-row), body.print-one .count { display: none !important; }
            main { padding: 0; }
            .table-wrap { overflow: visible; border: 0; }
            .track-table { min-width: 0; font-size: 9pt; }
            .track-table tr { break-inside: avoid; }
            .track-table tr:focus { outline: none; background: transparent; }
        }
    </style>
</head>
<body><main>
    <div class="d-none d-print-block">@include('admin.reports.partials.track-letterhead')</div>
    <header>
        <div><h1>{{ $track }} · Research titles</h1><div class="category count">{{ $rows->count() }} {{ Str::plural('title', $rows->count()) }}</div></div>
        <div class="jump-search no-print">
            <input type="search" class="form-control rounded-pill" placeholder="Search titles in this track" aria-label="Search titles in this track" aria-controls="jump-results" autocomplete="off">
            <div id="jump-results" hidden></div>
        </div>
        <div class="toolbar no-print">
            <button type="button" data-print class="btn btn-outline-brand">Print all</button>
            <a class="btn btn-brand" href="{{ route(($public ?? false) ? 'landing.track-titles' : 'admin.dashboard.track-titles', ['track' => $track, 'pdf' => 1]) }}">Export all to PDF</a>
        </div>
    </header>
    <div class="table-wrap">@include('admin.reports.partials.track-titles-table', ['pdf' => false])</div>
</main>
<script>
(() => {
    const search = document.querySelector('.jump-search');
    const input = search.querySelector('input');
    const results = document.getElementById('jump-results');
    const titles = Array.from(document.querySelectorAll('.project-title'), title => ({
        title: title.textContent, row: title.closest('tr'),
    }));
    function suggest() {
        const term = input.value.trim().toLocaleLowerCase();
        results.replaceChildren();
        results.hidden = !term;
        if (!term) return;
        for (const {title, row} of titles) {
            if (!title.toLocaleLowerCase().includes(term)) continue;
            const link = document.createElement('a');
            link.href = '#' + row.id;
            link.textContent = title;
            const context = document.createElement('small');
            context.className = 'category d-block';
            context.textContent = row.querySelector('.category').textContent;
            link.append(context);
            link.addEventListener('click', event => {
                event.preventDefault();
                results.hidden = true;
                row.focus({preventScroll: true});
                row.scrollIntoView({block: 'center'});
            });
            results.append(link);
        }
        if (!results.childElementCount) results.textContent = 'No matching titles.';
    }
    input.addEventListener('input', suggest);
    input.addEventListener('focus', suggest);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            input.focus();
            results.hidden = true;
        }
    });
    for (const type of ['pointerdown', 'focusin']) {
        document.addEventListener(type, event => {
            if (!search.contains(event.target)) results.hidden = true;
        });
    }
    document.addEventListener('click', event => {
        const print = event.target.closest('[data-print]');
        if (!print) return;
        const row = print.closest('tr');
        document.querySelector('.print-row')?.classList.remove('print-row');
        document.body.classList.toggle('print-one', Boolean(row));
        row?.classList.add('print-row');
        window.print();
    });
    window.addEventListener('afterprint', () => document.body.classList.remove('print-one'));
})();
</script>
</body>
</html>
