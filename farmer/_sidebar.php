<?php
$__active = basename($_SERVER['PHP_SELF']);
$__items = [
 'dashboard.php'=>['🏠','Dashboard'],
 'profile.php'=>['👤','My Profile'],
 'farm.php'=>['🚜','My Farm Details'],
 'crop.php'=>['🌱','Crop Recommendation'],
 'fertilizer.php'=>['🧪','Fertilizer Recommendation'],
 'disease_detection.php'=>['🍃','Disease Prediction'],
 'weather_irrigation.php'=>['🌦️','Weather & Irrigation'],
 'market_prices.php'=>['💰','Market Prices'],
 'market_profit.php'=>['📈','Market & Profit'],
 'history.php'=>['📊','History / Reports'],
 'notifications.php'=>['🔔','Notifications']
];
?>
<aside class="agri-sidebar">
 <div class="brand"><h2>🌱 AgriSmart</h2><p>Smart Agriculture Portal</p></div>
 <div class="user-box"><div class="user-name"><?= htmlspecialchars($_SESSION['user']['name'] ?? 'Farmer', ENT_QUOTES, 'UTF-8') ?></div><div class="user-role">Farmer</div></div>
 <nav class="menu"><div class="menu-title">Main Menu</div>
 <?php foreach($__items as $__p=>$__n): ?>
 <a class="<?= $__active===$__p?'active':'' ?>" href="<?= $__p ?>"><span class="menu-icon"><?= $__n[0] ?></span><span><?= $__n[1] ?></span></a>
 <?php endforeach; ?>
 </nav>
 <div class="sidebar-bottom"><a class="logout" href="../logout.php"><span class="menu-icon">🚪</span><span>Logout</span></a></div>
</aside>