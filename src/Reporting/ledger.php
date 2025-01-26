<?php

declare(strict_types=1);

use BusinessReporting\Layout;
use BusinessReporting\ReportingValues;

$money = ReportingValues::decimal(...);
?>
<section aria-labelledby="ledger-summary">
    <h2 id="ledger-summary">Ledger summary</h2>
    <dl class="counts">
        <div><dt>Records</dt><dd><?= $records ?></dd></div>
        <div><dt>Total (USD)</dt><dd><?= $money($cents) ?></dd></div>
    </dl>
    <?php if ($groups === []): ?>
        <p>No ledger records match these filters.</p>
    <?php else: ?>
        <div class="table-area" tabindex="0" role="region" aria-label="Monthly department totals">
            <table aria-label="Monthly department totals">
                <thead><tr><th scope="col">Month</th><th scope="col">Department</th><th scope="col">Records</th><th scope="col">Total (USD)</th></tr></thead>
                <tbody>
                    <?php foreach ($groups as $group): ?>
                        <tr>
                            <th scope="row"><a href="<?= $escape(Layout::url('report', array_replace($filters->query(), ['month' => $group['month'], 'department' => $group['code']]))) ?>"><?= $escape($group['month']) ?><span class="visually-hidden">, <?= $escape($group['name']) ?> details</span></a></th>
                            <td><?= $escape($group['name']) ?></td><td><?= $group['records'] ?></td><td><?= $money($group['cents']) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>
<?php if ($rows !== []): ?>
    <section aria-labelledby="ledger-entries">
        <h2 id="ledger-entries">Ledger entries</h2>
        <div class="table-area" tabindex="0" role="region" aria-label="Ledger entries">
            <table aria-label="Ledger entries">
                <thead><tr><th scope="col">Reference</th><th scope="col">Date</th><th scope="col">Department</th><th scope="col">Amount (USD)</th><th scope="col">Batch</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <th scope="row"><a href="<?= $escape(Layout::url('entry', ['id' => $row['id']])) ?>"><?= $escape($row['reference']) ?></a></th>
                            <td><?= $escape($row['posted_date']) ?></td><td><?= $escape($row['code']) ?></td>
                            <td><?= $money($row['amount_cents']) ?></td><td><?= $row['batch_id'] ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif ?>
