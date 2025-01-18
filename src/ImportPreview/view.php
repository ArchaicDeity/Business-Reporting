<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$dollars = static function (int $cents): string {
    $absolute = abs($cents);
    return ($cents < 0 ? '-' : '') . intdiv($absolute, 100) . '.' . sprintf('%02d', $absolute % 100);
};

$labels = ['ready' => 'Ready', 'duplicate' => 'Exact duplicate', 'conflict' => 'Conflict', 'invalid' => 'Invalid'];
$counts = array_fill_keys(array_keys($labels), 0);
foreach ($rows ?? [] as $row) {
    $counts[$row['status']]++;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CSV import preview</title>
    <link rel="stylesheet" href="/import-preview.css">
</head>
<body>
<main>
    <h1>CSV import preview</h1>
    <form method="post" enctype="multipart/form-data" action="/">
        <div>
            <label for="feed">Feed</label>
            <select name="feed" id="feed">
                <option value="ledger"<?= $feed === 'ledger' ? ' selected' : '' ?>>Ledger</option>
                <option value="statement"<?= $feed === 'statement' ? ' selected' : '' ?>>Statement</option>
            </select>
        </div>
        <div>
            <label for="csv">CSV file</label>
            <input type="file" name="csv" id="csv" accept=".csv,text/csv" aria-describedby="csv-hint" required>
            <p id="csv-hint">Use fictional data. Maximum 2 MiB and 5,000 records.</p>
        </div>
        <button type="submit">Preview CSV</button>
    </form>

    <?php if ($error !== null): ?>
        <p class="error" role="alert"><?= $escape($error) ?></p>
    <?php endif ?>

    <?php if ($rows !== null): ?>
        <section aria-labelledby="results">
            <h2 id="results">Preview results</h2>
            <p>No records were imported.</p>
            <dl class="counts">
                <?php foreach ($counts as $status => $count): ?>
                    <div><dt><?= $labels[$status] ?></dt><dd><?= $count ?></dd></div>
                <?php endforeach ?>
            </dl>
            <div class="table-area" tabindex="0" role="region" aria-label="Preview rows">
                <table aria-label="CSV preview">
                    <thead>
                        <tr><th scope="col">Record</th><th scope="col">Reference</th><th scope="col">Date</th>
                            <th scope="col">Department</th><th scope="col">Amount (USD)</th><th scope="col">Status</th>
                            <th scope="col">Details</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php $entry = $row['entry']; ?>
                            <tr>
                                <th scope="row"><?= $row['number'] ?></th>
                                <td><?= $escape($row['reference']) ?></td>
                                <td><?= $escape($entry['posted_date'] ?? '') ?></td>
                                <td><?= $escape($entry['department_code'] ?? '') ?></td>
                                <td><?= $entry === null ? '' : $dollars($entry['amount_cents']) ?></td>
                                <td><span class="status <?= $row['status'] ?>"><?= $labels[$row['status']] ?></span></td>
                                <td>
                                    <?php if ($row['issues'] !== []): ?>
                                        <ul>
                                            <?php foreach ($row['issues'] as $issue): ?>
                                                <li><?= $escape($issue) ?></li>
                                            <?php endforeach ?>
                                        </ul>
                                    <?php endif ?>
                                </td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif ?>
</main>
</body>
</html>
