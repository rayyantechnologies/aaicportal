<div class="page-body">
    <div class="container-fluid py-3">
        <?= view('manage/_alerts') ?>

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-1">AI Settings</h5>
                            <span>Groq powers messy-data extraction and report-card comment suggestions.</span>
                        </div>
                        <span class="badge bg-<?= $configured ? 'success' : 'secondary' ?>">
                            <?= $configured ? 'Configured' : 'Not configured' ?>
                        </span>
                    </div>
                    <div class="card-body">
                        <?php if ($hasEnvKey): ?>
                            <div class="alert alert-info">
                                A key is also set in <code>.env</code> (<code>GROQ_API_KEY</code>). The environment key takes precedence over the key stored here.
                            </div>
                        <?php endif; ?>

                        <form action="<?= base_url('settings') ?>" method="post">
                            <div class="mb-3">
                                <label class="form-label">Groq API key</label>
                                <input type="password" name="api_key" class="form-control" autocomplete="new-password" placeholder="<?= $maskedKey ? esc($maskedKey) : 'gsk_…' ?>">
                                <div class="form-text">Leave blank to keep the current key. The key is never printed back to the browser.</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Model</label>
                                <input type="text" name="model" class="form-control" list="modelOptions" value="<?= esc($model) ?>">
                                <datalist id="modelOptions">
                                    <?php foreach ($models as $option): ?>
                                        <option value="<?= esc($option) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                                <div class="form-text">Default: <code>llama-3.3-70b-versatile</code>. Use a model available to your Groq account.</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">API base URL</label>
                                <input type="url" name="base_url" class="form-control" value="<?= esc($baseUrl) ?>">
                                <div class="form-text">Keep the default unless you use an OpenAI-compatible proxy.</div>
                            </div>

                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="clear_key" value="1" id="clearKey">
                                <label class="form-check-label" for="clearKey">Remove the stored key</label>
                            </div>

                            <div class="d-flex gap-2">
                                <button class="btn btn-primary">Save settings</button>
                                <button class="btn btn-outline-success" formaction="<?= base_url('settings/test') ?>" formmethod="post">
                                    Test connection
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card mb-3">
                    <div class="card-header"><h5 class="mb-0">How it is used</h5></div>
                    <div class="card-body small">
                        <p><b>Messy import:</b> pasted registers, WhatsApp lists and score notes are converted to structured rows, then previewed before saving.</p>
                        <p><b>Comment Studio:</b> previous comments from the same class (or the school-wide bank) are supplied to the model as tone references.</p>
                        <p class="mb-0"><b>Fallback:</b> if the key is missing or a request fails, the portal still imports CSV/TSV data and writes comments with its built-in writer.</p>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Safety</h5></div>
                    <div class="card-body small text-muted">
                        Nothing is written to student records until you review and confirm the import preview. AI requests leave the server only when you click Analyse or Generate.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
