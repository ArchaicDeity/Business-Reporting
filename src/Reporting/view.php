<?php

declare(strict_types=1);

use BusinessReporting\Layout;

$escape = Layout::escape(...);
Layout::open($title, $page);
if ($error !== null): ?>
    <p class="error" role="alert"><?= $escape($error) ?></p>
    <p><a href="<?= $escape(Layout::url($page)) ?>">Return to <?= $escape(strtolower($title)) ?></a></p>
<?php else: ?>
    <form method="get" action="/" class="report-filters" aria-label="Report filters">
        <input type="hidden" name="page" value="<?= $escape($page) ?>">
        <div><label for="from">From</label><input id="from" name="from" type="date" value="<?= $escape($filters->from) ?>"></div>
        <div><label for="to">To</label><input id="to" name="to" type="date" value="<?= $escape($filters->to) ?>"></div>
        <div>
            <label for="department">Department</label>
            <select id="department" name="department">
                <option value="">All departments</option>
                <?php foreach ($departments as $code => $name): ?>
                    <option value="<?= $escape((string) $code) ?>"<?= $code === $filters->department ? ' selected' : '' ?>><?= $escape($name) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div class="form-actions">
            <button type="submit">Apply filters</button>
            <a href="<?= $escape(Layout::url($page)) ?>">Clear</a>
        </div>
    </form>
    <div class="report-actions">
        <?php if ($filters->month !== ''): ?>
            <span>Month: <?= $escape($filters->month) ?></span>
            <a href="<?= $escape(Layout::url($page, array_diff_key($filters->query(), ['month' => true]))) ?>">Show all months</a>
        <?php endif ?>
        <a class="download" href="<?= $escape(Layout::url($page, $filters->query() + ['export' => 'xlsx'])) ?>">Download Excel</a>
    </div>
    <?php require $reconcile ? __DIR__ . '/reconciliation.php' : __DIR__ . '/ledger.php'; ?>
    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="Result pages">
            <?php if ($current > 1): ?>
                <a href="<?= $escape(Layout::url($page, $filters->query() + ['p' => $current - 1])) ?>">Previous</a>
            <?php endif ?>
            <span>Page <?= $current ?> of <?= $pages ?></span>
            <?php if ($current < $pages): ?>
                <a href="<?= $escape(Layout::url($page, $filters->query() + ['p' => $current + 1])) ?>">Next</a>
            <?php endif ?>
        </nav>
    <?php endif ?>
<?php endif;
Layout::close();
