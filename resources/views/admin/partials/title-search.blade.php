@php($public = $public ?? false)
<div class="title-search {{ $public ? 'landing-title-search' : '' }}" role="search"
     data-url="{{ route($public ? 'landing.titles' : 'admin.dashboard.titles') }}" data-tracks="{{ route($public ? 'landing.tracks' : 'admin.dashboard.tracks') }}">
    @if ($public)<span class="landing-search-icon" aria-hidden="true"><x-icon name="search" /></span>@endif
    <input id="title-query" type="search" class="form-control form-control-sm rounded-pill"
           aria-label="{{ $public ? 'Search titles' : 'Search research titles' }}" aria-controls="title-results"
           placeholder="{{ $public ? 'Search titles' : 'Search titles or /track' }}" autocomplete="off" maxlength="300">
    <div id="title-results" hidden>
        <div data-matches>
            @if ($public)
                <p class="title-search-hint">Search by track with <strong>/track</strong>, for example <strong>/web</strong>.</p>
            @endif
            <div data-match-list></div>
        </div>
        <section data-detail aria-labelledby="title-detail-heading" hidden>
            <button type="button" class="title-back">Back</button>
            <div class="title-detail-content">
                <h3 id="title-detail-heading"></h3>
                <div data-detail-body aria-live="polite"></div>
            </div>
        </section>
    </div>
    <span class="visually-hidden" role="status" data-search-status></span>
</div>

