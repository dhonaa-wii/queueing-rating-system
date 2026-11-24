@extends('layouts.app')

@section('title', 'Register — ' . $category->name)

@php
    $regStatus = $category->registrationWindowStatus();
    $isOpen = $regStatus === 'Open';
    $isTechPitch = $category->presentationMode?->code === 'TECH_PITCH';
    $primaryRoleLabel = $isTechPitch ? 'Presenter' : 'Leader';
    $personFields = ['last_name', 'first_name', 'middle_name', 'sex', 'section', 'research_track_name'];
    $trackOptions = $category->activeTrackNames();
@endphp

@section('back-link')
    @include('partials.back-link', ['href' => route('student.categories.index')])
@endsection

@section('content')
    <div class="reg-shell">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1">Register — {{ $category->name }}</h1>
            <p class="text-brand-muted mb-0">
                {{ $category->academicYear->name ?? '' }} &middot; {{ $category->semester->name ?? '' }} &middot; {{ $category->college->name ?? '' }}
            </p>
        </div>
        <a href="{{ route('student.categories.schedule', $category) }}" class="btn btn-outline-brand"><x-icon name="calendar" /> View Schedule</a>
    </div>

    @if (! $isOpen)
        <div class="card-brand p-4 mb-4">
            <p class="mb-0 text-brand-accent">
                Registration for this category is not currently open
                @if ($regStatus === 'Scheduled')
                    &mdash; it opens {{ $category->registration_opens_at->format('M j, Y g:i A') }}.
                @elseif ($regStatus === 'Closed')
                    &mdash; it closed {{ $category->registration_closes_at->format('M j, Y g:i A') }}.
                @else
                    .
                @endif
            </p>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger py-2 px-3 small mb-4" style="background-color: var(--brand-danger-tint); border-color: var(--brand-danger); color: var(--brand-danger);">
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('student.categories.registration.store', $category) }}" id="registration-form" novalidate>
        @csrf

        <div class="reg-panel">
        <div class="reg-panel-head">
            <h2 class="reg-panel-title">Group Registration</h2>
        </div>

        <section class="reg-section">
            <h3 class="reg-section-title">{{ $isTechPitch ? 'Presenter' : 'Group Leader' }}</h3>
            @include('partials.person-fields', [
                'nameFor' => fn ($field) => 'leader_'.$field,
                'idBase' => 'leader',
                'values' => collect($personFields)->mapWithKeys(fn ($f) => [$f => old('leader_'.$f)])->all(),
                'trackRequired' => $category->research_track_required,
                'trackOptions' => $trackOptions,
                'required' => true,
                'disabled' => ! $isOpen,
                'showErrors' => true,
            ])
        </section>

        @if ($memberSlots > 0)
            <section class="reg-section">
                <h3 class="reg-section-title">Group Members</h3>
                <p class="text-brand-muted small mb-2">
                    Up to {{ $memberSlots }} additional member{{ $memberSlots > 1 ? 's' : '' }}. A {{ strtolower($primaryRoleLabel) }}-only group is also valid
                    &mdash; leave a row blank to skip it. If you fill in a member, every field in that row is required.
                </p>

                @include('partials.person-fields-head', ['trackRequired' => $category->research_track_required])

                @for ($i = 0; $i < $memberSlots; $i++)
                    <div class="member-row">
                        @include('partials.person-fields', [
                            'rowLabel' => $i + 1,
                            'nameFor' => fn ($field) => "members[$i][$field]",
                            'idBase' => "member_$i",
                            'values' => collect($personFields)->mapWithKeys(fn ($f) => [$f => old("members.$i.$f")])->all(),
                            'trackRequired' => $category->research_track_required,
                            'trackOptions' => $trackOptions,
                            'required' => false,
                            'disabled' => ! $isOpen,
                            'showErrors' => true,
                        ])
                    </div>
                @endfor
            </section>
        @endif

        <section class="reg-section">
            <h3 class="reg-section-title">Project Information</h3>

            @if ($isTitleProposal)
                @php $requiredTitleCount = $category->required_proposed_title_count ?? 1; @endphp
                <p class="text-brand-muted small mb-3">
                    Submit exactly {{ $requiredTitleCount }} proposed research title{{ $requiredTitleCount > 1 ? 's' : '' }}.
                </p>
                @for ($i = 0; $i < $requiredTitleCount; $i++)
                    <div class="mb-2">
                        <label for="proposed_title_{{ $i }}" class="form-label">Proposed Title {{ $i + 1 }} <span class="text-brand-accent">*</span></label>
                        <textarea name="proposed_titles[{{ $i }}]" id="proposed_title_{{ $i }}" class="form-control reg-title-input" rows="1" maxlength="300" required
                                  @disabled(! $isOpen)>{{ old("proposed_titles.$i") }}</textarea>
                        <div class="invalid-feedback" data-error-for="proposed_titles.{{ $i }}"></div>
                    </div>
                @endfor
            @else
                <div class="mb-1">
                    <label for="project_title" class="form-label">Project Title <span class="text-brand-accent">*</span></label>
                    <textarea name="project_title" id="project_title" class="form-control reg-title-input" rows="1" maxlength="255" required
                              @disabled(! $isOpen)>{{ old('project_title') }}</textarea>
                    <div class="invalid-feedback" data-error-for="project_title"></div>
                </div>
            @endif

            @if ($category->technical_adviser_required)
                <div class="mb-1 mt-3">
                    <label for="technical_adviser_user_id" class="form-label">Technical Adviser <span class="text-brand-accent">*</span></label>
                    <select name="technical_adviser_user_id" id="technical_adviser_user_id" class="form-select" required data-adviser-select @disabled(! $isOpen)>
                        <option value="">Select your adviser&hellip;</option>
                        @php
                            $adviserOptions = $category->choosablePanelists();
                            $adviserLabelCounts = $adviserOptions->countBy(fn ($panelist) => mb_strtolower(\App\Models\PresentationCategory::panelistName($panelist)));
                        @endphp
                        @foreach ($adviserOptions as $adviser)
                            @php $adviserName = \App\Models\PresentationCategory::panelistName($adviser); @endphp
                            <option value="{{ $adviser->id }}" @selected((string) old('technical_adviser_user_id') === (string) $adviser->id)>{{ $adviserName }}@if (($adviserLabelCounts[mb_strtolower($adviserName)] ?? 0) > 1) · {{ $adviser->username }}@endif</option>
                        @endforeach
                    </select>
                    <div class="invalid-feedback" data-error-for="technical_adviser_user_id"></div>
                </div>
            @endif
        </section>

        @if ($category->groupsChoosePanelists())
            @php $panelSeats = (int) $category->panelist_count; @endphp
            <section class="reg-section">
                <h3 class="reg-section-title">Panel</h3>
                @for ($i = 0; $i < $panelSeats; $i++)
                    <div class="mb-2">
                        <label for="panelist_choice_{{ $i }}" class="form-label">{{ $i === 0 ? 'Chair' : 'Member '.$i }} <span class="text-brand-accent">*</span></label>
                        <select name="panelist_choices[{{ $i }}]" id="panelist_choice_{{ $i }}" class="form-select" required data-panelist-choice @disabled(! $isOpen)>
                            <option value="">Select a panelist&hellip;</option>
                            @foreach ($category->choosablePanelists() as $panelist)
                                <option value="{{ $panelist->id }}" @selected((string) old("panelist_choices.$i") === (string) $panelist->id)>{{ \App\Models\PresentationCategory::panelistName($panelist) }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" data-error-for="panelist_choices.{{ $i }}"></div>
                    </div>
                @endfor
            </section>
        @endif

        <div class="reg-panel-foot">
            <div class="text-brand-muted small" id="form-error-summary"></div>
            <button type="button" class="btn btn-brand" id="review-btn" @disabled(! $isOpen)><x-icon name="send" /> Review & Submit</button>
        </div>
        </div>
    </form>

    <div class="modal fade" id="review-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Review Your Registration</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-brand-muted small mb-3">
                        Registrations cannot be edited after submission &mdash; any correction must be requested from
                        an administrator. Please check everything below before confirming.
                    </p>
                    <dl class="detail-list small" id="review-content"></dl>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-brand" data-bs-dismiss="modal"><x-icon name="arrow-left" /> Back to Edit</button>
                    <button type="button" class="btn btn-brand" id="confirm-submit-btn"><x-icon name="check" /> Confirm & Submit</button>
                </div>
            </div>
        </div>
    </div>
    </div>
@endsection

@push('styles')
    <style>
        /* Capped so the one-line person rows keep name-sized fields instead
           of stretching across a wide screen. */
        .reg-shell {
            max-width: 62rem;
            margin-inline: auto;
        }

        /* Same surface, radius, type scale and compact controls as the
           system's modals (theme-head), laid out inline as a page panel. */
        .reg-shell {
            --reg-fs: clamp(0.84rem, 0.79rem + 0.18vw, 0.9rem);
            --reg-fs-sm: clamp(0.78rem, 0.74rem + 0.14vw, 0.83rem);
            --reg-fs-xs: clamp(0.7rem, 0.68rem + 0.1vw, 0.75rem);
            --reg-fs-title: clamp(0.95rem, 0.89rem + 0.25vw, 1.06rem);
            --reg-pad-x: clamp(0.95rem, 0.75rem + 0.6vw, 1.35rem);
            font-size: var(--reg-fs);
            line-height: 1.5;
        }

        .reg-shell h1.h4 {
            font-size: clamp(1.1rem, 1rem + 0.5vw, 1.35rem);
        }

        .reg-shell .card-brand {
            background-color: var(--brand-surface-alt);
            border-radius: 1rem;
            padding: 0.85rem var(--reg-pad-x) !important;
            margin-bottom: 1rem !important;
            font-size: var(--reg-fs-sm);
        }

        .reg-panel {
            background-color: var(--brand-surface-alt);
            border: 1px solid var(--brand-border);
            border-radius: 1rem;
            box-shadow: 0 1rem 2.5rem -1.25rem rgba(0, 0, 0, 0.3);
            overflow: hidden;
        }

        .reg-panel-head,
        .reg-panel-foot {
            padding: 0.8rem var(--reg-pad-x);
        }

        .reg-panel-head {
            border-bottom: 1px solid var(--brand-border);
        }

        .reg-panel-title {
            margin: 0;
            font-size: var(--reg-fs-title);
            font-weight: 600;
            letter-spacing: -0.005em;
        }

        .reg-panel-foot {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid var(--brand-border);
        }

        .reg-section {
            padding: 0.9rem var(--reg-pad-x);
        }

        .reg-section + .reg-section {
            border-top: 1px solid var(--brand-border);
        }

        .reg-section-title {
            margin: 0 0 0.55rem;
            font-size: var(--reg-fs);
            font-weight: 600;
        }

        /* Member rows are compact one-liners under a single label header
           (partials.person-fields-head); they only need a small gap. */
        .person-fields-head {
            margin-bottom: 0.3rem;
        }

        .member-row + .member-row {
            margin-top: 0.45rem;
        }

        .reg-shell .form-label {
            font-size: var(--reg-fs-sm);
            font-weight: 500;
            margin-bottom: 0.25rem;
            color: var(--brand-text);
        }

        .reg-shell .form-control,
        .reg-shell .form-select {
            font-size: var(--reg-fs-sm);
            padding: 0.3rem 0.6rem;
            line-height: 1.45;
            border-radius: 0.5rem;
        }

        .reg-shell .form-select {
            padding-right: 1.9rem;
            background-position: right 0.55rem center;
            background-size: 12px 9px;
        }

        .reg-shell .form-control:focus,
        .reg-shell .form-select:focus {
            box-shadow: 0 0 0 0.18rem var(--brand-accent-tint);
        }

        .reg-shell .form-control:disabled,
        .reg-shell .form-select:disabled {
            background-color: transparent;
        }

        .reg-shell .invalid-feedback {
            font-size: var(--reg-fs-xs);
            margin-top: 0.2rem;
        }

        .reg-shell .btn {
            --bs-btn-font-size: var(--reg-fs-sm);
            --bs-btn-padding-y: 0.32rem;
            --bs-btn-padding-x: 0.8rem;
            --bs-btn-border-radius: 0.5rem;
        }

        @media (max-width: 575.98px) {
            .reg-panel-foot > .btn {
                flex: 1 1 auto;
            }
        }

        /* Titles wrap onto as many lines as they need (grown by the script
           below) so a long title stays fully readable while typing, instead
           of scrolling sideways inside a one-line field. */
        .reg-shell .reg-title-input {
            resize: none;
            overflow: hidden;
            min-height: calc(1.45em + 0.6rem + 2px);
        }

        .invalid-feedback[data-error-for] {
            display: none;
        }

        .is-invalid ~ .invalid-feedback[data-error-for],
        .invalid-feedback[data-error-for].is-shown {
            display: block;
        }
    </style>
@endpush

@include('partials.section-input-script')
@include('partials.adviser-panel-exclusion-script')

@push('scripts')
    <script>
        (function () {
            var form = document.getElementById('registration-form');
            if (! form) return;

            var isOpen = {{ $isOpen ? 'true' : 'false' }};
            var isTitleProposal = {{ $isTitleProposal ? 'true' : 'false' }};
            var primaryRoleLabel = @json(strtolower($primaryRoleLabel));
            var memberSlots = {{ $memberSlots }};
            var sectionPattern = /^[1-9][A-Z]$/;
            var fields = ['last_name', 'first_name', 'middle_name', 'sex', 'section'@if ($category->research_track_required), 'research_track_name'@endif];
            var labels = { last_name: 'Last name', first_name: 'First name', middle_name: 'Middle name', sex: 'Sex', section: 'Section', research_track_name: 'Track' };
            var sectionFormatMessage = @json(\App\Services\ResearchGroupRegistrationService::SECTION_FORMAT_MESSAGE);
            var reviewBtn = document.getElementById('review-btn');
            var errorSummary = document.getElementById('form-error-summary');
            var reviewModalEl = document.getElementById('review-modal');
            var reviewModal = reviewModalEl && window.bootstrap ? new bootstrap.Modal(reviewModalEl) : null;
            var confirmSubmitBtn = document.getElementById('confirm-submit-btn');

            function clearErrors() {
                form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
                form.querySelectorAll('.invalid-feedback').forEach(function (el) {
                    el.textContent = '';
                    el.classList.remove('is-shown');
                });
                errorSummary.textContent = '';
            }

            function showError(fieldName, message) {
                var field = form.querySelector('[name="' + fieldName + '"]');
                var feedback = form.querySelector('[data-error-for="' + fieldName.replace(/\[(\d+)\]/g, '.$1').replace(/\[([a-z_]+)\]/g, '.$1') + '"]');

                if (field) field.classList.add('is-invalid');
                if (feedback) {
                    feedback.textContent = message;
                    feedback.classList.add('is-shown');
                }
            }

            function val(name) {
                var el = form.querySelector('[name="' + name + '"]');
                return el ? el.value.trim() : '';
            }

            function validate() {
                clearErrors();
                var valid = true;
                var errors = [];

                if (! isOpen) {
                    errors.push('Registration is not currently open for this presentation.');
                    valid = false;
                }

                function personAt(nameFor) {
                    var person = {};
                    fields.forEach(function (f) { person[f] = val(nameFor(f)); });
                    return person;
                }

                function identity(p) {
                    return [p.last_name, p.first_name, p.middle_name].join('|').toLowerCase();
                }

                var leader = personAt(function (f) { return 'leader_' + f; });

                var optional = ['middle_name'];

                fields.forEach(function (f) {
                    if (! leader[f] && optional.indexOf(f) === -1) {
                        showError('leader_' + f, labels[f] + ' is required.');
                        valid = false;
                    }
                });

                if (leader.section && ! sectionPattern.test(leader.section)) {
                    showError('leader_section', sectionFormatMessage);
                    valid = false;
                }

                var seen = [identity(leader)];
                var members = [];

                for (var i = 0; i < memberSlots; i++) {
                    var member = personAt(function (f) { return 'members[' + i + '][' + f + ']'; });

                    if (fields.every(function (f) { return ! member[f]; })) continue;

                    var missing = fields.filter(function (f) { return ! member[f] && optional.indexOf(f) === -1; });
                    if (missing.length) {
                        missing.forEach(function (f) { showError('members[' + i + '][' + f + ']', labels[f] + ' is required.'); });
                        valid = false;
                        continue;
                    }

                    if (! sectionPattern.test(member.section)) {
                        showError('members[' + i + '][section]', sectionFormatMessage);
                        valid = false;
                        continue;
                    }

                    var key = identity(member);
                    if (seen.indexOf(key) !== -1) {
                        showError('members[' + i + '][last_name]', key === seen[0]
                            ? 'This cannot match the group ' + primaryRoleLabel + '\'s name.'
                            : 'This name is entered more than once.');
                        valid = false;
                        continue;
                    }

                    seen.push(key);
                    members.push(member);
                }

                var projectTitle = '';
                var proposedTitles = [];

                if (isTitleProposal) {
                    for (var t = 0; t < {{ $isTitleProposal ? ($category->required_proposed_title_count ?? 1) : 0 }}; t++) {
                        var title = val('proposed_titles[' + t + ']');
                        if (! title) {
                            showError('proposed_titles[' + t + ']', 'This proposed title is required.');
                            valid = false;
                        }
                        proposedTitles.push(title);
                    }
                } else {
                    projectTitle = val('project_title');
                    if (! projectTitle) {
                        showError('project_title', 'Project title is required.');
                        valid = false;
                    }
                }

                @if ($category->technical_adviser_required)
                    if (! val('technical_adviser_user_id')) {
                        showError('technical_adviser_user_id', 'Technical adviser is required.');
                        valid = false;
                    }
                @endif

                var panelistNames = [];
                var chosen = [];
                form.querySelectorAll('[data-panelist-choice]').forEach(function (select) {
                    if (! select.value) {
                        showError(select.name, 'Choose a panelist for this seat.');
                        valid = false;
                    } else if (chosen.indexOf(select.value) !== -1) {
                        showError(select.name, 'Choose a different panelist for each seat.');
                        valid = false;
                    } else if (select.value === val('technical_adviser_user_id')) {
                        showError(select.name, 'Your technical adviser cannot be one of your panelists.');
                        valid = false;
                    }
                    chosen.push(select.value);
                    panelistNames.push(select.value ? select.options[select.selectedIndex].text : '');
                });

                if (! valid) {
                    errorSummary.textContent = 'Please fix the highlighted fields above.';
                }

                return valid ? {
                    leader: leader,
                    members: members,
                    projectTitle: projectTitle,
                    proposedTitles: proposedTitles,
                    panelists: panelistNames,
                } : null;
            }

            function escapeHtml(str) {
                var div = document.createElement('div');
                div.textContent = str;
                return div.innerHTML;
            }

            function buildReview(data) {
                var rows = [];

                function describe(p) {
                    var parts = [p.last_name + ', ' + p.first_name + (p.middle_name ? ' ' + p.middle_name.charAt(0).toUpperCase() + '.' : ''), p.sex, p.section];
                    if (p.research_track_name) parts.push(p.research_track_name);
                    return parts.map(escapeHtml).join(' &middot; ');
                }

                rows.push([@json($primaryRoleLabel), describe(data.leader)]);

                if (data.members.length) {
                    rows.push(['Members', data.members.map(describe).join('<br>')]);
                } else {
                    rows.push(['Members', 'None &mdash; ' + primaryRoleLabel + '-only group']);
                }

                if (isTitleProposal) {
                    rows.push(['Proposed Titles', data.proposedTitles.map(function (t, i) {
                        return (i + 1) + '. ' + escapeHtml(t);
                    }).join('<br>')]);
                } else {
                    rows.push(['Project Title', escapeHtml(data.projectTitle)]);
                }

                @if ($category->technical_adviser_required)
                    var adviserSelect = document.getElementById('technical_adviser_user_id');
                    rows.push(['Technical Adviser', escapeHtml(adviserSelect.options[adviserSelect.selectedIndex].text)]);
                @endif

                if (data.panelists.length) {
                    rows.push(['Panel', data.panelists.map(function (name, i) {
                        return (i === 0 ? 'Chair' : 'Member ' + i) + ': ' + escapeHtml(name);
                    }).join('<br>')]);
                }

                var html = '';
                rows.forEach(function (row) {
                    html += '<dt>' + row[0] + '</dt><dd>' + row[1] + '</dd>';
                });

                document.getElementById('review-content').innerHTML = html;
            }

            reviewBtn.addEventListener('click', function () {
                var data = validate();
                if (! data) return;

                buildReview(data);

                if (reviewModal) {
                    reviewModal.show();
                } else if (confirm('Submit this registration? It cannot be edited afterward.')) {
                    form.submit();
                }
            });

            confirmSubmitBtn.addEventListener('click', function () {
                confirmSubmitBtn.disabled = true;
                form.submit();
            });
        })();

        // Title fields: grow with the text, and stay one line of data — Enter
        // and pasted line breaks become spaces, since a title has no newlines.
        (function () {
            function grow(el) {
                el.style.height = 'auto';
                el.style.height = el.scrollHeight + 2 + 'px';
            }

            document.querySelectorAll('.reg-title-input').forEach(function (el) {
                grow(el);

                el.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') e.preventDefault();
                });

                el.addEventListener('input', function () {
                    if (/[\r\n]/.test(el.value)) {
                        var pos = el.selectionStart;
                        el.value = el.value.replace(/[\r\n]+/g, ' ');
                        el.setSelectionRange(pos, pos);
                    }
                    grow(el);
                    keepInView(el);
                });
            });

            window.addEventListener('resize', function () {
                document.querySelectorAll('.reg-title-input').forEach(grow);
            });

            // Phones: keep the field being typed in above the on-screen
            // keyboard. The keyboard only shrinks the visual viewport, so the
            // page gets bottom room equal to the keyboard's height (otherwise
            // a field near the end of the form has nowhere to scroll to) and
            // the focused field is brought back above it.
            var vv = window.visualViewport;
            var shell = document.querySelector('.reg-shell');

            function keyboardHeight() {
                return vv ? Math.max(0, window.innerHeight - vv.height - vv.offsetTop) : 0;
            }

            function keepInView(el) {
                if (! vv || ! el) return;
                var rect = el.getBoundingClientRect();
                var visibleBottom = vv.offsetTop + vv.height - 16;
                var visibleTop = vv.offsetTop + 16;
                if (rect.bottom > visibleBottom) {
                    window.scrollBy(0, rect.bottom - visibleBottom);
                } else if (rect.top < visibleTop) {
                    window.scrollBy(0, rect.top - visibleTop);
                }
            }

            function onViewportChange() {
                if (! shell) return;
                var kb = keyboardHeight();
                shell.style.paddingBottom = kb > 120 ? kb + 'px' : '';
                var active = document.activeElement;
                if (active && shell.contains(active) && active.matches('input, textarea, select')) {
                    keepInView(active);
                }
            }

            if (vv) {
                vv.addEventListener('resize', onViewportChange);
            }

            document.addEventListener('focusin', function (e) {
                if (! shell || ! shell.contains(e.target) || ! e.target.matches('input, textarea')) return;
                // Wait for the keyboard to finish opening before measuring.
                setTimeout(onViewportChange, 300);
            });
        })();
    </script>
@endpush
