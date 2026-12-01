<?php

/*
|--------------------------------------------------------------------------
| AGRISMART - FARMER DASHBOARD
|--------------------------------------------------------------------------
| Dynamic farmer dashboard.
| Farmer information is taken from the logged-in user's database record.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/db.php';


/*
|--------------------------------------------------------------------------
| CHECK LOGIN
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {

    header('Location: ../login.php');
    exit;
}


/*
|--------------------------------------------------------------------------
| GET LOGGED-IN USER ID
|--------------------------------------------------------------------------
*/

$userId = (int) $_SESSION['user_id'];


/*
|--------------------------------------------------------------------------
| GET FARMER FROM USERS TABLE
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id,
        name,
        email,
        phone,
        role,
        created_at
    FROM users
    WHERE id = ?
      AND role = 'farmer'
    LIMIT 1
");

$stmt->execute([$userId]);

$farmer = $stmt->fetch(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| VERIFY FARMER
|--------------------------------------------------------------------------
*/

if (!$farmer) {

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    header('Location: ../login.php');
    exit;
}


/*
|--------------------------------------------------------------------------
| DYNAMIC FARMER INFORMATION
|--------------------------------------------------------------------------
*/

$userName  = $farmer['name'];
$userRole  = 'Farmer';
$userEmail = $farmer['email'];
$userPhone = $farmer['phone'];


/*
|--------------------------------------------------------------------------
| FARMER INITIAL
|--------------------------------------------------------------------------
*/

$userInitial = strtoupper(
    substr(
        trim($userName),
        0,
        1
    )
);


/*
|--------------------------------------------------------------------------
| DASHBOARD DATA
|--------------------------------------------------------------------------
*/

/*
 * Count farms belonging to this farmer.
 */
$farmCount = 0;

try {

    $farmStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM farms
        WHERE farmer_id = ?
    ");

    $farmStmt->execute([$userId]);

    $farmCount = (int) $farmStmt->fetchColumn();

} catch (Exception $e) {

    $farmCount = 0;
}


/*
 * Latest crop recommendation.
 */
$recommendedCrop = 'Not Available';

