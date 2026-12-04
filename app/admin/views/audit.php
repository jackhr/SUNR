<?php /** @var list<array<string,mixed>> $rows @var array{key: string, dir: string, sql: string, columns: array} $sort @var int $page @var int $pages @var int $total @var int $from @var int $to */ ?>
<section class="card">
    <h1>Audit log</h1>
    <table class="audit">
        <thead><tr>
            <?= admin_sort_th('When', 'when', $sort, '/admin/audit') ?>
            <?= admin_sort_th('Who', 'who', $sort, '/admin/audit') ?>
            <?= admin_sort_th('Action', 'action', $sort, '/admin/audit') ?>
            <?= admin_sort_th('Record', 'record', $sort, '/admin/audit') ?>
            <th>Details</th>
            <?= admin_sort_th('IP', 'ip', $sort, '/admin/audit') ?>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= e($row['created_at']) ?></td>
                <td><?= e($row['admin_name'] ?? ($row['admin_id'] ? '#' . $row['admin_id'] : '—')) ?></td>
                <td><?= e($row['action']) ?></td>
                <td><?= e(trim(($row['entity_type'] ?? '') . ' ' . ($row['entity_id'] ?? ''))) ?></td>
                <td><?php
                    $details = json_decode((string) ($row['details'] ?? ''), true);
                    if (!is_array($details)) {
                        echo $row['details'] === null ? '' : '<code>' . e($row['details']) . '</code>';
                    } else {
                        $changes = is_array($details['changes'] ?? null) ? $details['changes'] : [];
                        unset($details['changes']);
                        foreach ($details as $key => $value) {
                            echo '<div class="detail"><span class="muted">' . e(str_replace('_', ' ', (string) $key)) . ':</span> '
                                . e(is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</div>';
                        }
                        foreach ($changes as $label => $pair) {
                            [$old, $new] = is_array($pair) ? array_pad(array_values($pair), 2, '') : ['', (string) $pair];
                            echo '<div class="change"><b>' . e((string) $label) . ':</b> <del>' . e((string) $old) . '</del> → <ins>' . e((string) $new) . '</ins></div>';
                        }
                    }
                ?></td>
                <td><?= e($row['ip']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($total === 0): ?>
        <p class="muted">Nothing has been recorded yet.</p>
    <?php else: ?>
        <?php $pageUrl = admin_sorted_page_url('/admin/audit', $sort); include __DIR__ . '/_pager.php'; ?>
    <?php endif; ?>
</section>
