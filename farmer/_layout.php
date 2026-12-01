<?php
require_once __DIR__ . '/../config/db.php';
guard('farmer');

function farmer_head(string $title): void {
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=e($title)?> | AGRISMART</title>
<?php $cssBase = is_dir(__DIR__.'/../assets/css') ? '../assets/css' : '../css'; ?>
<link rel="stylesheet" href="<?=$cssBase?>/style.css">
<link rel="stylesheet" href="<?=$cssBase?>/dashboard.css">
<link rel="stylesheet" href="<?=$cssBase?>/modules.css">
<link rel="stylesheet" href="<?=$cssBase?>/farmer-compact.css">
</head>
<body class="farmer-compact-portal">
<div class="layout">
<?php
}

function farmer_nav(string $active=''): void {
    $items = [
        'dashboard.php'            => ['🏠','Dashboard'],
        'profile.php'              => ['👤','My Profile'],
        'farm.php'                 => ['🚜','My Farm'],
        'crop_recommendation.php'  => ['🌱','Crop Recommendation'],
        'fertilizer.php'           => ['🧪','Fertilizer Recommendation'],
        'disease_detection.php'    => ['🩺','Disease Prediction'],
        'weather_irrigation.php'   => ['🌦️','Weather & Irrigation'],
        'market_prices.php'        => ['💰','Market Prices'],
        'market_profit.php'        => ['📈','Market & Profit'],
        'history.php'              => ['📋','History'],
        'notifications.php'        => ['🔔','Notifications']
    ];
?>
<aside class="farmer-module-sidebar" id="farmerSidebar">
    <div class="farmer-module-brand">
        <div class="farmer-brand-icon">🌱</div>
        <div>
            <div class="farmer-brand-name">AGRI<span>SMART</span></div>
            <div class="farmer-brand-role">Farmer Portal</div>
        </div>
    </div>

    <div class="farmer-module-label">Farmer Modules</div>

    <nav class="farmer-module-nav">
        <?php foreach ($items as $page => $item): ?>
            <a href="<?=e($page)?>" class="<?= $active === $page ? 'active' : '' ?>">
                <span class="farmer-module-icon"><?=e($item[0])?></span>
                <span><?=e($item[1])?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="farmer-module-logout">
        <a href="../logout.php">
            <span class="farmer-module-icon">🚪</span>
            <span>Logout</span>
        </a>
    </div>
</aside>
<?php
}

function farmer_top(): void {
?>
<main class="farmer-module-main">
    <header class="farmer-module-topbar">
        <div class="farmer-top-left">
            <button class="farmer-menu-toggle" type="button"
                    onclick="document.getElementById('farmerSidebar').classList.toggle('open')"
                    aria-label="Toggle navigation">☰</button>
            <div>
                <span class="farmer-top-kicker">AGRISMART</span>
                <strong>Farmer Portal</strong>
            </div>
        </div>

        <div class="farmer-top-user">
            <a href="notifications.php" class="farmer-notification" title="Notifications">🔔</a>
            <div class="farmer-user-avatar">
                <?=e(strtoupper(substr($_SESSION['user']['name'] ?? 'F', 0, 1)))?>
            </div>
            <div class="farmer-user-name">
                <strong><?=e($_SESSION['user']['name'] ?? 'Farmer')?></strong>
                <small>Farmer</small>
            </div>
        </div>
    </header>
    <div class="farmer-module-content">
<?php
}

function farmer_end(): void {
?>
    </div>
</main>
</div>
<script>
document.addEventListener('click', function (event) {
    const sidebar = document.getElementById('farmerSidebar');
    if (!sidebar || window.innerWidth > 1050) return;
    if (event.target.closest('.farmer-module-nav a, .farmer-module-logout a')) {
        sidebar.classList.remove('open');
    }
});
</script>
</body>
</html>
<?php
}
?>
