<div class="page-body">
    <div class="container-fluid py-3">
        <?= view('manage/_alerts') ?>

        <div class="row g-3 mb-3">
            <div class="col-lg-7">
                <div class="card h-100 b-l-primary">
                    <div class="card-header">
                        <h5 class="mb-1">School Setup</h5>
                        <span>Classes, subjects and the academic calendar in one place.</span>
                    </div>
                    <div class="card-body">
                        <div class="row text-center g-3">
                            <div class="col-4">
                                <div class="border rounded p-3">
                                    <small class="text-muted d-block">Session</small>
                                    <b><?= esc($sessionLabel) ?></b>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="border rounded p-3">
                                    <small class="text-muted d-block">Term</small>
                                    <b><?= esc($term) ?></b>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="border rounded p-3">
                                    <small class="text-muted d-block">Classes</small>
                                    <b><?= count($classes) ?></b>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3 d-flex gap-2 flex-wrap">
                            <a href="<?= base_url('term') ?>" class="btn btn-primary">Academic Calendar</a>
                            <a href="<?= base_url('import') ?>" class="btn btn-secondary">AI Import</a>
                            <a href="<?= base_url('export') ?>" class="btn btn-outline-secondary">Export Data</a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="mb-0">Broadsheet Schema</h5>
                    </div>
                    <div class="card-body">
                        <?php if (! $health['missing']): ?>
                            <p class="text-success mb-2"><b>Healthy.</b> Every active subject has score columns.</p>
                        <?php else: ?>
                            <p class="text-danger mb-2"><b>Missing columns:</b> <?= esc(implode(', ', array_map('strtoupper', $health['missing']))) ?></p>
                        <?php endif; ?>
                        <form action="<?= base_url('school/repair') ?>" method="post" onsubmit="return confirm('Add any missing score columns and rebuild the broadsheet schema?');">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="rebuild_totals" value="1" id="rebuildTotals">
                                <label class="form-check-label" for="rebuildTotals">
                                    Rebuild aggregate totals so every subject counts (this changes the percentage denominator)
                                </label>
                            </div>
                            <button class="btn btn-outline-primary btn-sm">Repair broadsheet schema</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Classes & Promotion Order</h5>
                    </div>
                    <div class="card-body">
                        <p class="text-muted">The order below is also the promotion path. The final class becomes <b>Leaver</b> at the end of the session.</p>
                        <form action="<?= base_url('school/class') ?>" method="post">
                            <input type="hidden" name="action" value="reorder">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>Order</th>
                                            <th>Class</th>
                                            <th>Level</th>
                                            <th>Students</th>
                                            <th>Report Count</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($classes as $row): ?>
                                        <tr>
                                            <td style="width:90px">
                                                <input type="number" class="form-control form-control-sm" name="order[<?= esc($row['name']) ?>]" value="<?= (int) $row['position'] ?>">
                                            </td>
                                            <td><b><?= esc($row['name']) ?></b></td>
                                            <td><span class="badge bg-<?= $row['tier'] === 'senior' ? 'primary' : 'secondary' ?>"><?= esc(ucfirst($row['tier'])) ?></span></td>
                                            <td><?= (int) $row['count'] ?></td>
                                            <td><?= esc($row['nic']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <button class="btn btn-primary btn-sm">Save order</button>
                        </form>

                        <hr>

                        <form action="<?= base_url('school/class') ?>" method="post" class="row g-2 align-items-end">
                            <input type="hidden" name="action" value="add">
                            <div class="col-md-4">
                                <label class="form-label">New class</label>
                                <input type="text" name="name" class="form-control" placeholder="e.g. SS3" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Level</label>
                                <select name="tier" class="form-select">
                                    <option value="junior">Junior</option>
                                    <option value="senior">Senior</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Position</label>
                                <input type="number" name="position" class="form-control" placeholder="End">
                            </div>
                            <div class="col-md-2">
                                <button class="btn btn-success w-100">Add class</button>
                            </div>
                        </form>

                        <hr>

                        <form action="<?= base_url('school/class') ?>" method="post" class="row g-2 align-items-end">
                            <input type="hidden" name="action" value="tiers">
                            <?php foreach ($classes as $row): ?>
                                <div class="col-md-3">
                                    <label class="form-label"><?= esc($row['name']) ?></label>
                                    <select name="tier[<?= esc($row['name']) ?>]" class="form-select form-select-sm">
                                        <option value="junior" <?= $row['tier'] === 'junior' ? 'selected' : '' ?>>Junior</option>
                                        <option value="senior" <?= $row['tier'] === 'senior' ? 'selected' : '' ?>>Senior</option>
                                    </select>
                                </div>
                            <?php endforeach; ?>
                            <div class="col-12">
                                <button class="btn btn-outline-primary btn-sm">Save levels</button>
                            </div>
                        </form>

                        <hr>

                        <form action="<?= base_url('school/class') ?>" method="post" onsubmit="return confirm('Remove this class? Only empty classes can be removed.');">
                            <input type="hidden" name="action" value="delete">
                            <div class="input-group input-group-sm">
                                <select name="name" class="form-select" required>
                                    <option value="">Remove an empty class…</option>
                                    <?php foreach ($classes as $row): ?>
                                        <?php if ((int) $row['count'] === 0): ?>
                                            <option value="<?= esc($row['name']) ?>"><?= esc($row['name']) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-outline-danger">Remove</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Active Subjects</h5>
                    </div>
                    <div class="card-body">
                        <form action="<?= base_url('school/subjects') ?>" method="post">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>Active</th>
                                            <th>Code</th>
                                            <th>Subject</th>
                                            <th>Order</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($subjects as $index => $code): ?>
                                        <tr>
                                            <td><input class="form-check-input" type="checkbox" name="subjects[]" value="<?= esc($code) ?>" checked></td>
                                            <td><b><?= esc(strtoupper($code)) ?></b></td>
                                            <td><?= esc($catalog[$code] ?? strtoupper($code)) ?></td>
                                            <td style="width:80px">
                                                <input type="number" class="form-control form-control-sm" name="positions[<?= esc($code) ?>]" value="<?= (int) $index ?>">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <button class="btn btn-primary btn-sm">Save subjects</button>
                        </form>

                        <hr>

                        <form action="<?= base_url('school/subject') ?>" method="post" class="row g-2">
                            <div class="col-12"><b>Activate an existing subject</b></div>
                            <div class="col-12">
                                <select name="code" id="inactiveSubject" class="form-select form-select-sm" required>
                                    <option value="">Select a subject…</option>
                                    <?php foreach ($inactive as $code => $name): ?>
                                        <option value="<?= esc($code) ?>" data-name="<?= esc($name) ?>"><?= esc(strtoupper($code) . ' — ' . $name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <input type="hidden" name="name" id="inactiveSubjectName">
                            <div class="col-12">
                                <button class="btn btn-outline-primary btn-sm">Activate (and add score columns)</button>
                            </div>
                        </form>

                        <hr>

                        <form action="<?= base_url('school/subject') ?>" method="post" class="row g-2">
                            <div class="col-12"><b>Create a new subject</b></div>
                            <div class="col-4">
                                <input type="text" name="code" class="form-control form-control-sm" placeholder="Code e.g. ag" maxlength="10" required>
                            </div>
                            <div class="col-8">
                                <input type="text" name="name" class="form-control form-control-sm" placeholder="Full subject name" required>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-outline-success btn-sm">Create subject</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var select = document.getElementById('inactiveSubject');
        var field = document.getElementById('inactiveSubjectName');
        if (!select || !field) return;
        select.addEventListener('change', function () {
            var option = select.options[select.selectedIndex];
            field.value = option ? (option.getAttribute('data-name') || '') : '';
        });
    })();
</script>
