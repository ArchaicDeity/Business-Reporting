<?php

declare(strict_types=1);

use BusinessReporting\Layout;
use BusinessReporting\Reporting\Dashboard\Presentation;
use BusinessReporting\ReportingValues;

require_once __DIR__ . '/Presentation.php';

$money = ReportingValues::decimal(...);
$departmentTotals = Presentation::departments($groups);
$amounts = array_column($departmentTotals, 'cents');
$scale = max([1, ...array_map(abs(...), $amounts)]);
$hasNegative = min([0, ...$amounts]) < 0;
$hasPositive = max([0, ...$amounts]) > 0;
?>
<div class="ledger-dashboard">
    <div class="dashboard-heading">
        <div>
            <h1>Business reports</h1>
            <?php if ($latestDate !== null): ?>
                <p>Latest ledger entry <time datetime="<?= $escape($latestDate) ?>"><?= (new DateTimeImmutable($latestDate))->format('j M Y') ?></time></p>
            <?php endif ?>
        </div>
        <a class="dashboard-action" href="<?= $escape(Layout::url('report', $filters->query() + ['export' => 'xlsx'])) ?>">Download Excel</a>
    </div>

    <dl class="dashboard-metrics" aria-label="Ledger summary">
        <div>
            <dt>Ledger total <span>USD</span></dt>
            <dd><?= $money($cents) ?></dd>
        </div>
        <div>
            <dt>Matching entries</dt>
            <dd><?= number_format($records) ?></dd>
        </div>
        <div>
            <dt>Departments in view</dt>
            <dd><?= number_format(count($departmentTotals)) ?></dd>
        </div>
    </dl>

    <section class="dashboard-filter-panel" aria-label="Report controls">
        <?php if ($latestDate !== null): ?>
            <nav class="period-picker" aria-label="Quick date ranges">
                <?php foreach (Presentation::periods($latestDate) as $label => $period): ?>
                    <?php $active = $filters->month === '' && $filters->from === $period['from'] && $filters->to === $period['to']; ?>
                    <a href="<?= $escape(Layout::url('report', Presentation::periodParameters($filters, $period))) ?>"<?= $active ? ' aria-current="true"' : '' ?>><?= $escape($label) ?></a>
                <?php endforeach ?>
            </nav>
        <?php endif ?>
        <?php require dirname(__DIR__) . '/filters.php'; ?>
        <?php if ($filters->month !== ''): ?>
            <div class="dashboard-drill">
                <span>Month <?= $escape($filters->month) ?></span>
                <a href="<?= $escape(Layout::url('report', array_diff_key($filters->query(), ['month' => true]))) ?>">Show all months</a>
            </div>
        <?php endif ?>
    </section>

    <?php if ($groups === []): ?>
        <section class="dashboard-empty" aria-labelledby="no-records">
            <h2 id="no-records">No matching ledger entries</h2>
            <?php if ($latestDate === null): ?>
                <a href="<?= $escape(Layout::url('import')) ?>">Import a ledger CSV</a>
            <?php else: ?>
                <a href="<?= $escape(Layout::url('report')) ?>">Clear filters</a>
            <?php endif ?>
        </section>
    <?php else: ?>
        <div class="dashboard-overview">
            <section class="dashboard-panel" aria-labelledby="department-totals">
                <div class="dashboard-panel-header">
                    <h2 id="department-totals">Department totals</h2>
                    <span>USD</span>
                </div>
                <ul class="department-comparison">
                    <?php foreach ($departmentTotals as $department): ?>
                        <li>
                            <div class="department-comparison-label">
                                <?php if ($filters->department === $department['code']): ?>
                                    <span><?= $escape($department['name']) ?></span>
                                <?php else: ?>
                                    <a href="<?= $escape(Layout::url('report', array_replace($filters->query(), ['department' => $department['code']]))) ?>"><?= $escape($department['name']) ?></a>
                                <?php endif ?>
                                <strong><?= $money($department['cents']) ?></strong>
                            </div>
                            <div class="department-bars" aria-hidden="true">
                                <?php if ($hasNegative): ?>
                                    <progress class="negative" value="<?= max(0, -$department['cents']) ?>" max="<?= $scale ?>"></progress>
                                <?php endif ?>
                                <?php if ($hasPositive || !$hasNegative): ?>
                                    <progress value="<?= max(0, $department['cents']) ?>" max="<?= $scale ?>"></progress>
                                <?php endif ?>
                            </div>
                        </li>
                    <?php endforeach ?>
                </ul>
            </section>

            <section class="dashboard-panel" aria-labelledby="monthly-breakdown">
                <div class="dashboard-panel-header">
                    <h2 id="monthly-breakdown">Monthly breakdown</h2>
                    <span>USD</span>
                </div>
                <div class="table-area" tabindex="0" role="region" aria-label="Monthly department totals">
                    <table class="month-table" aria-label="Monthly department totals">
                        <thead><tr><th scope="col">Month</th><th scope="col">Department</th><th scope="col">Entries</th><th scope="col">Total</th></tr></thead>
                        <tbody>
                            <?php foreach ($groups as $group): ?>
                                <tr>
                                    <th scope="row"><a href="<?= $escape(Layout::url('report', array_replace($filters->query(), ['month' => $group['month'], 'department' => $group['code']]))) ?>"><?= (new DateTimeImmutable($group['month'] . '-01'))->format('M Y') ?><span class="visually-hidden">, <?= $escape($group['name']) ?> details</span></a></th>
                                    <td><?= $escape($group['name']) ?></td><td><?= $group['records'] ?></td><td><?= $money($group['cents']) ?></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <?php require dirname(__DIR__) . '/ledger.php'; ?>
    <?php endif ?>
</div>
