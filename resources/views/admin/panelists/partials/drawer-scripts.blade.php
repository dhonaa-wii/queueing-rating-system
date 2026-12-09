@push('scripts')
    <script>
        (function () {
            var table = document.getElementById('panelist-table');
            var panelistIds = table ? JSON.parse(table.dataset.panelistIds || '[]') : [];
            var overlay = document.querySelector('[data-panelist-drawer]');
            if (!overlay) {
                return;
            }

            var loadingEl = overlay.querySelector('[data-drawer-loading]');
            var contentEl = overlay.querySelector('[data-drawer-content]');
            var positionEl = overlay.querySelector('[data-drawer-position]');
            var prevBtn = overlay.querySelector('[data-drawer-prev]');
            var nextBtn = overlay.querySelector('[data-drawer-next]');
            var rowsEl = overlay.querySelector('[data-drawer-rows]');
            var emptyEl = overlay.querySelector('[data-drawer-empty]');
            var searchInput = overlay.querySelector('[data-drawer-search]');
            var editBtn = overlay.querySelector('[data-drawer-edit]');
            var resetBtn = overlay.querySelector('[data-drawer-reset-password]');
            var deleteBtn = overlay.querySelector('[data-drawer-delete]');
            var statusBtn = overlay.querySelector('[data-drawer-toggle-status]');
            var statusForm = overlay.querySelector('[data-drawer-status-form]');

            var currentId = null;
            var currentAccountStatus = null;
            var currentRows = [];
            var adviseeRows = [];
            var activeTab = 'all';

            function escapeHtml(value) {
                var div = document.createElement('div');
                div.textContent = value == null ? '' : String(value);
                return div.innerHTML;
            }

            function panelBadge(panel) {
                var cls = panel.kind === 'backup' ? 'badge-brand-tint' : 'badge-muted-tint';
                var label = panel.kind === 'backup' ? 'Alternate Panel: ' + panel.name : panel.name;
                return '<span class="badge ' + cls + ' mb-1 d-inline-block me-1">' + escapeHtml(label) + '</span>';
            }

            function renderRows() {
                var needle = (searchInput.value || '').toLowerCase().trim();

                var showingAdvisees = activeTab === 'advisees';
                overlay.querySelector('[data-assignment-head]').classList.toggle('d-none', showingAdvisees);
                overlay.querySelector('[data-advisee-head]').classList.toggle('d-none', !showingAdvisees);
                searchInput.placeholder = showingAdvisees ? 'Search advisees' : 'Search assigned groups';

                var filtered = (showingAdvisees ? adviseeRows : currentRows).filter(function (row) {
                    if (!showingAdvisees && activeTab !== 'all' && row.status !== activeTab) {
                        return false;
                    }
                    if (!needle) {
                        return true;
                    }
                    var fields = showingAdvisees
                        ? [row.groupReference, row.title, row.category, row.leader, row.room, row.track, row.year]
                        : [row.groupReference, row.titleOrLeader, row.category];
                    return fields.join(' ').toLowerCase().indexOf(needle) !== -1;
                });

                if (filtered.length === 0) {
                    rowsEl.innerHTML = '';
                    emptyEl.textContent = needle ? 'No groups match your search.' : (showingAdvisees ? 'No advisees.' : 'No assigned groups.');
                    emptyEl.classList.remove('d-none');
                    return;
                }

                emptyEl.classList.add('d-none');
                rowsEl.innerHTML = filtered.map(function (row) {
                    if (showingAdvisees) {
                        return '<tr><td>' + escapeHtml(row.title || '—') + '<div class="text-brand-muted">' + escapeHtml(row.leader) + '</div></td>'
                            + '<td>' + escapeHtml(row.category) + '</td>'
                            + '<td>' + escapeHtml(row.track || '—') + '</td>'
                            + '<td>' + escapeHtml(row.year || '—') + '</td></tr>';
                    }
                    var timeCell = row.status === 'deferred'
                        ? '<span class="badge badge-danger-tint">Deferred</span>'
                        : escapeHtml(row.dateTimeDisplay);
                    var panels = row.otherPanels.length
                        ? row.otherPanels.map(panelBadge).join('')
                        : '<span class="text-brand-muted">None</span>';

                    return '<tr>'
                        + '<td>' + timeCell + '</td>'
                        + '<td>' + escapeHtml(row.titleOrLeader) + '</td>'
                        + '<td>' + panels + '</td>'
                        + '<td>' + escapeHtml(row.category) + '</td>'
                        + '</tr>';
                }).join('');
            }

            function renderPayload(data) {
                overlay.querySelector('[data-drawer-name]').textContent = data.fullName;
                overlay.querySelector('[data-drawer-username]').textContent = data.username;
                overlay.querySelector('[data-drawer-sex]').textContent = data.sex || '—';
                overlay.querySelector('[data-drawer-contact]').textContent = data.contactNumber || '—';
                overlay.querySelector('[data-drawer-department]').textContent = (data.department || '—') + (data.isExternal ? ' (External)' : '');
                overlay.querySelector('[data-drawer-specialization]').textContent = data.specialization || '—';

                var initialsSource = (data.fullName || data.username || '').trim();
                var parts = initialsSource.split(/\s+/);
                var initials = ((parts[0] || '')[0] || '') + ((parts.length > 1 ? parts[parts.length - 1] : '')[0] || '');
                overlay.querySelector('[data-drawer-initials]').textContent = initials.toUpperCase();

                var conflictBadge = overlay.querySelector('[data-drawer-conflict-badge]');
                var conflictAlert = overlay.querySelector('[data-drawer-conflict-alert]');
                if (data.hasConflict) {
                    conflictBadge.classList.remove('d-none');
                    conflictAlert.classList.remove('d-none');
                    conflictAlert.textContent = (data.conflictMessages || []).join(' ');
                } else {
                    conflictBadge.classList.add('d-none');
                    conflictAlert.classList.add('d-none');
                }

                overlay.querySelector('[data-drawer-stat-categories]').textContent = data.summary.assignedCategories;
                overlay.querySelector('[data-drawer-stat-groups]').textContent = data.summary.assignedGroups;
                overlay.querySelector('[data-drawer-stat-upcoming]').textContent = data.summary.upcomingGroups;
                overlay.querySelector('[data-drawer-stat-completed]').textContent = data.summary.completedGroups;

                currentAccountStatus = data.accountStatus;
                statusBtn.textContent = currentAccountStatus === 'INACTIVE' ? 'Activate' : 'Deactivate';

                currentRows = data.assignedGroups || [];
                adviseeRows = data.advisees || [];
                renderRows();
            }

            function updatePositionAndArrows() {
                var index = panelistIds.indexOf(currentId);
                positionEl.textContent = (index + 1) + ' of ' + panelistIds.length;
                prevBtn.disabled = index <= 0;
                nextBtn.disabled = index === -1 || index >= panelistIds.length - 1;
            }

            function openDrawer(id) {
                currentId = id;
                overlay.classList.add('is-open');
                document.body.style.overflow = 'hidden';

                loadingEl.classList.remove('d-none');
                contentEl.classList.add('d-none');
                updatePositionAndArrows();

                fetch('{{ url('admin/panelists') }}/' + id, { headers: { Accept: 'application/json' } })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (currentId !== id) return;
                        renderPayload(data);
                        loadingEl.classList.add('d-none');
                        contentEl.classList.remove('d-none');

                        var url = new URL(window.location.href);
                        url.searchParams.set('panelist', id);
                        window.history.replaceState({}, '', url);
                    });
            }

            function closeDrawer() {
                currentId = null;
                overlay.classList.remove('is-open');
                document.body.style.overflow = '';

                var url = new URL(window.location.href);
                url.searchParams.delete('panelist');
                window.history.replaceState({}, '', url);
            }

            document.querySelectorAll('[data-open-panelist]').forEach(function (row) {
                row.addEventListener('click', function () {
                    openDrawer(parseInt(row.dataset.openPanelist, 10));
                });
            });

            overlay.querySelectorAll('[data-drawer-close]').forEach(function (el) {
                el.addEventListener('click', closeDrawer);
            });

            prevBtn.addEventListener('click', function () {
                var index = panelistIds.indexOf(currentId);
                if (index > 0) {
                    openDrawer(panelistIds[index - 1]);
                }
            });

            nextBtn.addEventListener('click', function () {
                var index = panelistIds.indexOf(currentId);
                if (index !== -1 && index < panelistIds.length - 1) {
                    openDrawer(panelistIds[index + 1]);
                }
            });

            searchInput.addEventListener('input', renderRows);

            overlay.querySelectorAll('[data-drawer-tab]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    overlay.querySelectorAll('[data-drawer-tab]').forEach(function (b) {
                        b.classList.remove('active');
                    });
                    btn.classList.add('active');
                    activeTab = btn.dataset.drawerTab;
                    renderRows();
                });
            });

            editBtn.addEventListener('click', function () {
                var modalEl = document.getElementById('edit-panelist-modal-' + currentId);
                if (modalEl) {
                    new bootstrap.Modal(modalEl).show();
                }
            });

            resetBtn.addEventListener('click', function () {
                var modalEl = document.getElementById('reset-password-panelist-' + currentId);
                if (modalEl) {
                    new bootstrap.Modal(modalEl).show();
                }
            });

            deleteBtn.addEventListener('click', function () {
                var modalEl = document.getElementById('delete-panelist-' + currentId);
                if (modalEl) {
                    new bootstrap.Modal(modalEl).show();
                }
            });

            statusBtn.addEventListener('click', function () {
                if (!currentId) {
                    return;
                }
                var activating = currentAccountStatus === 'INACTIVE';
                if (!activating) {
                    var deactivateModal = document.getElementById('deactivate-panelist-' + currentId);
                    if (deactivateModal) {
                        bootstrap.Modal.getOrCreateInstance(deactivateModal).show();
                    }
                    return;
                }
                statusForm.action = '{{ url('admin/panelists') }}/' + currentId + '/' + (activating ? 'activate' : 'deactivate');
                statusForm.submit();
            });

            var initialId = new URLSearchParams(window.location.search).get('panelist');
            if (initialId && panelistIds.indexOf(parseInt(initialId, 10)) !== -1) {
                openDrawer(parseInt(initialId, 10));
            }
        })();
    </script>
@endpush
