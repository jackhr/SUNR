<?php
/** Page numbers under a long list. @var int $page @var int $pages @var int $total @var int $from @var int $to @var string $pageUrl e.g. "/admin/bookings?show=all&page=" */
?>
<nav class="pager" aria-label="Pages">
    <span class="muted">Showing <?= e(number_format($from)) ?>–<?= e(number_format($to)) ?> of <?= e(number_format($total)) ?></span>
    <?php if ($pages > 1): ?>
        <span class="pages">
            <?php if ($page > 1): ?><a href="<?= e($pageUrl . ($page - 1)) ?>" rel="prev">← Previous</a><?php endif; ?>
            <?php foreach (admin_page_numbers($page, $pages) as $n): ?>
                <?php if ($n === null): ?><span class="gap">…</span>
                <?php elseif ($n === $page): ?><span class="current" aria-current="page"><?= e($n) ?></span>
                <?php else: ?><a href="<?= e($pageUrl . $n) ?>"><?= e($n) ?></a><?php endif; ?>
            <?php endforeach; ?>
            <?php if ($page < $pages): ?><a href="<?= e($pageUrl . ($page + 1)) ?>" rel="next">Next →</a><?php endif; ?>
        </span>
    <?php endif; ?>
</nav>
