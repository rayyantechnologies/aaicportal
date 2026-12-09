<?php
$subjectCode = $subject['code'];
$subjectName = $subject['name'];
$parts = ['cat' => ['label' => 'CAT', 'max' => 30], 'project' => ['label' => 'Project', 'max' => 10], 'exam' => ['label' => 'Exam', 'max' => 60]];

$grade = static function ($score) {
    if ($score >= 90) return ['A+', 'bg-success'];
    if ($score >= 70) return ['A', 'bg-primary'];
    if ($score >= 45) return ['B', 'bg-info text-dark'];
    if ($score >= 35) return ['C', 'bg-warning text-dark'];
    return ['D', 'bg-danger'];
};

$config = [
    'saveUrl'  => base_url('scores/save'),
    'batchUrl' => base_url('scores/batch'),
    'addUrl'   => base_url('scores/student'),
    'subject'  => $subjectCode,
    'max'      => ['cat' => 30, 'project' => 10, 'exam' => 60],
];
?>

<style>
    .scoresheet-app .score-table th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; white-space: nowrap; }
    .scoresheet-app .score-input { min-width: 76px; text-align: center; font-variant-numeric: tabular-nums; }
    .scoresheet-app .score-input:focus { border-color: #0d6efd; box-shadow: 0 0 0 .18rem rgba(13,110,253,.16); }
    .scoresheet-app .score-input.is-saving { border-color: #0dcaf0; background: #eefcff; }
    .scoresheet-app .score-input.is-saved { border-color: #198754; background: #f1fbf6; }
    .scoresheet-app .score-input.is-error { border-color: #dc3545; background: #fff5f5; }
    .scoresheet-app .row-status { width: 34px; text-align: center; }
    .scoresheet-app .status-icon { display: inline-block; width: 18px; font-weight: 700; }
    .scoresheet-app .status-icon.saving { color: #0dcaf0; }
    .scoresheet-app .status-icon.saved { color: #198754; }
    .scoresheet-app .status-icon.error { color: #dc3545; }
    .scoresheet-app .row-total { white-space: nowrap; }
    .scoresheet-app .grade-badge { font-size: .7rem; margin-left: .35rem; }
    .scoresheet-app .score-name { min-width: 180px; }
    .scoresheet-app .sync-note { font-size: .78rem; }
    .scoresheet-app .tab-count { font-size: .7rem; }
</style>

<div class="page-body scoresheet-app" data-subject="<?= esc($subjectCode) ?>">
    <div class="container-fluid py-3">

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small mb-1">
                        <li class="breadcrumb-item"><a href="<?= base_url('broadsheet') ?>">Score sheets</a></li>
                        <li class="breadcrumb-item active"><?= esc(strtoupper($subjectCode)) ?></li>
                    </ol>
                </nav>
                <h4 class="mb-1">Live Score Sheet — <?= esc($subjectName) ?></h4>
                <p class="text-muted small mb-0">
                    <?= esc($session) ?> · Term <?= esc($term) ?> · <code><?= esc($sessionterm) ?></code>
                    <span class="mx-2">|</span> CAT <?= implode('/', array_column($parts, 'max')) ?> scale
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= base_url('broadsheet') ?>" class="btn btn-outline-secondary btn-sm">Change subject</a>
                <button type="button" class="btn btn-outline-primary btn-sm" id="addStudentBtn" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                    + Add student
                </button>
                <form action="<?= base_url('term/sync') ?>" method="post" id="syncForm">
                    <button type="submit" class="btn btn-success btn-sm">Sync new students</button>
                </form>
                <button type="button" class="btn btn-primary btn-sm" id="saveAllBtn" disabled>All changes saved</button>
            </div>
        </div>

        <div id="scoreAlert" aria-live="polite"></div>

        <div class="card">
            <div class="card-body py-2">
                <div class="row g-2 align-items-center mb-2">
                    <div class="col-md-5">
                        <input type="search" class="form-control form-control-sm" id="scoreSearch" placeholder="Filter by name or admission number…">
                    </div>
                    <div class="col-md-7">
                        <div class="small text-muted d-flex flex-wrap gap-3">
                            <span><b>Click</b> a score to type</span>
                            <span><b>Enter</b> saves and moves on</span>
                            <span><b>Esc</b> reverts</span>
                            <span><b>Paste</b> a block from Excel</span>
                        </div>
                    </div>
                </div>

                <?php if (! $classes): ?>
                    <div class="alert alert-warning mb-0">No classes are configured. Open <a href="<?= base_url('school') ?>">School Setup</a> first.</div>
                <?php else: ?>
                    <ul class="nav nav-pills nav-fill mb-3" role="tablist">
                        <?php foreach ($classes as $index => $cls): ?>
                            <?php $slug = preg_replace('/[^A-Za-z0-9_-]/', '_', $cls); ?>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link <?= $index === 0 ? 'active' : '' ?>" id="tab-<?= $slug ?>" data-bs-toggle="pill" data-bs-target="#pane-<?= $slug ?>" type="button" role="tab">
                                    <?= esc($cls) ?>
                                    <span class="badge bg-light text-dark tab-count" data-count-class="<?= esc($cls) ?>"><?= count($list[$cls] ?? []) ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="tab-content">
                        <?php foreach ($classes as $index => $cls): ?>
                            <?php $slug = preg_replace('/[^A-Za-z0-9_-]/', '_', $cls); ?>
                            <div class="tab-pane fade <?= $index === 0 ? 'show active' : '' ?>" id="pane-<?= $slug ?>" role="tabpanel">
                                <?php if (! ($list[$cls] ?? [])): ?>
                                    <div class="alert alert-info small">
                                        No students in <?= esc($cls) ?> for this term. Add one above or sync the broadsheet.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive" style="max-height: 68vh;">
                                        <table class="table table-sm table-striped align-middle score-table" data-class="<?= esc($cls) ?>">
                                            <thead>
                                                <tr>
                                                    <th>ADM</th>
                                                    <th>Student</th>
                                                    <th>CAT <small class="text-muted">/30</small></th>
                                                    <th>Project <small class="text-muted">/10</small></th>
                                                    <th>Exam <small class="text-muted">/60</small></th>
                                                    <th>Total</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($list[$cls] as $row): ?>
                                                    <?php
                                                    $rowId = (int) $row['id'];
                                                    $total = (int) ($row[$subjectCode . '_cat'] ?? 0)
                                                        + (int) ($row[$subjectCode . '_project'] ?? 0)
                                                        + (int) ($row[$subjectCode . '_exam'] ?? 0);
                                                    [$gradeLabel, $gradeClass] = $grade($total);
                                                    ?>
                                                    <tr data-id="<?= $rowId ?>" data-adm="<?= esc($row['students_id']) ?>" data-name="<?= esc(strtolower(trim((string) $row['name']))) ?>">
                                                        <td class="small text-muted"><?= esc($row['students_id']) ?></td>
                                                        <td class="score-name"><?= esc($row['name']) ?></td>
                                                        <?php foreach ($parts as $part => $meta): ?>
                                                            <?php
                                                            $field = $subjectCode . '_' . $part;
                                                            $value = (int) ($row[$field] ?? 0);
                                                            ?>
                                                            <td>
                                                                <input type="number" inputmode="numeric" min="0" max="<?= $meta['max'] ?>" step="1"
                                                                    class="form-control form-control-sm score-input"
                                                                    value="<?= $value ?>"
                                                                    data-id="<?= $rowId ?>"
                                                                    data-field="<?= esc($field) ?>"
                                                                    data-original="<?= $value ?>"
                                                                    data-max="<?= $meta['max'] ?>"
                                                                    aria-label="<?= esc($row['name'] . ' ' . $meta['label'] . ' score') ?>">
                                                            </td>
                                                        <?php endforeach; ?>
                                                        <td class="row-total">
                                                            <strong><?= $total ?></strong>
                                                            <span class="grade-badge badge <?= $gradeClass ?>"><?= $gradeLabel ?></span>
                                                        </td>
                                                        <td class="row-status"><span class="status-icon"></span></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Quick-add student modal -->
<div class="modal fade" id="addStudentModal" tabindex="-1" aria-labelledby="addStudentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="addStudentForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="addStudentModalLabel">Add student to this sheet</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small">Admission number</label>
                            <input type="text" name="adm" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Class</label>
                            <input type="text" name="class" class="form-control form-control-sm" list="scoreClassOptions" value="<?= esc($classes[0] ?? '') ?>">
                            <datalist id="scoreClassOptions">
                                <?php foreach ($classes as $cls): ?>
                                    <option value="<?= esc($cls) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">First name</label>
                            <input type="text" name="fname" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Surname</label>
                            <input type="text" name="lname" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Guardian phone</label>
                            <input type="text" name="phone" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Date of birth</label>
                            <input type="date" name="dob" class="form-control form-control-sm">
                        </div>
                    </div>
                    <p class="small text-muted mt-3 mb-0">The student is created and added to <code><?= esc($sessionterm) ?></code> immediately.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="addStudentSubmit">Add student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
window.SCORE_CONFIG = <?= json_encode($config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>

<script>
(function () {
    'use strict';

    const app = document.querySelector('.scoresheet-app');
    if (!app || !window.SCORE_CONFIG) return;

    const cfg = window.SCORE_CONFIG;
    const dirty = new Map();
    const alertBox = document.getElementById('scoreAlert');
    const saveAllBtn = document.getElementById('saveAllBtn');
    const searchBox = document.getElementById('scoreSearch');
    const fields = ['cat', 'project', 'exam'];

    const inputMap = new Map();
    app.querySelectorAll('.score-input').forEach(function (input) {
        inputMap.set(input.dataset.id + ':' + input.dataset.field, input);
    });

    function scoreKey(input) {
        return input.dataset.id + ':' + input.dataset.field;
    }

    function gradeFor(total) {
        if (total >= 90) return { label: 'A+', cls: 'bg-success' };
        if (total >= 70) return { label: 'A', cls: 'bg-primary' };
        if (total >= 45) return { label: 'B', cls: 'bg-info text-dark' };
        if (total >= 35) return { label: 'C', cls: 'bg-warning text-dark' };
        return { label: 'D', cls: 'bg-danger' };
    }

    function showAlert(type, message) {
        if (!alertBox || !message) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'alert alert-' + (type || 'info') + ' py-2 px-3 mb-3';
        wrapper.textContent = message;
        alertBox.innerHTML = '';
        alertBox.appendChild(wrapper);
        window.setTimeout(function () { wrapper.remove(); }, 5000);
    }

    function clampInput(input) {
        const max = Number(input.dataset.max || 100);
        let value = parseInt(input.value, 10);
        if (!Number.isFinite(value)) value = 0;
        const clamped = Math.min(max, Math.max(0, value));
        if (String(clamped) !== input.value) input.value = String(clamped);
        return clamped;
    }

    function setStatus(input, type, message) {
        const icon = input.closest('td').querySelector('.status-icon');
        input.classList.remove('is-saving', 'is-saved', 'is-error');
        if (icon) {
            icon.className = 'status-icon' + (type ? ' ' + type : '');
            icon.textContent = type === 'saving' ? '…' : type === 'saved' ? '✓' : type === 'error' ? '!' : '';
            icon.title = message || '';
        }
        if (type) input.classList.add('is-' + type);
    }

    function updateSaveButton() {
        if (!saveAllBtn) return;
        const count = dirty.size;
        saveAllBtn.disabled = count === 0;
        saveAllBtn.textContent = count ? 'Save changes (' + count + ')' : 'All changes saved';
    }

    function markDirty(input) {
        const key = scoreKey(input);
        const entry = dirty.get(key) || { input: input, timer: null, busy: false };
        entry.value = clampInput(input);
        dirty.set(key, entry);
        setStatus(input, '');
        updateSaveButton();
    }

    function clearDirty(input) {
        const entry = dirty.get(scoreKey(input));
        if (entry && entry.timer) window.clearTimeout(entry.timer);
        dirty.delete(scoreKey(input));
        updateSaveButton();
    }

    function applyResult(input, result) {
        if (!result || result.success !== true) return;
        const value = String(result.value);
        input.value = value;
        input.dataset.original = value;

        const row = input.closest('tr');
        const totalCell = row && row.querySelector('.row-total');
        if (totalCell && result.totals) {
            const strong = totalCell.querySelector('strong');
            if (strong) strong.textContent = String(result.totals.total);
            const badge = totalCell.querySelector('.grade-badge');
            const g = gradeFor(Number(result.totals.total));
            if (badge) {
                badge.textContent = g.label;
                badge.className = 'grade-badge badge ' + g.cls;
            }
        }
    }

    function queueSave(input) {
        const key = scoreKey(input);
        const entry = dirty.get(key);
        if (!entry) return;
        if (entry.timer) window.clearTimeout(entry.timer);
        entry.timer = window.setTimeout(function () { saveSingle(input); }, 500);
    }

    async function saveSingle(input) {
        const key = scoreKey(input);
        const entry = dirty.get(key);
        if (!entry || entry.busy) return;

        entry.busy = true;
        const value = clampInput(input);
        setStatus(input, 'saving', 'Saving');

        try {
            const body = new URLSearchParams();
            body.set('id', input.dataset.id);
            body.set('field', input.dataset.field);
            body.set('value', String(value));

            const response = await fetch(cfg.saveUrl, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const json = await response.json().catch(function () {
                return { success: false, message: 'The server returned an unexpected response.' };
            });

            if (!response.ok || !json.success) throw new Error(json.message || 'Could not save the score.');

            applyResult(input, json);
            setStatus(input, 'saved', 'Saved');
            clearDirty(input);
            window.setTimeout(function () { setStatus(input, '', ''); }, 1500);
            if (json.clamped) showAlert('warning', json.message);
        } catch (error) {
            setStatus(input, 'error', error.message);
            showAlert('danger', error.message);
        } finally {
            entry.busy = false;
        }
    }

    async function saveAll() {
        const entries = Array.from(dirty.values()).filter(function (entry) { return !entry.busy; });
        if (!entries.length) return;

        const scores = entries.map(function (entry) {
            return {
                id: entry.input.dataset.id,
                field: entry.input.dataset.field,
                value: clampInput(entry.input)
            };
        });

        saveAllBtn.disabled = true;
        saveAllBtn.textContent = 'Saving…';

        try {
            const response = await fetch(cfg.batchUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ scores: scores })
            });
            const json = await response.json().catch(function () {
                return { success: false, message: 'The server returned an unexpected response.' };
            });

            (json.results || []).forEach(function (result) {
                const input = inputMap.get(String(result.id) + ':' + String(result.field));
                if (!input) return;
                if (result.success) {
                    applyResult(input, result);
                    setStatus(input, 'saved', 'Saved');
                    clearDirty(input);
                } else {
                    setStatus(input, 'error', result.message || 'Could not save');
                }
            });

            showAlert(json.success ? 'success' : 'warning', json.message || 'Scores processed.');
        } catch (error) {
            showAlert('danger', 'Save failed: ' + error.message);
        } finally {
            updateSaveButton();
        }
    }

    app.addEventListener('input', function (event) {
        const input = event.target.closest('.score-input');
        if (!input) return;
        markDirty(input);
        queueSave(input);
    });

    app.addEventListener('change', function (event) {
        const input = event.target.closest('.score-input');
        if (!input) return;
        markDirty(input);
        const entry = dirty.get(scoreKey(input));
        if (entry && entry.timer) window.clearTimeout(entry.timer);
        saveSingle(input);
    });

    app.addEventListener('keydown', function (event) {
        const input = event.target.closest('.score-input');
        if (!input) return;

        if (event.key === 'Enter') {
            event.preventDefault();
            markDirty(input);
            saveSingle(input);
            const inputs = Array.from(input.closest('table').querySelectorAll('.score-input'));
            const index = inputs.indexOf(input);
            const nextIndex = event.shiftKey ? index - 1 : index + 1;
            if (inputs[nextIndex]) inputs[nextIndex].focus();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            input.value = input.dataset.original || '0';
            const entry = dirty.get(scoreKey(input));
            if (entry && entry.timer) window.clearTimeout(entry.timer);
            clearDirty(input);
            setStatus(input, '', '');
        }
    });

    // Excel-style block paste into consecutive students/score columns.
    app.addEventListener('paste', function (event) {
        const input = event.target.closest('.score-input');
        if (!input) return;
        const text = (event.clipboardData || window.clipboardData).getData('text');
        if (!text || !/[\t\n\r]/.test(text)) return;

        event.preventDefault();

        const table = input.closest('table');
        const rows = Array.from(table.querySelectorAll('tbody tr')).filter(function (row) { return !row.hidden; });
        const startRow = rows.indexOf(input.closest('tr'));
        const part = input.dataset.field.split('_').pop();
        const startCol = fields.indexOf(part);
        const lines = text.replace(/\r/g, '').split('\n').filter(function (line) { return line.trim() !== ''; });
        let count = 0;

        lines.forEach(function (line, rowOffset) {
            const cells = line.split('\t');
            const targetRow = rows[startRow + rowOffset];
            if (!targetRow) return;

            cells.forEach(function (cell, colOffset) {
                const targetPart = fields[startCol + colOffset];
                if (!targetPart) return;
                const target = targetRow.querySelector('input[data-field="' + cfg.subject + '_' + targetPart + '"]');
                if (!target) return;

                const max = Number(target.dataset.max || 100);
                let value = parseInt(cell, 10);
                if (!Number.isFinite(value)) value = 0;
                target.value = String(Math.min(max, Math.max(0, value)));
                markDirty(target);
                count++;
            });
        });

        showAlert('info', count ? count + ' score(s) pasted. Review them, then click Save changes.' : 'Nothing was pasted.');
    });

    if (searchBox) {
        searchBox.addEventListener('input', function () {
            const term = searchBox.value.trim().toLowerCase();
            app.querySelectorAll('.score-table tbody tr').forEach(function (row) {
                row.hidden = term !== '' && (row.dataset.name || '').indexOf(term) === -1 && (row.dataset.adm || '').indexOf(term) === -1;
            });
        });
    }

    if (saveAllBtn) saveAllBtn.addEventListener('click', saveAll);

    const syncForm = document.getElementById('syncForm');
    if (syncForm) {
        syncForm.addEventListener('submit', function (event) {
            if (dirty.size && !window.confirm('You have unsaved scores. Syncing will reload the page and discard them. Continue?')) {
                event.preventDefault();
            }
        });
    }

    window.addEventListener('beforeunload', function (event) {
        if (!dirty.size) return;
        event.preventDefault();
        event.returnValue = '';
    });

    // Quick add student.
    const addStudentBtn = document.getElementById('addStudentBtn');
    const addForm = document.getElementById('addStudentForm');
    const addSubmit = document.getElementById('addStudentSubmit');

    if (addForm) {
        addForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            const data = new FormData(addForm);
            addSubmit.disabled = true;
            addSubmit.textContent = 'Adding…';

            try {
                const response = await fetch(cfg.addUrl, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const json = await response.json().catch(function () {
                    return { success: false, message: 'The server returned an unexpected response.' };
                });

                if (!response.ok || !json.success) throw new Error(json.message || 'Could not add the student.');

                if (json.row) {
                    const table = app.querySelector('.score-table[data-class="' + json.row.class + '"]');
                    if (table) {
                        const tbody = table.querySelector('tbody');
                        let empty = tbody.querySelector('.alert');
                        if (empty) empty.remove();

                        const tr = document.createElement('tr');
                        tr.dataset.id = String(json.row.id);
                        tr.dataset.adm = String(json.row.adm);
                        tr.dataset.name = String(json.row.name).toLowerCase();

                        const admCell = document.createElement('td');
                        admCell.className = 'small text-muted';
                        admCell.textContent = String(json.row.adm);
                        tr.appendChild(admCell);

                        const nameCell = document.createElement('td');
                        nameCell.className = 'score-name';
                        nameCell.textContent = json.row.name;
                        tr.appendChild(nameCell);

                        fields.forEach(function (part) {
                            const max = cfg.max[part];
                            const td = document.createElement('td');
                            const input = document.createElement('input');
                            input.type = 'number';
                            input.inputMode = 'numeric';
                            input.min = '0';
                            input.max = String(max);
                            input.step = '1';
                            input.className = 'form-control form-control-sm score-input';
                            input.value = '0';
                            input.dataset.id = String(json.row.id);
                            input.dataset.field = cfg.subject + '_' + part;
                            input.dataset.original = '0';
                            input.dataset.max = String(max);
                            input.setAttribute('aria-label', json.row.name + ' ' + part + ' score');
                            td.appendChild(input);
                            tr.appendChild(td);
                            inputMap.set(input.dataset.id + ':' + input.dataset.field, input);
                        });

                        const totalCell = document.createElement('td');
                        totalCell.className = 'row-total';
                        totalCell.innerHTML = '<strong>0</strong><span class="grade-badge badge bg-danger">D</span>';
                        tr.appendChild(totalCell);

                        const statusCell = document.createElement('td');
                        statusCell.className = 'row-status';
                        statusCell.innerHTML = '<span class="status-icon"></span>';
                        tr.appendChild(statusCell);

                        tbody.appendChild(tr);
                        const badge = app.querySelector('[data-count-class="' + json.row.class + '"]');
                        if (badge) badge.textContent = String(tbody.querySelectorAll('tr').length);
                    }
                }

                showAlert('success', json.message);
                addForm.reset();
                const modal = window.bootstrap && window.bootstrap.Modal.getInstance(document.getElementById('addStudentModal'));
                if (modal) modal.hide();
            } catch (error) {
                showAlert('danger', error.message);
            } finally {
                addSubmit.disabled = false;
                addSubmit.textContent = 'Add student';
            }
        });
    }
})();
</script>
