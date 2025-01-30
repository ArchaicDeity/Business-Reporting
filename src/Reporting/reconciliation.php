<?php

declare(strict_types=1);

use BusinessReporting\Layout;
use BusinessReporting\Reporting\Reconciliation;
use BusinessReporting\ReportingValues;

$money = ReportingValues::decimal(...);
$groupCounts = array_column($groups, 'records', 'status');
?>
<section aria-labelledby="comparison">
    <h2 id="comparison">Ledger and statement comparison</h2>
    <dl class="counts">
        <?php foreach (Reconciliation::LABELS as $status => $label): ?>
            <div><dt><?= $label ?></dt><dd><?= $groupCounts[$status] ?? 0 ?></dd></div>
        <?php endforeach ?>
        <div><dt>Net variance (USD)</dt><dd><?= $money($cents) ?></dd></div>
    </dl>
    <?php if ($rows === []): ?>
        <p>No records match these filters.</p>
    <?php else: ?>
        <div class="table-area" tabindex="0" role="region" aria-label="Matched references and discrepancies">
            <table aria-label="Matched references and discrepancies">
                <thead><tr><th scope="col">Reference</th><th scope="col">Status</th><th scope="col">Ledger</th><th scope="col">Statement</th><th scope="col">Variance (USD)</th><th scope="col">Differences</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <th scope="row"><?= $escape($row['reference']) ?></th>
                            <td><span class="status <?= $escape($row['status']) ?>"><?= Reconciliation::LABELS[$row['status']] ?></span></td>
                            <?php foreach (['ledger', 'statement'] as $feed): ?>
                                <td>
                                    <?php if ($row[$feed . '_id'] === null): ?>
                                        Missing
                                    <?php else: ?>
                                        <a href="<?= $escape(Layout::url('entry', ['id' => $row[$feed . '_id']])) ?>"><?= $money($row[$feed . '_cents']) ?><span class="visually-hidden"> · <?= $feed ?> entry <?= $escape($row['reference']) ?></span></a>
                                        <small><?= $escape($row[$feed . '_date']) ?> · <?= $escape($row[$feed . '_department']) ?> · Batch <?= $row[$feed . '_batch'] ?></small>
                                    <?php endif ?>
                                </td>
                            <?php endforeach ?>
                            <td><?= $money($row['variance_cents']) ?></td>
                            <td><?= $escape(Reconciliation::differences($row)) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>