try {

    $cropStmt = $pdo->prepare("
        SELECT
            COALESCE(NULLIF(result, ''), recommendation) AS crop
        FROM recommendations
        WHERE farmer_id = ?
          AND type = 'crop'
          AND status = 'published'
        ORDER BY created_at DESC
        LIMIT 1
    ");

    $cropStmt->execute([$userId]);

    $crop = $cropStmt->fetchColumn();

    if ($crop) {
        $recommendedCrop = $crop;
    }

} catch (Exception $e) {

    $recommendedCrop = 'Not Available';
}


/*
 * Disease prediction count.
 */
$diseaseCount = 0;

try {

    $diseaseStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM disease_predictions
        WHERE farmer_id = ?
    ");

    $diseaseStmt->execute([$userId]);

    $diseaseCount = (int) $diseaseStmt->fetchColumn();

} catch (Exception $e) {

    $diseaseCount = 0;
}


/*
|--------------------------------------------------------------------------
| RECENT DISEASE SCANS
|--------------------------------------------------------------------------
*/

$recentScans = [];

try {

    $scanStmt = $pdo->prepare("
        SELECT
            id,
            disease_name,
            prediction,
            confidence,
            remedy,
            status,
            created_at
        FROM disease_predictions
        WHERE farmer_id = ?
        ORDER BY created_at DESC
        LIMIT 5
    ");

    $scanStmt->execute([$userId]);

    $recentScans = $scanStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {

    $recentScans = [];
}


/*
|--------------------------------------------------------------------------
| HELPER FOR DISEASE STATUS
|--------------------------------------------------------------------------
*/

function diseaseDisplayName($scan)
{
    if (!empty($scan['disease_name'])) {
        return $scan['disease_name'];
    }

    if (!empty($scan['prediction'])) {
        return $scan['prediction'];
    }

    return 'Unknown';
}


/*
|--------------------------------------------------------------------------
| DISEASE STATUS CLASS
|--------------------------------------------------------------------------
*/

function diseaseStatusClass($scan)
{
    $name = strtolower(
        diseaseDisplayName($scan)
    );

    if (
        strpos($name, 'healthy') !== false ||
        strpos($name, 'normal') !== false
    ) {
        return 'healthy';
    }

    return 'diseased';
}


/*
|--------------------------------------------------------------------------
| FORMAT CONFIDENCE
|--------------------------------------------------------------------------
*/

function formatConfidence($confidence)
{
    if ($confidence === null || $confidence === '') {
        return 'N/A';
    }

    $value = (float) $confidence;

    /*
     * ML confidence may be stored as:
     * 0.942
     * or
     * 94.2
     */

    if ($value <= 1) {
        $value = $value * 100;
    }

    return number_format($value, 1) . '%';
}


/*
|--------------------------------------------------------------------------
| FORMAT DATE
|--------------------------------------------------------------------------
*/

function formatScanDate($date)
{
    if (empty($date)) {
        return 'N/A';
    }

    return date(
        'd M Y',
        strtotime($date)
    );
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        AgriSmart - Farmer Dashboard
    </title>


    <!-- FARMER CSS -->

    <link
        rel="stylesheet"
        href="../assets/css/farmer-compact.css"
    >


    <style>

        /*
        ============================================================
        EXTRA DASHBOARD STYLES
        ============================================================
        */

        .farmer-dashboard-stats {

            display: grid;

            grid-template-columns:
                repeat(
                    auto-fit,
                    minmax(280px, 1fr)
                );

            gap: 20px;

            margin-bottom: 30px;
        }


        .farmer-stat-card {

            background: #ffffff;

            border: 1px solid var(--fm-line);

            border-radius: 18px;

            padding: 26px;

            box-shadow: var(--fm-shadow);

            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease;
        }


        .farmer-stat-card:hover {

            transform: translateY(-3px);

            box-shadow:
                0 18px 35px
                rgba(13,55,39,.11);
        }


        .farmer-stat-inner {

            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 20px;
        }


        .farmer-stat-label {

            font-size: 11px;

            color: var(--fm-muted);

            font-weight: 900;

            letter-spacing: 1px;

            text-transform: uppercase;
        }


        .farmer-stat-value {

            margin-top: 8px;

            font-size: 30px;

            font-weight: 900;

            color: var(--fm-text);
        }


        .farmer-stat-icon {

            width: 58px;

            height: 58px;

            border-radius: 16px;

            display: flex;

            align-items: center;

            justify-content: center;

            background: #eef7ee;

            font-size: 30px;

            flex-shrink: 0;
        }


        .crop-value {

            color: var(--fm-green-2);

            font-size: 25px;
        }


        .health-value {

            color: #15803d;

            font-size: 25px;
        }


        /*
        ============================================================
        EMPTY TABLE
        ============================================================
        */

        .empty-scan {

            text-align: center;

            padding: 45px 20px;

            color: var(--fm-muted);
        }


        .empty-scan-icon {

            font-size: 45px;

            margin-bottom: 10px;
        }


        /*
        ============================================================
        STATUS
        ============================================================
        */

        .scan-status {

            font-weight: 700;
        }


        .scan-status.healthy {

            color: #15803d;
        }


        .scan-status.diseased {

            color: #b91c1c;
        }


        /*
        ============================================================
        VIEW BUTTON
        ============================================================
        */

        .scan-action {

            display: inline-block;

            padding: 7px 14px;

            border-radius: 7px;

            background: #f1f5f1;

            color: var(--fm-text);

            text-decoration: none;

            font-size: 13px;

            font-weight: 700;

            transition: .2s ease;
        }


        .scan-action:hover {

            background: #e2ece4;
        }


        /*
        ============================================================
        MOBILE
        ============================================================
        */

        @media (max-width: 700px) {

            .farmer-dashboard-stats {

                grid-template-columns: 1fr;

            }

        }

    </style>

</head>


<body class="farmer-compact-portal">


<!-- ============================================================
     SIDEBAR
     ============================================================ -->

<aside
    class="farmer-module-sidebar"
    id="sidebar"
>


    <!-- BRAND -->

    <div class="farmer-module-brand">

        <div class="farmer-brand-icon">
            🌱
        </div>

        <div>

            <div class="farmer-brand-name">
                AGRI<span>SMART</span>
            </div>

            <div class="farmer-brand-role">
                Farmer Portal
            </div>

        </div>

    </div>


    <div class="farmer-module-label">
        Main Navigation
    </div>


    <!-- NAVIGATION -->

    <nav class="farmer-module-nav">


        <a
            href="dashboard.php"
            class="active"
        >

            <span class="farmer-module-icon">
                📊
            </span>

            <span>
                Dashboard
            </span>

        </a>


        <a href="crop_recommendation.php">

            <span class="farmer-module-icon">
                🌱
            </span>

            <span>
                Crop Recommendation
            </span>

        </a>


        <a href="disease_detection.php">

            <span class="farmer-module-icon">
                🔬
            </span>

            <span>
                Plant Disease
            </span>

        </a>


        <a href="fertilizer.php">

            <span class="farmer-module-icon">
                🧪
            </span>

            <span>
                Fertilizer Advisor
            </span>

        </a>


        <a href="weather_irrigation.php">

            <span class="farmer-module-icon">
                🌦️
            </span>

            <span>
                Weather & Irrigation
            </span>

        </a>


        <a href="market_prices.php">

            <span class="farmer-module-icon">
                📈
            </span>

            <span>
                Market & Profit
            </span>

        </a>

    </nav>


    <!-- LOGOUT -->

    <div class="farmer-module-logout">

        <a href="../logout.php">

            <span class="farmer-module-icon">
                🚪
            </span>

            <span>
                Logout
            </span>

        </a>

    </div>

</aside>


<!-- ============================================================
     MAIN CONTENT
     ============================================================ -->

<main class="farmer-module-main">


    <!-- ========================================================
         TOPBAR
         ======================================================== -->

    <header class="farmer-module-topbar">


        <div class="farmer-top-left">


            <button
                class="farmer-menu-toggle"
                onclick="toggleSidebar()"
                type="button"
            >
                ☰
            </button>


            <div>

                <span class="farmer-top-kicker">
                    AGRISMART MANAGEMENT
                </span>

                <strong>
                    Farmer Portal Dashboard
                </strong>

            </div>

        </div>


        <!-- USER -->

        <div class="farmer-top-user">


            <a
                href="notifications.php"
                class="farmer-notification"
                title="Notifications"
            >
                🔔
            </a>


            <!-- DYNAMIC INITIAL -->

            <div class="farmer-user-avatar">

                <?php
                echo htmlspecialchars($userInitial);
                ?>

            </div>


            <!-- DYNAMIC NAME -->

            <div class="farmer-user-name">

                <strong>

                    <?php
                    echo htmlspecialchars($userName);
                    ?>

                </strong>


                <small>

                    <?php
                    echo htmlspecialchars($userRole);
                    ?>

                </small>

            </div>

        </div>

    </header>


    <!-- ========================================================
         PAGE CONTENT
         ======================================================== -->

    <div class="farmer-module-content">


        <!-- PAGE HEADING -->

        <div class="page-heading">


            <span class="farmer-top-kicker">
                OVERVIEW
            </span>


            <h1>

                Welcome back,
                <?php
                echo htmlspecialchars($userName);
                ?>! 👋

            </h1>


            <p>

                Here is a quick summary of your farm operations,
                AI predictions, and current crop health.

            </p>

        </div>


        <!-- ====================================================
             STAT CARDS
             ==================================================== -->

        <div class="farmer-dashboard-stats">


            <!-- ACTIVE FARMS -->

            <div class="farmer-stat-card">

                <div class="farmer-stat-inner">

                    <div>

                        <span class="farmer-stat-label">
                            ACTIVE FARMS
                        </span>

                        <h2 class="farmer-stat-value">

                            <?php
                            echo $farmCount;
                            ?>

                            <span style="font-size:16px;">
                                Farms
                            </span>

                        </h2>

                    </div>


                    <div class="farmer-stat-icon">
                        🚜
                    </div>

                </div>

            </div>


            <!-- RECOMMENDED CROP -->

            <div class="farmer-stat-card">

                <div class="farmer-stat-inner">

                    <div>

                        <span class="farmer-stat-label">
                            RECOMMENDED CROP
                        </span>


                        <h2 class="farmer-stat-value crop-value">

                            <?php
                            echo htmlspecialchars(
                                $recommendedCrop
                            );
                            ?>

                        </h2>

                    </div>


                    <div class="farmer-stat-icon">
                        🌽
                    </div>

                </div>

            </div>


            <!-- DISEASE SCANS -->

            <div class="farmer-stat-card">

                <div class="farmer-stat-inner">

                    <div>

                        <span class="farmer-stat-label">
                            DISEASE SCANS
                        </span>


                        <h2 class="farmer-stat-value health-value">

                            <?php
                            echo $diseaseCount;
                            ?>

                            <span style="font-size:16px;">
                                Scans
                            </span>

                        </h2>

                    </div>


                    <div class="farmer-stat-icon">
                        🌿
                    </div>

                </div>

            </div>


        </div>


        <!-- ====================================================
             RECENT DISEASE SCANS
             ==================================================== -->

        <div
            class="table-card"
            style="padding:28px;"
        >


            <div class="section-title">

                <h2>
                    Recent Disease Scans
                </h2>


                <p style="margin:0; color:var(--fm-muted);">

                    Latest ML plant leaf analyses performed
                    on your crops.

                </p>

            </div>


            <div
                style="
                    overflow-x:auto;
                    margin-top:20px;
                "
            >


                <table>


                    <thead>

                        <tr>

                            <th>
                                Scan ID
                            </th>

                            <th>
                                Disease Status
                            </th>

                            <th>
                                Confidence
                            </th>

                            <th>
                                Date Scanned
                            </th>

                            <th>
                                Action
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php if (empty($recentScans)): ?>


                        <tr>

                            <td
                                colspan="5"
                                class="empty-scan"
                            >

                                <div class="empty-scan-icon">
                                    🔬
                                </div>

                                <strong>
                                    No disease scans yet
                                </strong>

                                <p style="margin-top:6px;">

                                    Upload a crop leaf image
                                    from the Plant Disease module.

                                </p>

                            </td>

                        </tr>


                    <?php else: ?>


                        <?php foreach ($recentScans as $scan): ?>


                            <?php
                            $statusClass =
                                diseaseStatusClass($scan);

                            $diseaseName =
                                diseaseDisplayName($scan);
                            ?>


                            <tr>


                                <td>

                                    <strong>

                                        #SCN-<?php
                                        echo str_pad(
                                            (int)$scan['id'],
                                            4,
                                            '0',
                                            STR_PAD_LEFT
                                        );
                                        ?>

                                    </strong>

                                </td>


                                <td>

                                    <span
                                        class="
                                            scan-status
                                            <?php
                                            echo $statusClass;
                                            ?>
                                        "
                                    >

                                        <?php
                                        echo htmlspecialchars(
                                            $diseaseName
                                        );
                                        ?>

                                    </span>

                                </td>


                                <td>

                                    <?php
                                    echo formatConfidence(
                                        $scan['confidence']
                                    );
                                    ?>

                                </td>


                                <td>

                                    <?php
                                    echo formatScanDate(
                                        $scan['created_at']
                                    );
                                    ?>

                                </td>


                                <td>

                                    <a
                                        href="disease_detection.php"
                                        class="scan-action"
                                    >

                                        View Details

                                    </a>

                                </td>


                            </tr>


                        <?php endforeach; ?>


                    <?php endif; ?>


                    </tbody>

                </table>

            </div>

        </div>


    </div>

</main>


<!-- ============================================================
     SIDEBAR SCRIPT
     ============================================================ -->

<script>

function toggleSidebar() {

    const sidebar =
        document.getElementById('sidebar');

    sidebar.classList.toggle('open');

}

</script>


</body>

</html>