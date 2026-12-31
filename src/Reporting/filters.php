<?php

declare(strict_types=1);

use BusinessReporting\Layout;
use BusinessReporting\Reporting\Filters;

?>
<form method="get" action="/" class="report-filters<?= $reconcile ? '' : ' dashboard-filters' ?>" aria-label="Report filters">
    <input type="hidden" name="page" value="<?= $escape($page) ?>">
    <?php if ($filters->month !== ''): ?>
        <input type="hidden" name="month" value="<?= $escape($filters->month) ?>">
    <?php endif ?>
    <div class="filter-date"><label for="from">From</label><input id="from" name="from" type="date" value="<?= $escape($filters->from) ?>"></div>
    <div class="filter-date"><label for="to">To</label><input id="to" name="to" type="date" value="<?= $escape($filters->to) ?>"></div>
    <div class="filter-wide">
        <label for="department">Department</label>
        <select id="department" name="department">
            <option value="">All departments</option>
            <?php foreach ($departments as $code => $name): ?>
                <option value="<?= $escape((string) $code) ?>"<?= $code === $filters->department ? ' selected' : '' ?>><?= $escape($name) ?></option>
            <?php endforeach ?>
        </select>
    </div>
    <?php if (!$reconcile): ?>
        <?php $activeOptions = (int) ($filters->reference !== '') + (int) ($filters->sort !== 'newest'); ?>
        <details class="advanced-filters"<?= $activeOptions > 0 ? ' open' : '' ?>>
            <summary>More filters<?php if ($activeOptions > 0): ?> <span><?= $activeOptions ?> active</span><?php endif ?></summary>
            <div class="advanced-fields">
                <div>
                    <label for="reference">Reference starts with</label>
                    <input id="reference" name="reference" type="search" maxlength="40" spellcheck="false" value="<?= $escape($filters->reference) ?>">
                </div>
                <div>
                    <label for="sort">Sort entries</label>
                    <select id="sort" name="sort">
                        <?php foreach (Filters::ORDERS as $order => $label): ?>
                            <option value="<?= $order ?>"<?= $order === $filters->sort ? ' selected' : '' ?>><?= $label ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
            </div>
        </details>
    <?php endif ?>
    <div class="form-actions">
        <button type="submit">Apply filters</button>
        <a href="<?= $escape(Layout::url($page)) ?>">Clear filters</a>
    </div>
</form>
