<?php
require 'config/db.php';

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($name === '' || $email === '' || $password === '') {
            $err = 'Please fill in all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Please enter a valid email address.';
        } elseif (strlen($password) < 6) {
            $err = 'Password must contain at least 6 characters.';
        } else {
            $s = $pdo->prepare(
                "INSERT INTO users (name, email, password, role, phone)
                 VALUES (?, ?, SHA2(?, 256), 'farmer', ?)"
            );

            $s->execute([$name, $email, $password, $phone]);

            header('Location: login.php');
            exit;
        }
    } catch (Exception $e) {
        $err = 'Email may already exist.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | AgriSmart</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            font-family: Arial, Helvetica, sans-serif;
            overflow-x: hidden;
            background: #071f16;
        }

        .register-page {
            position: relative;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px 20px;
            overflow: hidden;
        }

        .register-video {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            z-index: 0;
        }

        .video-overlay {
    position: fixed;
    inset: 0;
    background:
        rgba(255, 255, 255, 0.12);
    z-index: 1;
}

        .register-wrapper {
            position: relative;
            z-index: 2;
            width: min(1080px, 100%);
            min-height: 650px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: rgba(255, 255, 255, .97);
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 30px 80px rgba(0, 0, 0, .35);
        }

        .register-info {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 65px;
            color: #fff;
            background:
                linear-gradient(145deg, rgba(5, 65, 43, .96), rgba(8, 92, 59, .90));
        }

        .logo {
            width: 68px;
            height: 68px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 20px;
            background: rgba(169, 232, 92, .16);
            border: 1px solid rgba(255, 255, 255, .20);
            font-size: 34px;
            margin-bottom: 28px;
        }

        .register-info h1 {
            font-size: 46px;
            line-height: 1.05;
            letter-spacing: -1.5px;
            margin-bottom: 18px;
        }

        .register-info h1 span {
            color: #a9e85c;
        }

        .register-info p {
            max-width: 420px;
            color: rgba(255,255,255,.82);
            font-size: 17px;
            line-height: 1.7;
        }

        .feature-list {
            list-style: none;
            margin-top: 35px;
        }

        .feature-list li {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 15px 0;
            font-size: 15px;
            color: rgba(255,255,255,.92);
        }

        .feature-list span {
            width: 27px;
            height: 27px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #a9e85c;
            color: #073d2d;
            font-weight: 700;
        }

        .register-form-area {
            padding: 55px 60px;
            display: flex;
            align-items: center;
        }

        .register-form-box {
            width: 100%;
        }

        .form-heading {
            margin-bottom: 28px;
        }

        .form-heading h2 {
            color: #10251c;
            font-size: 32px;
            margin-bottom: 8px;
        }

        .form-heading p {
            color: #687a71;
            font-size: 14px;
        }

        .alert {
            padding: 13px 15px;
            margin-bottom: 20px;
            border-radius: 10px;
            background: #fff0f0;
            border: 1px solid #ffcaca;
            color: #a52323;
            font-size: 14px;
        }

        .form {
            display: grid;
            gap: 17px;
        }

        .field {
            display: grid;
            gap: 8px;
        }

        .field label {
            color: #20372d;
            font-size: 14px;
            font-weight: 700;
        }

        .field input {
            width: 100%;
            height: 50px;
            padding: 0 15px;
            border: 1px solid #d9e4de;
            border-radius: 11px;
            outline: none;
            background: #f9fbfa;
            color: #10251c;
            font-size: 15px;
            transition: .2s ease;
        }

        .field input:focus {
            border-color: #4f9b70;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(79,155,112,.10);
        }

        .btn {
            width: 100%;
            height: 52px;
            margin-top: 5px;
            border: 0;
            border-radius: 11px;
            background: #073d2d;
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s ease;
        }

        .btn:hover {
            background: #0a5a40;
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(7,61,45,.18);
        }

        .login-link {
            text-align: center;
            margin-top: 22px;
            color: #687a71;
            font-size: 14px;
        }

        .login-link a {
            color: #0a6748;
            font-weight: 700;
            text-decoration: none;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 850px) {
            .register-wrapper {
                grid-template-columns: 1fr;
                max-width: 570px;
            }

            .register-info {
                padding: 40px;
                min-height: 300px;
            }

            .register-info h1 {
                font-size: 36px;
            }

            .feature-list {
                display: none;
            }

            .register-form-area {
                padding: 40px;
            }
        }

        @media (max-width: 520px) {
            .register-page {
                padding: 15px;
            }

            .register-wrapper {
                border-radius: 20px;
            }

            .register-info,
            .register-form-area {
                padding: 30px 24px;
            }

            .register-info h1 {
                font-size: 31px;
            }

            .form-heading h2 {
                font-size: 27px;
            }
        }
    </style>
</head>

<body>

<div class="register-page">

    <!--
        Put your agriculture background video here:
        C:\xampp\htdocs\AG_prj\assets\videos\background.mp4
    -->
    <video class="register-video" autoplay muted loop playsinline>
        <source src="assets/video/loginvd.mp4" type="video/mp4">
    </video>

    <div class="video-overlay"></div>

    <div class="register-wrapper">

        <section class="register-info">
            <div class="logo">🌾</div>

            <h1>Join <span>AgriSmart</span></h1>

            <p>
                Create your farmer account and access smart agriculture
                recommendations, farm information, disease prediction,
                reports and other useful farming services.
            </p>

            <ul class="feature-list">
                <li><span>✓</span> Smart agriculture assistance</li>
                <li><span>✓</span> Crop and fertilizer recommendations</li>
                <li><span>✓</span> Plant disease prediction</li>
                <li><span>✓</span> Farm management and reports</li>
            </ul>
        </section>

        <section class="register-form-area">
            <div class="register-form-box">

                <div class="form-heading">
                    <h2>Create Account</h2>
                    <p>Register as a farmer to continue to AgriSmart.</p>
                </div>

                <?php if ($err): ?>
                    <div class="alert"><?= e($err) ?></div>
                <?php endif; ?>

                <form method="post" class="form">

                    <div class="field">
                        <label for="name">Full Name</label>
                        <input
                            id="name"
                            type="text"
                            name="name"
                            placeholder="Enter your full name"
                            value="<?= e($_POST['name'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="email">Email Address</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            placeholder="Enter your email"
                            value="<?= e($_POST['email'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="phone">Phone Number</label>
                        <input
                            id="phone"
                            type="tel"
                            name="phone"
                            placeholder="Enter your phone number"
                            value="<?= e($_POST['phone'] ?? '') ?>"
                        >
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            placeholder="Create a password"
                            minlength="6"
                            required
                        >
                    </div>

                    <button type="submit" class="btn">
                        Create Farmer Account
                    </button>

                </form>

                <p class="login-link">
                    Already have an account?
                    <a href="login.php">Back to Login</a>
                </p>

            </div>
        </section>

    </div>
</div>

</body>
</html>
