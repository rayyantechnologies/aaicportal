<div class="page-body">
    <div class="container-fluid py-3">
        <?= view('manage/_alerts') ?>

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-1">AI Data Import</h5>
                            <span>Paste anything — a WhatsApp list, a scanned/typed register, a CSV export, a score sheet — and let the system structure it.</span>
                        </div>
                        <span class="badge bg-<?= $configured ? 'success' : 'secondary' ?>">
                            <?= $configured ? 'Groq connected' : 'Fallback parser' ?>
                        </span>
                    </div>
                    <div class="card-body">
                        <?php if (! $configured): ?>
                            <div class="alert alert-warning">
                                No Groq key is configured, so the built-in CSV parser will be used. For genuinely messy text, add a key in
                                <a href="<?= base_url('settings') ?>">AI Settings</a>.
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                Using model <b><?= esc($model) ?></b>. Every extraction is shown for review before anything is saved.
                            </div>
                        <?php endif; ?>

                        <form action="<?= base_url('import/analyze') ?>" method="post" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="form-label">What are you importing?</label>
                                <div class="d-flex gap-4">
                                    <label class="form-check">
                                        <input class="form-check-input" type="radio" name="target" value="students" checked>
                                        <span class="form-check-label">Student admissions</span>
                                    </label>
                                    <label class="form-check">
                                        <input class="form-check-input" type="radio" name="target" value="scores">
                                        <span class="form-check-label">Scores for <?= esc($session) ?> term <?= esc($term) ?></span>
                                    </label>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Upload a file (CSV, TSV or TXT — max 3 MB)</label>
                                <input type="file" name="datafile" class="form-control" accept=".csv,.tsv,.txt,text/plain,text/csv">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">…or paste the messy data</label>
                                <textarea name="raw_text" class="form-control" rows="12" placeholder="Example:
ADM 2501 - Muhsin Abdulhakeem - JSS1 - 08030000000
2502 Zainab Ademosu JSS 1
2503 Aliyah Aina (JS1) 0803 000 0000
"></textarea>
                            </div>

                            <div class="d-flex justify-content-between align-items-center">
                                <a href="<?= base_url('settings') ?>" class="btn btn-outline-secondary btn-sm">AI Settings</a>
                                <button class="btn btn-primary">Analyse data</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-header"><h5 class="mb-0">Admissions format</h5></div>
                    <div class="card-body small">
                        <p class="mb-2">Recognised fields: admission number, full name or first/last name, class, guardian phone and date of birth.</p>
                        <p class="mb-0 text-muted">New classes are created automatically when a student references a class that is not in the setup.</p>
                    </div>
                </div>
                <div class="card mb-3">
                    <div class="card-header"><h5 class="mb-0">Score format</h5></div>
                    <div class="card-body small">
                        <p class="mb-2">Provide admission number, subject (code or name), and CAT / project / exam.</p>
                        <p class="mb-0 text-muted">Scores use the portal scale: CAT 30, Project 10, Exam 60. Values outside that range are clamped and reported.</p>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Current subjects</h5></div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach ($subjects as $subject): ?>
                                <span class="badge bg-light text-dark border" title="<?= esc($subject['name']) ?>"><?= esc(strtoupper($subject['code'])) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
