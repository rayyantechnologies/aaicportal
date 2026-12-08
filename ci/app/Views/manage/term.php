<div class="page-body">
    <div class="container-fluid py-3">
        <?= view('manage/_alerts') ?>

        <div class="row g-3 mb-3">
            <div class="col-lg-4">
                <div class="card h-100 b-l-primary">
                    <div class="card-header"><h5 class="mb-0">Current Academic Period</h5></div>
                    <div class="card-body text-center">
                        <div class="display-6 fw-bold"><?= esc($sessionLabel) ?></div>
                        <div class="h4 text-muted mb-3">Term <?= esc($term) ?></div>
                        <p class="mb-1">Next term session: <b><?= esc($nextLabel) ?></b></p>
                        <p class="text-muted small">Session rollover (and class promotion) happens automatically after term 3.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">One-click actions</h5></div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <h6>Refresh current broadsheet</h6>
                                    <p class="small text-muted mb-2">Adds every newly onboarded student to <?= esc($summary['sessionterm']) ?> and repairs duplicate rows. Scores are never touched.</p>
                                    <form action="<?= base_url('term/sync') ?>" method="post">
                                        <button class="btn btn-success">Sync new students</button>
                                    </form>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <h6>Advance to next term</h6>
                                    <p class="small text-muted mb-2">Increments the term. At the end of term 3 it rolls the session, promotes students and creates the new broadsheet automatically.</p>
                                    <form action="<?= base_url('term/advance') ?>" method="post" onsubmit="return confirm('Advance the academic calendar now? A backup snapshot will be saved first.');">
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" name="promote" value="1" id="promoteOnAdvance" checked>
                                            <label class="form-check-label" for="promoteOnAdvance">Promote classes at session end</label>
                                        </div>
                                        <button class="btn btn-primary">Advance term</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Broadsheet coverage — <?= esc($summary['sessionterm']) ?></h5></div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th>Class</th>
                                        <th>Students</th>
                                        <th>On sheet</th>
                                        <th>Missing</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($summary['classes'] as $row): ?>
                                    <tr>
                                        <td><b><?= esc($row['class']) ?></b></td>
                                        <td><?= (int) $row['students'] ?></td>
                                        <td><?= (int) $row['sheet'] ?></td>
                                        <td><?= (int) $row['missing'] ?></td>
                                        <td>
                                            <?php if ($row['missing'] > 0): ?>
                                                <span class="badge bg-warning text-dark">Needs sync</span>
                                            <?php elseif ($row['extra'] > 0): ?>
                                                <span class="badge bg-info text-dark">Has leavers/extra rows</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Complete</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mb-0"><?= (int) $summary['sheet_total'] ?> row(s) currently exist for this session/term.</p>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Promotion Path</h5></div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <?php foreach ($preview as $from => $to): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><?= esc($from) ?></span>
                                    <span class="text-muted">→</span>
                                    <b><?= esc($to) ?></b>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <form action="<?= base_url('term/promote') ?>" method="post" class="mt-3" onsubmit="return confirm('Promote every student now? This does not advance the term and cannot be undone automatically.');">
                            <button class="btn btn-outline-danger btn-sm">Promote students now</button>
                        </form>
                        <p class="small text-muted mt-2 mb-0">Use this only if the term was already advanced without promotion.</p>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Session / Term History</h5></div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Session Term</th><th>Rows</th><th>Classes</th></tr></thead>
                                <tbody>
                                <?php foreach ($recent as $row): ?>
                                    <tr>
                                        <td><b><?= esc($row['sessionterm']) ?></b></td>
                                        <td><?= (int) $row['total'] ?></td>
                                        <td><?= (int) $row['classes'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
