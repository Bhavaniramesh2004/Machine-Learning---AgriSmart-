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
   FERTILIZER PREDICTION
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $farmer_id = (int)($_POST['farmer_id'] ?? 0);

    $soil_type       = trim($_POST['soil_type'] ?? '');
    $crop_type       = trim($_POST['crop_type'] ?? '');
    $growth_stage    = trim($_POST['growth_stage'] ?? '');
    $season          = trim($_POST['season'] ?? '');
    $irrigation_type = trim($_POST['irrigation_type'] ?? '');
    $previous_crop   = trim($_POST['previous_crop'] ?? '');
    $region          = trim($_POST['region'] ?? '');

    $soil_ph                 = trim($_POST['soil_ph'] ?? '');
    $soil_moisture           = trim($_POST['soil_moisture'] ?? '');
    $organic_carbon          = trim($_POST['organic_carbon'] ?? '');
    $electrical_conductivity = trim($_POST['electrical_conductivity'] ?? '');

    $nitrogen_level   = trim($_POST['nitrogen_level'] ?? '');
    $phosphorus_level = trim($_POST['phosphorus_level'] ?? '');
    $potassium_level  = trim($_POST['potassium_level'] ?? '');

    $temperature = trim($_POST['temperature'] ?? '');
    $humidity    = trim($_POST['humidity'] ?? '');
    $rainfall    = trim($_POST['rainfall'] ?? '');

    $fertilizer_used_last_season = isset($_POST['fertilizer_used_last_season']) ? 1 : 0;
    $yield_last_season           = trim($_POST['yield_last_season'] ?? '');

    /* VALIDATION */
    if ($farmer_id <= 0) {
        $error = 'Please select a farmer.';
    } elseif (
        $soil_type === '' || $crop_type === '' || $growth_stage === '' ||
        $season === '' || $irrigation_type === '' || $previous_crop === '' || $region === ''
    ) {
        $error = 'Please complete all category fields.';
    } elseif (
        $soil_ph === '' || $soil_moisture === '' || $organic_carbon === '' ||
        $electrical_conductivity === '' || $nitrogen_level === '' ||
        $phosphorus_level === '' || $potassium_level === '' ||
        $temperature === '' || $humidity === '' || $rainfall === '' || $yield_last_season === ''
    ) {
        $error = 'Please enter all fertilizer prediction values.';
    } elseif (
        !is_numeric($soil_ph) || !is_numeric($soil_moisture) ||
        !is_numeric($organic_carbon) || !is_numeric($electrical_conductivity) ||
        !is_numeric($nitrogen_level) || !is_numeric($phosphorus_level) ||
        !is_numeric($potassium_level) || !is_numeric($temperature) ||
        !is_numeric($humidity) || !is_numeric($rainfall) || !is_numeric($yield_last_season)
    ) {
        $error = 'Please enter valid numeric values.';
    } elseif ((float)$humidity < 0 || (float)$humidity > 100) {
        $error = 'Humidity must be between 0 and 100.';
    }

    /* CALL FERTILIZER ML API */
    if ($error === '') {

        $payload = [
            'soil_ph'                     => (float)$soil_ph,
            'soil_moisture'               => (float)$soil_moisture,
            'organic_carbon'              => (float)$organic_carbon,
            'electrical_conductivity'     => (float)$electrical_conductivity,
            'nitrogen_level'              => (float)$nitrogen_level,
            'phosphorus_level'            => (float)$phosphorus_level,
            'potassium_level'             => (float)$potassium_level,
            'temperature'                 => (float)$temperature,
            'humidity'                    => (float)$humidity,
            'rainfall'                    => (float)$rainfall,
            'fertilizer_used_last_season' => $fertilizer_used_last_season,
            'yield_last_season'           => (float)$yield_last_season,
            'soil_type'                   => $soil_type,
            'crop_type'                   => $crop_type,
            'growth_stage'                => $growth_stage,
            'season'                      => $season,
            'irrigation_type'             => $irrigation_type,
            'previous_crop'               => $previous_crop,
            'region'                      => $region
        ];

        $ch = curl_init('http://127.0.0.1:5000/predict/fertilizer');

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
                $error = 'Fertilizer prediction failed. ' . (is_array($result) && isset($result['error']) ? $result['error'] : 'ML server error.');
            } elseif (!is_array($result) || !isset($result['prediction'])) {
                $error = 'Invalid response received from fertilizer ML service.';
            } else {
                $prediction = (string)$result['prediction'];
                $confidence = isset($result['confidence']) ? (float)$result['confidence'] : null;

                $details = sprintf(
                    "Soil: %s, Crop: %s, Stage: %s, Season: %s, NPK: %s-%s-%s",
                    $soil_type, $crop_type, $growth_stage, $season, $nitrogen_level, $phosphorus_level, $potassium_level
                );

                /* SAVE TO FERTILIZER_PREDICTIONS */
                try {
                    $insert = $pdo->prepare("
                        INSERT INTO fertilizer_predictions
                        (
                            farmer_id, prediction, confidence, details, soil_type, crop_type,
                            growth_stage, season, irrigation_type, previous_crop, region,
                            soil_ph, soil_moisture, organic_carbon, electrical_conductivity,
                            nitrogen_level, phosphorus_level, potassium_level, temperature,
                            humidity, rainfall, fertilizer_used_last_season, yield_last_season, created_at
                        )
                        VALUES
                        (
                            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
                        )
                    ");

                    $insert->execute([
                        $farmer_id, $prediction, $confidence, $details, $soil_type, $crop_type,
                        $growth_stage, $season, $irrigation_type, $previous_crop, $region,
                        $soil_ph, $soil_moisture, $organic_carbon, $electrical_conductivity,
                        $nitrogen_level, $phosphorus_level, $potassium_level, $temperature,
                        $humidity, $rainfall, $fertilizer_used_last_season, $yield_last_season
                    ]);

                    /* AUTO-PUBLISH TO RECOMMENDATIONS TABLE FOR FARMER VIEW */
                    $rec_stmt = $pdo->prepare("
                        INSERT INTO recommendations
                        (farmer_id, type, title, result, recommendation, details, confidence, status, created_at, published_at)
                        VALUES (?, 'fertilizer', 'Fertilizer Recommendation', ?, ?, ?, ?, 'published', NOW(), NOW())
                    ");

                    $rec_stmt->execute([
                        $farmer_id, $prediction, $prediction, $details, $confidence
                    ]);

                    $message = 'Fertilizer prediction generated successfully: ' . $prediction;
                    $_POST = [];

                } catch (PDOException $e) {
                    $error = 'Prediction generated, but could not be saved to database: ' . $e->getMessage();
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
            fp.id, fp.prediction, fp.confidence, fp.details, fp.soil_type, fp.crop_type,
            fp.growth_stage, fp.season, fp.nitrogen_level, fp.phosphorus_level, fp.potassium_level,
            fp.created_at, u.name AS farmer_name, u.email AS farmer_email
        FROM fertilizer_predictions fp
        INNER JOIN users u ON u.id = fp.farmer_id
        ORDER BY fp.created_at DESC
        LIMIT 100
    ");
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $history = [];
}

admin_head('Fertilizer Prediction');
admin_top();
?>

<main class="main">
    <div class="content">

        <div class="page-header">
            <span class="eyebrow">Machine Learning</span>
            <h1>🧪 Fertilizer Prediction</h1>
            <p>Predict the suitable fertilizer using soil, crop and environmental conditions.</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert success"><?= e($message) ?></div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <section class="card prediction-card">
            <div class="card-icon">🧪</div>
            <h2 class="card-title">Generate Fertilizer Prediction</h2>
            <p class="card-subtitle">Enter the soil, crop, weather and farming information.</p>

            <form method="post">
                <div class="form-grid">

                    <div class="form-group full">
                        <label for="farmer_id">Farmer</label>
                        <select id="farmer_id" name="farmer_id" required>
                            <option value="">Select Farmer</option>
                            <?php foreach ($farmers as $farmer): ?>
                                <option value="<?= (int)$farmer['id'] ?>" <?= ((int)($_POST['farmer_id'] ?? 0) === (int)$farmer['id']) ? 'selected' : '' ?>>
                                    <?= e($farmer['name']) ?> - <?= e($farmer['email']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Soil Type</label>
                        <select name="soil_type" required>
                            <option value="">Select Soil Type</option>
                            <?php foreach (['Loamy','Clay','Sandy','Silty','Peaty','Chalky'] as $value): ?>
                                <option value="<?= e($value) ?>" <?= (($_POST['soil_type'] ?? '') === $value) ? 'selected' : '' ?>><?= e($value) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Crop Type</label>
                        <input type="text" name="crop_type" placeholder="Example: Rice" value="<?= e($_POST['crop_type'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Growth Stage</label>
                        <select name="growth_stage" required>
                            <option value="">Select Growth Stage</option>
                            <?php foreach (['Sowing','Vegetative','Flowering','Harvesting'] as $value): ?>
                                <option value="<?= e($value) ?>" <?= (($_POST['growth_stage'] ?? '') === $value) ? 'selected' : '' ?>><?= e($value) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Season</label>
                        <select name="season" required>
                            <option value="">Select Season</option>
                            <?php foreach (['Kharif','Rabi','Summer','Winter'] as $value): ?>
                                <option value="<?= e($value) ?>" <?= (($_POST['season'] ?? '') === $value) ? 'selected' : '' ?>><?= e($value) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Irrigation Type</label>
                        <select name="irrigation_type" required>
                            <option value="">Select Irrigation</option>
                            <?php foreach (['Rainfed','Drip','Sprinkler','Canal'] as $value): ?>
                                <option value="<?= e($value) ?>" <?= (($_POST['irrigation_type'] ?? '') === $value) ? 'selected' : '' ?>><?= e($value) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Previous Crop</label>
                        <input type="text" name="previous_crop" placeholder="Example: Rice" value="<?= e($_POST['previous_crop'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Region</label>
                        <input type="text" name="region" placeholder="Example: South" value="<?= e($_POST['region'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Soil pH</label>
                        <input type="number" name="soil_ph" step="0.01" value="<?= e($_POST['soil_ph'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Soil Moisture</label>
                        <input type="number" name="soil_moisture" step="0.01" value="<?= e($_POST['soil_moisture'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Organic Carbon</label>
                        <input type="number" name="organic_carbon" step="0.01" value="<?= e($_POST['organic_carbon'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Electrical Conductivity</label>
                        <input type="number" name="electrical_conductivity" step="0.01" value="<?= e($_POST['electrical_conductivity'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Nitrogen Level</label>
                        <input type="number" name="nitrogen_level" step="0.01" value="<?= e($_POST['nitrogen_level'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Phosphorus Level</label>
                        <input type="number" name="phosphorus_level" step="0.01" value="<?= e($_POST['phosphorus_level'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Potassium Level</label>
                        <input type="number" name="potassium_level" step="0.01" value="<?= e($_POST['potassium_level'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Temperature (°C)</label>
                        <input type="number" name="temperature" step="0.01" value="<?= e($_POST['temperature'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Humidity (%)</label>
                        <input type="number" name="humidity" step="0.01" min="0" max="100" value="<?= e($_POST['humidity'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Rainfall (mm)</label>
                        <input type="number" name="rainfall" step="0.01" value="<?= e($_POST['rainfall'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="fertilizer_used_last_season" value="1" <?= isset($_POST['fertilizer_used_last_season']) ? 'checked' : '' ?>>
                            Fertilizer Used Last Season
                        </label>
                    </div>

                    <div class="form-group">
                        <label>Yield Last Season</label>
                        <input type="number" name="yield_last_season" step="0.01" value="<?= e($_POST['yield_last_season'] ?? '') ?>" required>
                    </div>

                    <div class="form-actions full">
                        <button type="submit" class="btn btn-primary">🧪 Predict Fertilizer</button>
                    </div>

                </div>
            </form>
        </section>

        <div class="section-heading">
            <h2>Fertilizer Prediction History</h2>
            <p>Previous fertilizer predictions generated by the ML model.</p>
        </div>

        <section class="card">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Farmer</th>
                            <th>Fertilizer</th>
                            <th>Crop</th>
                            <th>Soil</th>
                            <th>NPK</th>
                            <th>Confidence</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($history)): ?>
                        <tr><td colspan="7" class="empty-state">No fertilizer predictions yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td>
                                    <strong><?= e($row['farmer_name']) ?></strong>
                                    <div class="muted"><?= e($row['farmer_email']) ?></div>
                                </td>
                                <td><span class="result"><?= e($row['prediction']) ?></span></td>
                                <td><?= e($row['crop_type']) ?></td>
                                <td><?= e($row['soil_type']) ?></td>
                                <td>N: <?= e($row['nitrogen_level']) ?><br>P: <?= e($row['phosphorus_level']) ?><br>K: <?= e($row['potassium_level']) ?></td>
                                <td><?= $row['confidence'] !== null ? e(number_format($row['confidence'] * 100, 2)) . '%' : '—' ?></td>
                                <td><?= e($row['created_at']) ?></td>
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
        <a href="settings.php" class="nav-item">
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
