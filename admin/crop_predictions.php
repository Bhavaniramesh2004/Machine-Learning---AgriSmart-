<?php
require_once __DIR__ . '/_layout.php';

$message = '';
$error   = '';

$farmers = [];
$history = [];

/* =========================================================
   LOAD FARMERS
========================================================= */
try {
    $stmt = $pdo->prepare("
        SELECT id, name, email
        FROM users
        WHERE role = 'farmer'
        ORDER BY name ASC
    ");
    $stmt->execute();
    $farmers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = 'Unable to load farmers from database.';
}

/* =========================================================
   CROP PREDICTION
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $farmer_id = (int)($_POST['farmer_id'] ?? 0);

    $nitrogen   = trim($_POST['nitrogen'] ?? '');
    $phosphorus = trim($_POST['phosphorus'] ?? '');
    $potassium  = trim($_POST['potassium'] ?? '');

    $temperature = trim($_POST['temperature'] ?? '');
    $humidity    = trim($_POST['humidity'] ?? '');
    $ph          = trim($_POST['ph'] ?? '');
    $rainfall    = trim($_POST['rainfall'] ?? '');

    /* VALIDATION */
    if ($farmer_id <= 0) {
        $error = 'Please select a farmer.';
    } elseif (
        $nitrogen === '' ||
        $phosphorus === '' ||
        $potassium === '' ||
        $temperature === '' ||
        $humidity === '' ||
        $ph === '' ||
        $rainfall === ''
    ) {
        $error = 'Please enter all crop prediction values.';
    } elseif (
        !is_numeric($nitrogen) ||
        !is_numeric($phosphorus) ||
        !is_numeric($potassium) ||
        !is_numeric($temperature) ||
        !is_numeric($humidity) ||
        !is_numeric($ph) ||
        !is_numeric($rainfall)
    ) {
        $error = 'Please enter valid numeric values.';
    } elseif ((float)$humidity < 0 || (float)$humidity > 100) {
        $error = 'Humidity must be between 0 and 100.';
    } elseif ((float)$ph < 0 || (float)$ph > 14) {
        $error = 'Soil pH must be between 0 and 14.';
    }

    /* CALL ML API */
    if ($error === '') {

        $payload = [
            'N'           => (float)$nitrogen,
            'P'           => (float)$phosphorus,
            'K'           => (float)$potassium,
            'temperature' => (float)$temperature,
            'humidity'    => (float)$humidity,
            'ph'          => (float)$ph,
            'rainfall'    => (float)$rainfall
        ];

        $ch = curl_init('http://127.0.0.1:5000/predict/crop');

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json'
            ]
        ]);

        $response   = curl_exec($ch);
        $curl_error = curl_error($ch);
        $http_code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            $error = 'Unable to connect to the ML service. Please start the Flask server on port 5000.';
        } else {
            $result = json_decode($response, true);

            if ($http_code !== 200) {
                $error = 'Crop prediction failed. ' . (is_array($result) && isset($result['error']) ? $result['error'] : 'ML server error.');
            } elseif (!is_array($result) || !isset($result['prediction'])) {
                $error = 'Invalid response received from crop ML service.';
            } else {
                $prediction = (string)$result['prediction'];
                $confidence = isset($result['confidence']) ? (float)$result['confidence'] : null;

                /* SAVE PREDICTION */
                try {
                    $insert = $pdo->prepare("
                        INSERT INTO crop_predictions
                        (farmer_id, prediction, confidence, nitrogen, phosphorus, potassium, temperature, humidity, ph, rainfall, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");

                    $insert->execute([
                        $farmer_id, $prediction, $confidence,
                        $nitrogen, $phosphorus, $potassium,
                        $temperature, $humidity, $ph, $rainfall
                    ]);

                    /* AUTO-PUBLISH TO RECOMMENDATIONS TABLE FOR FARMER VIEW */
                    $details = sprintf(
                        "N: %s, P: %s, K: %s | Temp: %s°C, Humidity: %s%%, pH: %s, Rainfall: %smm",
                        $nitrogen, $phosphorus, $potassium, $temperature, $humidity, $ph, $rainfall
                    );

                    $rec_stmt = $pdo->prepare("
                        INSERT INTO recommendations
                        (farmer_id, type, title, result, recommendation, details, confidence, status, created_at, published_at)
                        VALUES (?, 'crop', 'Crop Recommendation', ?, ?, ?, ?, 'published', NOW(), NOW())
                    ");

                    $rec_stmt->execute([
                        $farmer_id, $prediction, $prediction, $details, $confidence
                    ]);

                    $message = 'Crop prediction generated and published successfully: ' . $prediction;
                    $_POST = [];

                } catch (PDOException $e) {
                    $error = 'Prediction generated, but could not be saved to the database: ' . $e->getMessage();
                }
            }
        }
    }
}

/* =========================================================
   LOAD HISTORY
========================================================= */
try {
    $stmt = $pdo->query("
        SELECT
            cp.id, cp.prediction, cp.confidence, cp.nitrogen, cp.phosphorus,
            cp.potassium, cp.temperature, cp.humidity, cp.ph, cp.rainfall, cp.created_at,
            u.name AS farmer_name, u.email AS farmer_email
        FROM crop_predictions cp
        INNER JOIN users u ON u.id = cp.farmer_id
        ORDER BY cp.created_at DESC
        LIMIT 100
    ");
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $history = [];
}

admin_head('Crop Recommendation');
admin_top();
?>

<main class="main" style="padding: 32px;">
    <div class="content">

        <div class="page-header" style="margin-bottom: 24px;">
            <span class="eyebrow" style="font-size: 11px; font-weight: 800; color: #16a34a; letter-spacing: 1px; text-transform: uppercase;">ADMINISTRATION</span>
            <h1 style="font-size: 28px; font-weight: 800; color: #0f172a; margin: 4px 0;">🌱 Crop Recommendation</h1>
            <p style="color: #64748b;">Predict the most suitable crop using the trained AgriSmart Machine Learning model.</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert success" style="background:#dcfce7; color:#15803d; padding:14px; border-radius:8px; margin-bottom:20px; font-weight:600;">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert error" style="background:#fee2e2; color:#b91c1c; padding:14px; border-radius:8px; margin-bottom:20px; font-weight:600;">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <section class="card prediction-card" style="background: #ffffff; border-radius: 16px; padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.03); margin-bottom: 32px;">
            <h2 class="card-title" style="font-size: 20px; font-weight: 700; color: #1e293b; margin-bottom: 4px;">Generate Crop Prediction</h2>
            <p class="card-subtitle" style="color: #64748b; margin-bottom: 24px; font-size: 14px;">Enter soil and environmental conditions to predict the suitable crop.</p>

            <form method="post" autocomplete="off">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat( auto-fit, minmax(220px, 1fr) ); gap: 16px;">

                    <div class="form-group full" style="grid-column: 1 / -1;">
                        <label for="farmer_id" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Farmer</label>
                        <select id="farmer_id" name="farmer_id" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                            <option value="">Select Farmer</option>
                            <?php foreach ($farmers as $farmer): ?>
                                <option value="<?= (int)$farmer['id'] ?>" <?= ((int)($_POST['farmer_id'] ?? 0) === (int)$farmer['id']) ? 'selected' : '' ?>>
                                    <?= e($farmer['name']) ?> - <?= e($farmer['email']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="nitrogen" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Nitrogen (N)</label>
                        <input type="number" id="nitrogen" name="nitrogen" step="0.01" min="0" value="<?= e($_POST['nitrogen'] ?? '') ?>" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                    </div>

                    <div class="form-group">
                        <label for="phosphorus" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Phosphorus (P)</label>
                        <input type="number" id="phosphorus" name="phosphorus" step="0.01" min="0" value="<?= e($_POST['phosphorus'] ?? '') ?>" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                    </div>

                    <div class="form-group">
                        <label for="potassium" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Potassium (K)</label>
                        <input type="number" id="potassium" name="potassium" step="0.01" min="0" value="<?= e($_POST['potassium'] ?? '') ?>" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                    </div>

                    <div class="form-group">
                        <label for="temperature" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Temperature (°C)</label>
                        <input type="number" id="temperature" name="temperature" step="0.01" value="<?= e($_POST['temperature'] ?? '') ?>" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                    </div>

                    <div class="form-group">
                        <label for="humidity" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Humidity (%)</label>
                        <input type="number" id="humidity" name="humidity" step="0.01" min="0" max="100" value="<?= e($_POST['humidity'] ?? '') ?>" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                    </div>

                    <div class="form-group">
                        <label for="ph" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Soil pH</label>
                        <input type="number" id="ph" name="ph" step="0.01" min="0" max="14" value="<?= e($_POST['ph'] ?? '') ?>" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                    </div>

                    <div class="form-group">
                        <label for="rainfall" style="display:block; font-weight:600; font-size:13px; color:#334155; margin-bottom:6px;">Rainfall (mm)</label>
                        <input type="number" id="rainfall" name="rainfall" step="0.01" min="0" value="<?= e($_POST['rainfall'] ?? '') ?>" required style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; outline:none;">
                    </div>

                    <div class="form-actions full" style="grid-column: 1 / -1; margin-top: 8px;">
                        <button type="submit" class="btn btn-primary" style="background:#0b3c26; color:#ffffff; font-weight:700; padding:12px 24px; border:none; border-radius:8px; cursor:pointer;">🌱 Predict Crop</button>
                    </div>

                </div>
            </form>
        </section>

        <div class="section-heading" style="margin-bottom: 16px;">
            <h2 style="font-size: 20px; font-weight: 700; color: #1e293b;">Crop Prediction History</h2>
            <p style="color: #64748b; font-size: 14px;">Previous predictions generated by the ML model.</p>
        </div>

        <section class="card" style="background: #ffffff; border-radius: 16px; padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
            <div class="table-wrap" style="overflow-x: auto;">
                <table style="width:100%; border-collapse: collapse; font-size: 14px;">
                    <thead>
                        <tr style="border-bottom: 2px solid #f1f5f9; text-align: left;">
                            <th style="padding: 12px; color: #475569;">Farmer</th>
                            <th style="padding: 12px; color: #475569;">Predicted Crop</th>
                            <th style="padding: 12px; color: #475569;">Confidence</th>
                            <th style="padding: 12px; color: #475569;">Soil Values</th>
                            <th style="padding: 12px; color: #475569;">Environment</th>
                            <th style="padding: 12px; color: #475569;">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($history)): ?>
                        <tr><td colspan="6" style="padding: 24px; text-align: center; color: #94a3b8;">No crop predictions yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($history as $row): ?>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 12px;">
                                    <strong><?= e($row['farmer_name']) ?></strong>
                                    <div style="font-size:12px; color:#64748b;"><?= e($row['farmer_email']) ?></div>
                                </td>
                                <td style="padding: 12px;"><span style="font-weight:700; color:#15803d;"><?= e($row['prediction']) ?></span></td>
                                <td style="padding: 12px;"><?= $row['confidence'] !== null ? e(number_format($row['confidence'] * 100, 2)) . '%' : '—' ?></td>
                                <td style="padding: 12px;">N: <?= e($row['nitrogen']) ?><br>P: <?= e($row['phosphorus']) ?><br>K: <?= e($row['potassium']) ?><br>pH: <?= e($row['ph']) ?></td>
                                <td style="padding: 12px;"><?= e($row['temperature']) ?>°C<br><?= e($row['humidity']) ?>% RH<br><?= e($row['rainfall']) ?>mm</td>
                                <td style="padding: 12px; color: #64748b; font-size:13px;"><?= e($row['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    </div>
</main>

<?php admin_end(); ?>
<aside class="admin-sidebar">
    <!-- BRAND LOGO -->
    <div class="admin-brand">
        <div class="admin-brand-icon">🌱</div>
        <div class="admin-brand-text">AGRI <span>SMART</span></div>
    </div>

    <!-- SECTION LABEL -->
    <div class="admin-label">ADMINISTRATION</div>

    <!-- NAVIGATION MENU -->
    <nav class="admin-nav">
        <a href="dashboard.php" class="nav-item">
            <span class="ico">📊</span>
            <span>Dashboard</span>
        </a>
        <a href="farmers.php" class="nav-item">
            <span class="ico">👨‍🌾</span>
            <span>Farmers</span>
        </a>
        <a href="farms.php" class="nav-item">
            <span class="ico">🚜</span>
            <span>Farm Management</span>
        </a>
        <!-- ACTIVE ITEM: CROP RECOMMENDATION -->
        <a href="crop_predictions.php" class="nav-item active">
            <span class="ico">🌱</span>
            <span>Crop Recommendation</span>
        </a>
        <a href="fertilizer_predictions.php" class="nav-item">
            <span class="ico">🧪</span>
            <span>Fertilizer Recommendation</span>
        </a>
        <a href="diseases.php" class="nav-item">
            <span class="ico">🍃</span>
            <span>Disease Prediction</span>
        </a>
        <a href="market_prices.php" class="nav-item">
            <span class="ico">💰</span>
            <span>Market Prices</span>
        </a>
        <a href="recommendations.php" class="nav-item">
            <span class="ico">📜</span>
            <span>Recommendation History</span>
        </a>
        <a href="reports.php" class="nav-item">
            <span class="ico">📄</span>
            <span>Reports</span>
        </a>
        <a href="profile.php" class="nav-item">
            <span class="ico">⚙️</span>
            <span>Admin Profile</span>
        </a>

        <div class="sidebar-divider"></div>

        <a href="../logout.php" class="nav-item">
            <span class="ico">🚪</span>
            <span>Logout</span>
        </a>
    </nav>
</aside>