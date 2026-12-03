<?php /** @var list<array<string,mixed>> $rows @var int $page @var int $pages @var int $total @var int $from @var int $to */ ?>
<section class="card">
    <h1>Audit log</h1>
    <table class="audit">
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= e($row['created_at']) ?></td>
                <td><?= e($row['admin_name'] ?? ($row['admin_id'] ? '#' . $row['admin_id'] : '—')) ?></td>
                <td><?= e($row['action']) ?></td>
                <td><?= e(trim(($row['entity_type'] ?? '') . ' ' . ($row['entity_id'] ?? ''))) ?></td>
                <td><code><?= e($row['details'] ?? '') ?></code></td>
                <td><?= e($row['ip']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($total === 0): ?>
        <p class="muted">Nothing has been recorded yet.</p>
    <?php else: ?>
        <?php $pageUrl = '/admin/audit?page='; include __DIR__ . '/_pager.php'; ?>
    <?php endif; ?>
</section>
