<?php

declare(strict_types=1);

use BusinessReporting\Layout;
use BusinessReporting\ReportingValues;

$escape = Layout::escape(...);
Layout::open($entry === null ? 'Source record' : 'Source record ' . $entry['reference'], 'entry');
if ($entry === null): ?>
    <p class="error" role="alert"><?= $escape($error) ?></p>
<?php else: ?>
    <section aria-label="Record and batch details">
        <dl class="entry-details">
            <dt>Feed</dt><dd><?= $escape(ucfirst($entry['feed'])) ?></dd>
            <dt>Date</dt><dd><?= $escape($entry['posted_date']) ?></dd>
            <dt>Department</dt><dd><?= $escape($entry['name']) ?> (<?= $escape($entry['code']) ?>)</dd>
            <dt>Amount (USD)</dt><dd><?= ReportingValues::decimal($entry['amount_cents']) ?></dd>
            <dt>Import batch</dt><dd><?= $entry['batch_id'] ?></dd>
            <dt>CSV record</dt><dd><?= $entry['source_record'] ?></dd>
            <?php if ($entry['confirmed_at'] !== null): ?>
                <dt>Confirmed (UTC)</dt><dd><?= $escape($entry['confirmed_at']) ?></dd>
            <?php endif ?>
        </dl>
    </section>
<?php endif;
Layout::close();
