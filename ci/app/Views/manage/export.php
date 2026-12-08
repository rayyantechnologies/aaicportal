<div class="page-body">
    <div class="container-fluid py-3">
        <?= view('manage/_alerts') ?>

        <div class="row g-3 mb-3">
            <div class="col-lg-8">
                <div class="card h-100 b-l-primary">
                    <div class="card-header"><h5 class="mb-0">Data Export</h5></div>
                    <div class="card-body">
                        <p class="mb-2">Download the portal's existing data for backup, analysis or migration.</p>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="badge bg-light text-dark border"><?= (int) $counts['students'] ?> students</span>
                            <span class="badge bg-light text-dark border"><?= (int) $counts['broadsheet'] ?> broadsheet rows</span>
                            <span class="badge bg-light text-dark border"><?= (int) $counts['comments'] ?> termly records</span>
                            <span class="badge bg-light text-dark border"><?= (int) $counts['subjects'] ?> subjects</span>
                        </div>
                        <p class="small text-muted mt-3 mb-0">Current period: <?= esc($sessionLabel) ?> term <?= esc($term) ?> (<?= esc($sessionterm) ?>).</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Emergency backup</h5></div>
                    <div class="card-body">
                        <p class="small text-muted">A full SQL dump can be re-imported into MySQL/MariaDB. JSON is easier for analysis.</p>
                        <div class="d-grid gap-2">
                            <a href="<?= base_url('export/download?type=sql') ?>" class="btn btn-danger">Download SQL backup</a>
                            <a href="<?= base_url('export/download?type=json') ?>" class="btn btn-outline-primary">Download JSON backup</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Students</h5></div>
                    <div class="card-body d-flex flex-column">
                        <p class="small text-muted flex-grow-1">Admission number, name, class, guardian phone and date of birth.</p>
                        <a href="<?= base_url('export/download?type=students') ?>" class="btn btn-primary">Download students CSV</a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Full broadsheet</h5></div>
                    <div class="card-body">
                        <form action="<?= base_url('export/download') ?>" method="get" class="row g-2">
                            <input type="hidden" name="type" value="broadsheet">
                            <div class="col-12">
                                <label class="form-label">Session term</label>
                                <select name="st" class="form-select form-select-sm">
                                    <?php foreach ($recent as $row): ?>
                                        <option value="<?= esc($row['sessionterm']) ?>" <?= $row['sessionterm'] === $sessionterm ? 'selected' : '' ?>><?= esc($row['sessionterm']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Class (optional)</label>
                                <select name="class" class="form-select form-select-sm">
                                    <option value="">All classes</option>
                                    <?php foreach ($classes as $option): ?>
                                        <option value="<?= esc($option) ?>"><?= esc($option) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary w-100">Download broadsheet CSV</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Scores matrix</h5></div>
                    <div class="card-body">
                        <p class="small text-muted">One row per student, one group of columns per subject. Best for Excel analysis.</p>
                        <form action="<?= base_url('export/download') ?>" method="get" class="row g-2">
                            <input type="hidden" name="type" value="scores">
                            <div class="col-12">
                                <label class="form-label">Session term</label>
                                <select name="st" class="form-select form-select-sm">
                                    <?php foreach ($recent as $row): ?>
                                        <option value="<?= esc($row['sessionterm']) ?>" <?= $row['sessionterm'] === $sessionterm ? 'selected' : '' ?>><?= esc($row['sessionterm']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Class (optional)</label>
                                <select name="class" class="form-select form-select-sm">
                                    <option value="">All classes</option>
                                    <?php foreach ($classes as $option): ?>
                                        <option value="<?= esc($option) ?>"><?= esc($option) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary w-100">Download scores CSV</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Termly records & comments</h5></div>
                    <div class="card-body d-flex flex-column">
                        <p class="small text-muted flex-grow-1">Fees, attendance, comments and class history for every term.</p>
                        <a href="<?= base_url('export/download?type=comments') ?>" class="btn btn-outline-primary">Download termly CSV</a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Portal variables</h5></div>
                    <div class="card-body d-flex flex-column">
                        <p class="small text-muted flex-grow-1">Classes, subjects, term, session and all other configuration values.</p>
                        <a href="<?= base_url('export/download?type=variables') ?>" class="btn btn-outline-primary">Download variables CSV</a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Re-import notes</h5></div>
                    <div class="card-body small">
                        <p class="mb-2">Before importing an SQL backup, take a fresh backup and confirm the target database.</p>
                        <p class="mb-0 text-muted">CSV files are UTF-8 with a BOM for Excel. Formula-like text is escaped to prevent CSV injection.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