@push('styles')
<style>
    .title-search { position: relative; min-width: 0; width: min(20rem, 32vw); }
    #title-query { background: var(--brand-surface-alt); color: var(--brand-text); border-color: var(--brand-border); padding-inline: .85rem; }
    #title-query::placeholder { color: var(--brand-muted); }
    #title-query:focus-visible { outline: 2px solid var(--brand-accent); outline-offset: 1px; }
    #title-results { position: absolute; z-index: 1020; top: calc(100% + .45rem); left: 0; width: min(27rem, 100% + 8rem); max-height: min(55vh, 26rem); overflow: auto; overscroll-behavior: contain; border-radius: .85rem; background: var(--brand-surface); color: var(--brand-text); border: 1px solid var(--brand-border); box-shadow: 0 .5rem 1.5rem rgba(0,0,0,.14); }
    #title-results ul { list-style: none; padding: 0; margin: 0; }
    #title-results button, [data-matches] p { margin: 0; padding: .65rem .9rem; overflow-wrap: anywhere; font-size: .85rem; }
    #title-results button { width: 100%; text-align: start; border: 0; background: transparent; color: inherit; }
    #title-results .title-search-hint { font-size: .78rem; color: var(--brand-muted); border-bottom: 1px solid var(--brand-border); }
    #title-results button:hover, #title-results button:focus-visible { background: var(--brand-accent-tint); color: var(--brand-accent); }
    #title-results .track-link { display: block; padding: .65rem .9rem; font-size: .85rem; font-weight: 600; color: inherit; text-decoration: none; }
    #title-results .track-link:is(:hover, :focus-visible) { background: var(--brand-accent-tint); color: var(--brand-accent); }
    #title-results button:focus-visible { outline: 2px solid var(--brand-accent); outline-offset: -2px; }
    #title-results .title-back { color: var(--brand-accent); font-size: .78rem; font-weight: 600; border-bottom: 1px solid var(--brand-border); }
    .title-detail-content { padding: .65rem .9rem; font-size: .85rem; overflow-wrap: anywhere; }
    #title-detail-heading { margin: 0; font: inherit; font-weight: 700; }
    .title-detail-content h4 { margin: .85rem 0 .25rem; padding-top: .65rem; border-top: 1px solid var(--brand-border); font: inherit; font-weight: 600; }
    .title-detail-content h5 { margin: .55rem 0 .2rem; font: inherit; font-weight: 600; }
    .title-detail-content p { margin: .2rem 0; }
    #title-results.is-detail { height: var(--detail-height); max-height: var(--detail-height); }
    .title-person { padding-block: .15rem; }
    .title-person span { display: inline-block; min-width: 4rem; color: var(--brand-muted); }
    .title-remark { white-space: pre-line; }
    #title-results li + li { border-top: 1px solid var(--brand-border); }
    #title-results small { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; margin-top: .2rem; color: var(--brand-muted); }
    .title-track { border-radius: 1rem; padding: .1rem .5rem; color: var(--brand-accent); background: var(--brand-accent-tint); }
    @media (min-width: 576px) {
        .admin-topbar .title-search { margin-inline-start: 1rem; }
    }
    @media (max-width: 575.98px) {
        .admin-topbar { position: relative; flex-wrap: wrap; padding-bottom: 3.4rem; }
        .admin-topbar .title-search { position: absolute; bottom: .65rem; left: 1.5rem; right: 1.5rem; width: auto; }
        #title-results { width: 100%; }
    }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const search = document.querySelector('.title-search');
    const input = search.querySelector('input');
    const panel = document.getElementById('title-results');
    const status = search.querySelector('[data-search-status]');
    let timer;
    let active;
    const matches = panel.querySelector('[data-matches]');
    const matchList = matches.querySelector('[data-match-list]');
    const detail = panel.querySelector('[data-detail]');
    const back = detail.querySelector('.title-back');
    const body = detail.querySelector('[data-detail-body]');
    let selected;
    let resultScroll;
    let detailRequest;

    function fitDetail() {
        if (detail.hidden) return;
        const viewport = window.visualViewport;
        const bottom = viewport ? viewport.offsetTop + viewport.height : window.innerHeight;
        const height = Math.max(0, bottom - panel.getBoundingClientRect().top - 8);
        panel.style.setProperty('--detail-height', height + 'px');
    }
    window.addEventListener('resize', fitDetail);
    window.visualViewport?.addEventListener('resize', fitDetail);
    window.visualViewport?.addEventListener('scroll', fitDetail);

    function showMatches() {
        detailRequest?.abort();
        panel.classList.remove('is-detail');
        detail.hidden = true;
        matches.hidden = false;
        panel.scrollTop = resultScroll;
        selected.focus({preventScroll: true});
    }

    async function showDetails(row, button) {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        selected = button;
        resultScroll = panel.scrollTop;
        matches.hidden = true;
        detail.hidden = false;
        fitDetail();
        panel.classList.add('is-detail');
        panel.scrollTop = 0;
        detail.querySelector('h3').textContent = row.title;
        body.textContent = 'Loading details…';
        back.focus({preventScroll: true});
        try {
            const url = new URL(search.dataset.url + '/' + row.group_id);
            url.searchParams.set('title', row.title);
            const response = await fetch(url, {signal: request.signal, headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (!response.ok || response.redirected) throw new Error();
            const html = await response.text();
            if (!request.signal.aborted) body.innerHTML = html;
        } catch (error) {
            if (!request.signal.aborted) body.textContent = 'Couldn’t load details. Go back and select the title to try again.';
        }
    }

    back.addEventListener('click', showMatches);

    function close() {
        clearTimeout(timer);
        active?.abort();
        detailRequest?.abort();
        panel.classList.remove('is-detail');
        detail.hidden = true;
        matches.hidden = false;
        panel.hidden = true;
        status.textContent = '';
    }

    function message(text) {
        const paragraph = document.createElement('p');
        paragraph.textContent = text;
        matchList.replaceChildren(paragraph);
        status.textContent = text;
    }

    function schedule() {
        close();
        const term = input.value.trim();
        if (!term) return;
        panel.hidden = false;
        message('Searching…');
        timer = setTimeout(async () => {
            const request = new AbortController();
            active = request;
            try {
                const tracks = term.startsWith('/');
                const url = new URL(tracks ? search.dataset.tracks : search.dataset.url);
                url.searchParams.set('q', term);
                const response = await fetch(url, {signal: request.signal, headers: {Accept: 'application/json'}});
                if (!response.ok) throw new Error();
                const rows = await response.json();
                if (request.signal.aborted) return;
                if (!rows.length) {
                    message(tracks ? 'No matching tracks.' : 'No matching research titles.');
                    return;
                }
                const list = document.createElement('ul');
                for (const row of rows) {
                    const item = document.createElement('li');
                    if (tracks) {
                        const link = document.createElement('a');
                        link.className = 'track-link';
                        link.href = row.url;
                        link.target = '_blank';
                        link.rel = 'noopener';
                        link.textContent = '/' + row.track;
                        item.append(link);
                        list.append(item);
                        continue;
                    }
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.addEventListener('click', () => showDetails(row, button));
                    const title = document.createElement('strong');
                    title.textContent = row.title;
                    const details = document.createElement('small');
                    details.textContent = [row.college, row.category].filter(Boolean).join(' · ');
                    if (row.track) {
                        const badge = document.createElement('span');
                        badge.className = 'title-track';
                        badge.textContent = row.track;
                        details.append(badge);
                    }
                    button.append(title, details);
                    item.append(button);
                    list.append(item);
                }
                matchList.replaceChildren(list);
                status.textContent = rows.length + (tracks ? ' matching tracks' : ' matching titles');
            } catch (error) {
                if (!request.signal.aborted) message('Couldn’t load titles. Try again.');
            }
        }, 180);
    }

    input.addEventListener('input', schedule);
    input.addEventListener('focus', schedule);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            if (!detail.hidden) {
                showMatches();
                return;
            }
            input.focus();
            close();
        }
    });
    document.addEventListener('pointerdown', event => {
        if (!search.contains(event.target)) close();
    });
    document.addEventListener('focusin', event => {
        if (!search.contains(event.target)) close();
    });
})();
</script>
@endpush
