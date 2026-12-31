<?php

declare(strict_types=1);

use BusinessReporting\Layout;

$escape = Layout::escape(...);
Layout::open($title, $page, showHeading: $reconcile || $error !== null);
if ($error !== null): ?>
    <p class="error" role="alert"><?= $escape($error) ?></p>
    <p><a href="<?= $escape(Layout::url($page)) ?>">Return to <?= $escape(strtolower($title)) ?></a></p>
<?php else: ?>
    <?php if ($reconcile): ?>
        <?php require __DIR__ . '/filters.php'; ?>
        <div class="report-actions">
            <a class="download" href="<?= $escape(Layout::url($page, $filters->query() + ['export' => 'xlsx'])) ?>">Download Excel</a>
        </div>
        <?php require __DIR__ . '/reconciliation.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/Dashboard/view.php'; ?>
    <?php endif ?>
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
