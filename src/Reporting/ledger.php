<?php

declare(strict_types=1);

use BusinessReporting\Layout;
use BusinessReporting\Reporting\Filters;
use BusinessReporting\ReportingValues;
?>
<?php if ($rows !== []): ?>
    <section class="dashboard-panel ledger-entries-panel" aria-labelledby="ledger-entries">
        <div class="dashboard-panel-header">
            <h2 id="ledger-entries">Ledger entries</h2>
            <span><?= Filters::ORDERS[$filters->sort] ?></span>
        </div>
        <p class="ledger-scroll-hint">Scroll the table for more columns.</p>
        <div class="table-area" tabindex="0" role="region" aria-label="Ledger entries">
            <table aria-label="Ledger entries">
                <thead><tr><th scope="col">Reference</th><th scope="col">Date</th><th scope="col">Department</th><th scope="col">Amount (USD)</th><th scope="col">Batch</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <th scope="row"><a href="<?= $escape(Layout::url('entry', ['id' => $row['id']])) ?>"><?= $escape($row['reference']) ?></a></th>
                            <td><?= $escape($row['posted_date']) ?></td><td><?= $escape($row['code']) ?></td>
                            <td><?= ReportingValues::decimal($row['amount_cents']) ?></td><td><?= $row['batch_id'] ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif ?>
