<div class="page-body">
    <div class="container-fluid py-3">
        <?= view('manage/_alerts') ?>

        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1">Import Preview — <?= $target === 'scores' ? 'Scores' : 'Admissions' ?></h5>
                    <span><?= count($rows) ?> row(s) detected. Review, correct anything, untick rows you do not want, then import.</span>
                </div>
                <span class="badge bg-<?= $engine === 'groq' ? 'success' : 'secondary' ?>">
                    <?= $engine === 'groq' ? 'AI extraction' : 'Fallback parser' ?>
                </span>
            </div>
            <div class="card-body">
                <?php if ($warnings): ?>
                    <div class="alert alert-warning">
                        <b>Notes from the extractor</b>
                        <ul class="mb-0 mt-1">
                            <?php foreach (array_slice($warnings, 0, 12) as $warning): ?>
                                <li><?= esc($warning) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form action="<?= base_url('import/commit') ?>" method="post">
                    <input type="hidden" name="token" value="<?= esc($token) ?>">

                    <div class="table-responsive" style="max-height: 65vh;">
                        <table class="table table-sm table-striped align-middle">
                            <thead class="table-light" style="position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th style="width:55px">Import</th>
                                    <?php if ($target === 'scores'): ?>
                                        <th>ADM</th>
                                        <th>Subject</th>
                                        <th>CAT (30)</th>
                                        <th>Project (10)</th>
                                        <th>Exam (60)</th>
                                    <?php else: ?>
                                        <th>ADM</th>
                                        <th>First name</th>
                                        <th>Surname</th>
                                        <th>Phone</th>
                                        <th>Class</th>
                                        <th>Date of birth</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rows as $index => $row): ?>
                                <tr>
                                    <td>
                                        <input class="form-check-input" type="checkbox" name="skip[<?= (int) $index ?>]" value="1" title="Tick to skip this row">
                                    </td>
                                    <?php if ($target === 'scores'): ?>
                                        <td><input class="form-control form-control-sm" name="rows[<?= (int) $index ?>][adm]" value="<?= esc($row['adm'] ?? '') ?>"></td>
                                        <td>
                                            <select class="form-select form-select-sm" name="rows[<?= (int) $index ?>][subject]">
                                                <?php foreach ($subjects as $subject): ?>
                                                    <option value="<?= esc($subject['code']) ?>" <?= ($row['subject'] ?? '') === $subject['code'] ? 'selected' : '' ?>>
                                                        <?= esc(strtoupper($subject['code']) . ' — ' . $subject['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td><input type="number" min="0" max="30" class="form-control form-control-sm" name="rows[<?= (int) $index ?>][cat]" value="<?= (int) ($row['cat'] ?? 0) ?>"></td>
                                        <td><input type="number" min="0" max="10" class="form-control form-control-sm" name="rows[<?= (int) $index ?>][project]" value="<?= (int) ($row['project'] ?? 0) ?>"></td>
                                        <td><input type="number" min="0" max="60" class="form-control form-control-sm" name="rows[<?= (int) $index ?>][exam]" value="<?= (int) ($row['exam'] ?? 0) ?>"></td>
                                    <?php else: ?>
                                        <td><input class="form-control form-control-sm" name="rows[<?= (int) $index ?>][adm]" value="<?= esc($row['adm'] ?? '') ?>"></td>
                                        <td><input class="form-control form-control-sm" name="rows[<?= (int) $index ?>][fname]" value="<?= esc($row['fname'] ?? '') ?>"></td>
                                        <td><input class="form-control form-control-sm" name="rows[<?= (int) $index ?>][lname]" value="<?= esc($row['lname'] ?? '') ?>"></td>
                                        <td><input class="form-control form-control-sm" name="rows[<?= (int) $index ?>][phone]" value="<?= esc($row['phone'] ?? '') ?>"></td>
                                        <td>
                                            <input class="form-control form-control-sm" list="classOptions" name="rows[<?= (int) $index ?>][class]" value="<?= esc($row['class'] ?? '') ?>">
                                        </td>
                                        <td><input type="date" class="form-control form-control-sm" name="rows[<?= (int) $index ?>][dob]" value="<?= esc($row['dob'] ?? '') ?>"></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <datalist id="classOptions">
                        <?php foreach ($classes as $class): ?>
                            <option value="<?= esc($class) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <a href="<?= base_url('import') ?>" class="btn btn-outline-secondary">Start over</a>
                        <div class="d-flex gap-2">
                            <span class="text-muted small align-self-center">Existing admission numbers are updated; new ones are created.</span>
                            <button class="btn btn-primary" onclick="return confirm('Import these rows into the portal now?');">Import rows</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
