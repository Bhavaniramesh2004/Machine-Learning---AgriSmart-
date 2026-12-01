<?php
require __DIR__ . '/../config/db.php';

guard('farmer');

$farmerId = (int)$_SESSION['user']['id'];

$stmt = $pdo->prepare("
    SELECT
        id,
        title,
        result,
        recommendation,
        details,
        confidence,
        status,
        created_at,
        published_at
    FROM recommendations
    WHERE farmer_id = ?
      AND type = 'fertilizer'
      AND status = 'published'
    ORDER BY created_at DESC
    LIMIT 1
");

$stmt->execute([$farmerId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

require_once '_layout.php';

farmer_head('Fertilizer Recommendation');
farmer_nav('fertilizer.php');
farmer_top();
?>

<section class="page-heading">
    <span class="eyebrow">Machine Learning</span>
    <h1>🧪 Fertilizer Recommendation</h1>
    <p class="section-lead">
        Fertilizer recommendation provided by your administrator using the trained ML model.
    </p>
</section>

<section class="card">
<?php if ($r): ?>

    <span class="badge">
        Published Recommendation
    </span>

    <h2 style="font-size:30px;color:#1d6a3e;margin:15px 0 8px;">
        <?= e($r['result']) ?>
    </h2>

    <?php if (!empty($r['title'])): ?>
        <h3><?= e($r['title']) ?></h3>
    <?php endif; ?>

    <?php if (!empty($r['details'])): ?>
        <p class="muted">
            <?= nl2br(e($r['details'])) ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($r['recommendation'])): ?>
        <p>
            <strong>Recommended Fertilizer:</strong>
            <?= e($r['recommendation']) ?>
        </p>
    <?php endif; ?>

    <?php if ($r['confidence'] !== null): ?>
        <p class="muted">
            <strong>Confidence:</strong>
            <?= number_format((float)$r['confidence'] * 100, 2) ?>%
        </p>
    <?php endif; ?>

    <small class="muted">
        Published:
        <?= e($r['published_at'] ?: $r['created_at']) ?>
    </small>

<?php else: ?>

    <div class="empty">
        <div style="font-size:50px;">🧪</div>
        <h2>No Recommendation Yet</h2>
        <p>Your administrator has not published a fertilizer recommendation yet.</p>
    </div>

<?php endif; ?>
</section>

<?php farmer_end(); ?>