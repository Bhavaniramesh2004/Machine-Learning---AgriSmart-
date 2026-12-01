# Agrismart - Smart Agriculture Management System

A PHP + MySQL + Flask machine-learning project designed for XAMPP on Windows.

## Main modules

### Farmer
- Registration, login and logout
- Farmer dashboard
- Crop recommendation using Random Forest
- Fertilizer recommendation using the supplied trained model
- Plant disease detection using the supplied CNN model
- Prediction history
- Farm and soil records
- Weather and irrigation advisory
- Market prices
- Profit calculator
- Reports
- Profile management

### Admin
- Admin login
- Dashboard statistics
- Farmer management
- Farm management
- Crop prediction records
- Fertilizer prediction records
- Disease scan records
- Market price management
- Reports and analytics

## Windows + XAMPP setup

1. Copy the `AG_prj` folder into:

   `C:\xampp\htdocs\Agrismart`

2. Start **Apache** and **MySQL** in XAMPP.

3. Open phpMyAdmin and import:

   `C:\xampp\htdocs\Agrismart\database\agrisense.sql`

4. Start the ML service from PowerShell:

   ```powershell
   cd C:\xampp\htdocs\AG_prj\ml_engine
   .\start_server.bat
   ```

   Keep this terminal open while using the ML features.

5. Confirm the ML API is running:

   ```powershell
   Invoke-WebRequest -UseBasicParsing http://127.0.0.1:5000/health
   ```

   Expected response:

   `{"models":["crop","fertilizer","disease"],"status":"ok"}`

6. Open the website:

   `http://localhost/Agrismart/`

## Default admin account

- Email: `admin@agrismart.local`
- Password: `admin123`

Change the administrator credentials for a real deployment.

## ML API

The PHP application communicates with one Flask service:

- `GET /health`
- `POST /predict/crop`
- `POST /predict/fertilizer`
- `POST /predict/disease`

The crop model expects these exact fields:

- `N`
- `P`
- `K`
- `temperature`
- `humidity`
- `ph`
- `rainfall`

The fertilizer endpoint maps the PHP form values to the exact feature columns used by the supplied trained model.

The disease endpoint accepts a JPG or PNG leaf image and resizes it to 128 x 128 RGB before prediction.

## Important PHP settings

If predictions do not work, make sure these PHP extensions are enabled in XAMPP's `php.ini`:

- `pdo_mysql`
- `curl`
- `fileinfo`

Restart Apache after changing `php.ini`.

## Code formatting

All PHP, Python and CSS source files in this version are formatted across multiple lines for easier reading and editing. Markdown code fences are not included inside the executable source files.
