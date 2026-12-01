<?php 
require '../config/db.php';
require '_layout.php';
require_role('farmer');

$farmer_id = $_SESSION['user']['id'];
$notifications = [];

// 1. Fetch Standard DB Notifications (from general notifications table)
try {
    $s = $pdo->prepare('SELECT title, message, created_at, "general" AS category FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 10');
    $s->execute([$farmer_id]);
    $notifications = $s->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // If standard notifications table fails or is empty, start with empty array
    $notifications = [];
}

// 2. Auto-fetch Latest Crop Recommendation Result
try {
    $cropStmt = $pdo->prepare('SELECT * FROM crop_predictions WHERE farmer_id=? ORDER BY created_at DESC LIMIT 1');
    $cropStmt->execute([$farmer_id]);
    if ($crop = $cropStmt->fetch(PDO::FETCH_ASSOC)) {
        // Fallback checks for common column names: recommended_crop, crop, prediction, or result
        $cropName = $crop['recommended_crop'] ?? $crop['crop'] ?? $crop['prediction'] ?? $crop['result'] ?? 'Recommended Crop';
        
        $notifications[] = [
            'title' => '🌱 Crop Recommendation Result',
            'message' => 'Based on your latest soil test, the recommended crop to plant is: ' . htmlspecialchars($cropName),
            'created_at' => $crop['created_at'] ?? date('Y-m-d H:i:s'),
            'category' => 'crop'
        ];
    }
} catch (Exception $e) {
    // Gracefully handle if table or column varies
}

// 3. Auto-fetch Latest Fertilizer Recommendation Result
try {
    $fertStmt = $pdo->prepare('SELECT * FROM fertilizer_predictions WHERE farmer_id=? ORDER BY created_at DESC LIMIT 1');
    $fertStmt->execute([$farmer_id]);
    if ($fert = $fertStmt->fetch(PDO::FETCH_ASSOC)) {
        // Fallback checks for common column names: recommended_fertilizer, fertilizer, prediction, or result
        $fertName = $fert['recommended_fertilizer'] ?? $fert['fertilizer'] ?? $fert['prediction'] ?? $fert['result'] ?? 'Recommended Fertilizer';
        
        $notifications[] = [
            'title' => '🧪 Fertilizer Recommendation Result',
            'message' => 'Optimal fertilizer formulation for your crop: ' . htmlspecialchars($fertName),
            'created_at' => $fert['created_at'] ?? date('Y-m-d H:i:s'),
            'category' => 'fertilizer'
        ];
    }
} catch (Exception $e) {
    // Gracefully handle error
}

// 4. Auto-fetch Latest Irrigation Schedule/Alert
try {
    $irrStmt = $pdo->prepare('SELECT * FROM irrigation_schedules WHERE farmer_id=? ORDER BY created_at DESC LIMIT 1');
    $irrStmt->execute([$farmer_id]);
    if ($irr = $irrStmt->fetch(PDO::FETCH_ASSOC)) {
        $waterAmount = $irr['water_amount_mm'] ?? $irr['water_amount'] ?? 'Optimal';
        $scheduleDate = $irr['schedule_date'] ?? $irr['created_at'] ?? date('Y-m-d');
        
        $notifications[] = [
            'title' => '💧 Irrigation Schedule Alert',
            'message' => 'Recommended application: ' . htmlspecialchars($waterAmount) . 'mm of water scheduled for ' . htmlspecialchars($scheduleDate),
            'created_at' => $scheduleDate,
            'category' => 'irrigation'
        ];
    }
} catch (Exception $e) {
    // Table may not exist yet
}

// 5. Auto-fetch Weather Alerts
try {
    $wStmt = $pdo->prepare('SELECT * FROM weather_alerts ORDER BY created_at DESC LIMIT 1');
    $wStmt->execute();
    if ($weather = $wStmt->fetch(PDO::FETCH_ASSOC)) {
        $alertType = $weather['alert_type'] ?? $weather['title'] ?? 'Notice';
        $description = $weather['description'] ?? $weather['message'] ?? 'Check local weather conditions before fieldwork.';
        
        $notifications[] = [
            'title' => '🌦️ Weather Advisory: ' . htmlspecialchars($alertType),
            'message' => htmlspecialchars($description),
            'created_at' => $weather['created_at'] ?? date('Y-m-d H:i:s'),
            'category' => 'weather'
        ];
    }
} catch (Exception $e) {
    // Table may not exist yet
}

// Sort all combined notifications chronologically (Newest first)
usort($notifications, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

farmer_head('Notifications');
farmer_nav('notifications.php');
farmer_top();
?>

<div class="content">
    <div class="section-title" style="margin-bottom: 20px;">
        <h2>Notifications & Smart Advisories</h2>
    </div>

    <?php foreach($notifications as $r): 
        // Dynamic badge color & styling setup
        $border_color = '#2f8f5b';
        $icon = '🔔';
        $badge = 'General';

        if (str_contains(strtolower($r['title']), 'crop') || ($r['category'] ?? '') === 'crop') {
            $icon = '🌱';
            $border_color = '#27ae60';
            $badge = 'Crop Advisory';
        } elseif (str_contains(strtolower($r['title']), 'fertilizer') || ($r['category'] ?? '') === 'fertilizer') {
            $icon = '🧪';
            $border_color = '#8e44ad';
            $badge = 'Fertilizer Plan';
        } elseif (str_contains(strtolower($r['title']), 'irrigation') || ($r['category'] ?? '') === 'irrigation') {
            $icon = '💧';
            $border_color = '#2980b9';
            $badge = 'Irrigation Alert';
        } elseif (str_contains(strtolower($r['title']), 'weather') || ($r['category'] ?? '') === 'weather') {
            $icon = '🌦️';
            $border_color = '#e67e22';
            $badge = 'Weather Advisory';
        }
    ?>
        <div class="card" style="margin-bottom: 14px; border-left: 5px solid <?= $border_color ?>; padding: 18px; border-radius: 12px; background: #ffffff;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span style="font-size: 20px;"><?= $icon ?></span>
                    <h3 style="margin: 0; font-size: 16px; color: #173026;"><?= e($r['title']) ?></h3>
                </div>
                <span style="font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px; background: #f0f4f1; color: <?= $border_color ?>;">
                    <?= $badge ?>
                </span>
            </div>
            
            <p style="margin: 0 0 10px 0; color: #333333; line-height: 1.5; font-size: 14px;">
                <?= e($r['message']) ?>
            </p>
            
            <small class="muted" style="color: #6f7e75; font-size: 12px;">
                📅 <?= e(date('M d, Y - h:i A', strtotime($r['created_at']))) ?>
            </small>
        </div>
    <?php endforeach; ?>

    <?php if (empty($notifications)): ?>
        <div class="card" style="padding: 30px; text-align: center; color: #6f7e75;">
            <h3>No notifications available</h3>
            <p>Once new recommendations or weather alerts are generated, they will appear here.</p>
        </div>
    <?php endif; ?>
</div>

<?php farmer_end(); ?>