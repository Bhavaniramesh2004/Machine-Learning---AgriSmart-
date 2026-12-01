from pathlib import Path
import json
import re

import joblib
import numpy as np
import pandas as pd
import tensorflow as tf

from flask import Flask, jsonify, request
from PIL import Image


# =============================================================================
# BASIC CONFIGURATION
# =============================================================================

ROOT = Path(__file__).resolve().parent

app = Flask(__name__)


# =============================================================================
# LOAD TRAINED MODELS
# =============================================================================

# -----------------------------------------------------------------------------
# Crop model
# -----------------------------------------------------------------------------

crop_model = joblib.load(
    ROOT / "crop" / "crop_model.pkl"
)

crop_encoder = joblib.load(
    ROOT / "crop" / "crop_encoder.pkl"
)


# -----------------------------------------------------------------------------
# Fertilizer model
# -----------------------------------------------------------------------------

fertilizer_model = joblib.load(
    ROOT / "fertilizer" / "fertilizer_model.pkl"
)

fertilizer_encoder = joblib.load(
    ROOT / "fertilizer" / "fertilizer_encoder.pkl"
)


# -----------------------------------------------------------------------------
# Disease model
# -----------------------------------------------------------------------------

disease_model = tf.keras.models.load_model(
    ROOT / "disease" / "disease_model.keras"
)


classes = json.loads(
    (
        ROOT / "disease" / "class_names.json"
    ).read_text(encoding="utf-8")
)


# =============================================================================
# MODEL FEATURES
# =============================================================================

CROP_FEATURES = [
    "N",
    "P",
    "K",
    "temperature",
    "humidity",
    "ph",
    "rainfall",
]


# Get exact feature names from the trained fertilizer model.
if hasattr(fertilizer_model, "feature_names_in_"):

    FERTILIZER_FEATURES = list(
        fertilizer_model.feature_names_in_
    )

else:

    FERTILIZER_FEATURES = []


# =============================================================================
# HELPER FUNCTIONS
# =============================================================================

def clean_key(value):
    """
    Convert a field name to a comparison-friendly format.

    Example:
        Soil_pH       -> soilph
        soil_ph       -> soilph
        Soil Moisture -> soilmoisture
    """

    return re.sub(
        r"[^a-z0-9]",
        "",
        str(value).lower()
    )


def get_input_data():
    """
    Read input from either:

    1. application/x-www-form-urlencoded
    2. multipart/form-data
    3. application/json

    This fixes the previous problem where Flask received JSON
    but the code only checked request.form.
    """

    data = {}

    # -------------------------------------------------------------------------
    # JSON request
    # -------------------------------------------------------------------------

    if request.is_json:

        json_data = request.get_json(
            silent=True
        )

        if isinstance(json_data, dict):

            data.update(json_data)


    # -------------------------------------------------------------------------
    # Form request
    # -------------------------------------------------------------------------

    for key in request.form.keys():

        data[key] = request.form.get(key)


    return data


def find_value(data, aliases, default=None):
    """
    Find a value using multiple possible field names.

    This makes the Flask API compatible with slightly different
    PHP field names.
    """

    normalized = {
        clean_key(k): v
        for k, v in data.items()
    }

    for alias in aliases:

        key = clean_key(alias)

        if key in normalized:

            value = normalized[key]

            if value is not None and str(value).strip() != "":
                return value

    return default


def number(data, aliases, required=True, default=None):
    """
    Read a numeric value safely.
    """

    value = find_value(
        data,
        aliases,
        default=default
    )

    if value is None:

        if required:

            raise ValueError(
                f"Missing value for {aliases[0]}."
            )

        return 0.0

    if isinstance(value, str):

        value = value.strip()

        if value == "":

            if required:

                raise ValueError(
                    f"Missing value for {aliases[0]}."
                )

            return 0.0


    try:

        return float(value)

    except (TypeError, ValueError):

        raise ValueError(
            f"Invalid numeric value for {aliases[0]}."
        )


def binary_value(data, aliases, default=0):
    """
    Convert Yes/No values to 1/0.

    Accepted:

        Yes
        No
        true
        false
        1
        0
        on
        off
    """

    value = find_value(
        data,
        aliases,
        default=default
    )

    if value is None:
        return default

    text = str(value).strip().lower()

    if text in [
        "yes",
        "y",
        "true",
        "1",
        "on"
    ]:
        return 1

    if text in [
        "no",
        "n",
        "false",
        "0",
        "off"
    ]:
        return 0

    try:
        return int(float(text))

    except Exception:

        return default


def text_value(data, aliases, default=""):
    """
    Read text input safely.
    """

    value = find_value(
        data,
        aliases,
        default=default
    )

    if value is None:
        return default

    return str(value).strip()


def bad(message):
    """
    Return a consistent JSON error response.
    """

    return jsonify(
        error=str(message)
    ), 400


# =============================================================================
# HEALTH / HOME
# =============================================================================

@app.get("/")
def home():

    return jsonify(

        service="AgriSmart ML API",

        status="ok",

        endpoints=[
            "/health",
            "/predict/crop",
            "/predict/fertilizer",
            "/predict/disease"
        ]
    )


@app.get("/health")
def health():

    return jsonify(

        status="ok",

        models=[
            "crop",
            "fertilizer",
            "disease"
        ],

        crop_features=CROP_FEATURES,

        fertilizer_features=FERTILIZER_FEATURES
    )


# =============================================================================
# CROP RECOMMENDATION
# =============================================================================

@app.post("/predict/crop")
def predict_crop():

    try:

        data = get_input_data()


        # ---------------------------------------------------------------------
        # Read crop inputs
        # ---------------------------------------------------------------------

        N = number(
            data,
            [
                "N",
                "n",
                "nitrogen",
                "nitrogen_level"
            ]
        )

        P = number(
            data,
            [
                "P",
                "p",
                "phosphorus",
                "phosphorus_level"
            ]
        )

        K = number(
            data,
            [
                "K",
                "k",
                "potassium",
                "potassium_level"
            ]
        )

        temperature = number(
            data,
            [
                "temperature",
                "Temperature",
                "temp"
            ]
        )

        humidity = number(
            data,
            [
                "humidity",
                "Humidity"
            ]
        )

        ph = number(
            data,
            [
                "ph",
                "pH",
                "soil_ph",
                "Soil_pH"
            ]
        )

        rainfall = number(
            data,
            [
                "rainfall",
                "Rainfall"
            ]
        )


        # ---------------------------------------------------------------------
        # Build DataFrame
        # ---------------------------------------------------------------------

        crop_input = pd.DataFrame(
            [[
                N,
                P,
                K,
                temperature,
                humidity,
                ph,
                rainfall
            ]],
            columns=CROP_FEATURES
        )


        # ---------------------------------------------------------------------
        # Predict
        # ---------------------------------------------------------------------

        encoded = crop_model.predict(
            crop_input
        )[0]


        prediction = crop_encoder.inverse_transform(
            [int(encoded)]
        )[0]


        # ---------------------------------------------------------------------
        # Confidence
        # ---------------------------------------------------------------------

        confidence = None

        if hasattr(
            crop_model,
            "predict_proba"
        ):

            probabilities = crop_model.predict_proba(
                crop_input
            )[0]

            confidence = float(
                np.max(probabilities)
            )


        return jsonify(

            prediction=str(prediction),

            confidence=confidence
        )


    except Exception as exc:

        return bad(exc)


# =============================================================================
# FERTILIZER INPUT BUILDER
# =============================================================================

def fertilizer_row(data):
    """
    Build the exact feature row required by the trained fertilizer model.

    The model may contain:

        numeric columns

        +
        
        one-hot encoded categorical columns
    """

    if not FERTILIZER_FEATURES:

        raise ValueError(
            "Fertilizer model does not contain feature_names_in_."
        )


    # -------------------------------------------------------------------------
    # Read categorical values
    # -------------------------------------------------------------------------

    soil_type = text_value(
        data,
        [
            "soil_type",
            "Soil_Type"
        ],
        "Loamy"
    )

    crop_type = text_value(
        data,
        [
            "crop_type",
            "Crop_Type"
        ],
        "Rice"
    )

    growth_stage = text_value(
        data,
        [
            "growth_stage",
            "crop_growth_stage",
            "Crop_Growth_Stage"
        ],
        "Sowing"
    )

    season = text_value(
        data,
        [
            "season",
            "Season"
        ],
        "Kharif"
    )

    irrigation_type = text_value(
        data,
        [
            "irrigation_type",
            "Irrigation_Type"
        ],
        "Rainfed"
    )

    previous_crop = text_value(
        data,
        [
            "previous_crop",
            "Previous_Crop"
        ],
        "Rice"
    )

    region = text_value(
        data,
        [
            "region",
            "Region"
        ],
        "South"
    )


    # -------------------------------------------------------------------------
    # Create empty row
    # -------------------------------------------------------------------------

    row = {
        feature: 0
        for feature in FERTILIZER_FEATURES
    }


    # -------------------------------------------------------------------------
    # Numeric feature aliases
    # -------------------------------------------------------------------------

    numeric_values = {

        "soil_ph": number(
            data,
            [
                "soil_ph",
                "Soil_pH",
                "soilph",
                "ph"
            ]
        ),

        "soil_moisture": number(
            data,
            [
                "soil_moisture",
                "Soil_Moisture",
                "soilmoisture"
            ]
        ),

        "organic_carbon": number(
            data,
            [
                "organic_carbon",
                "Organic_Carbon",
                "organiccarbon"
            ]
        ),

        "electrical_conductivity": number(
            data,
            [
                "electrical_conductivity",
                "Electrical_Conductivity",
                "ec"
            ]
        ),

        "nitrogen_level": number(
            data,
            [
                "nitrogen_level",
                "Nitrogen_Level",
                "nitrogen",
                "N"
            ]
        ),

        "phosphorus_level": number(
            data,
            [
                "phosphorus_level",
                "Phosphorus_Level",
                "phosphorus",
                "P"
            ]
        ),

        "potassium_level": number(
            data,
            [
                "potassium_level",
                "Potassium_Level",
                "potassium",
                "K"
            ]
        ),

        "temperature": number(
            data,
            [
                "temperature",
                "Temperature",
                "temp"
            ]
        ),

        "humidity": number(
            data,
            [
                "humidity",
                "Humidity"
            ]
        ),

        "rainfall": number(
            data,
            [
                "rainfall",
                "Rainfall"
            ]
        ),

        "fertilizer_used_last_season": binary_value(
            data,
            [
                "fertilizer_used_last_season",
                "Fertilizer_Used_Last_Season",
                "fertilizer_used"
            ],
            default=0
        ),

        "yield_last_season": number(
            data,
            [
                "yield_last_season",
                "Yield_Last_Season",
                "previous_yield",
                "last_season_yield"
            ],
            required=False,
            default=0
        )
    }


    # -------------------------------------------------------------------------
    # Put numeric values into exact trained columns
    # -------------------------------------------------------------------------

    aliases_by_value = {

        "soil_ph": [
            "soilph"
        ],

        "soil_moisture": [
            "soilmoisture"
        ],

        "organic_carbon": [
            "organiccarbon"
        ],

        "electrical_conductivity": [
            "electricalconductivity"
        ],

        "nitrogen_level": [
            "nitrogenlevel"
        ],

        "phosphorus_level": [
            "phosphoruslevel"
        ],

        "potassium_level": [
            "potassiumlevel"
        ],

        "temperature": [
            "temperature"
        ],

        "humidity": [
            "humidity"
        ],

        "rainfall": [
            "rainfall"
        ],

        "fertilizer_used_last_season": [
            "fertilizerusedlastseason"
        ],

        "yield_last_season": [
            "yieldlastseason"
        ]
    }


    for value_name, aliases in aliases_by_value.items():

        value = numeric_values[value_name]

        found = False

        for feature in FERTILIZER_FEATURES:

            if clean_key(feature) in aliases:

                row[feature] = value

                found = True

                break

        if not found:

            # Try direct normalized comparison
            target = aliases[0]

            for feature in FERTILIZER_FEATURES:

                if clean_key(feature) == target:

                    row[feature] = value

                    break


    # -------------------------------------------------------------------------
    # Categorical one-hot columns
    # -------------------------------------------------------------------------

    categories = {

        "soil_type": soil_type,

        "crop_type": crop_type,

        "growth_stage": growth_stage,

        "season": season,

        "irrigation_type": irrigation_type,

        "previous_crop": previous_crop,

        "region": region
    }


    # -------------------------------------------------------------------------
    # Set categorical one-hot values
    #
    # Example:
    #
    # Soil_Type_Loamy = 1
    #
    # Crop_Type_Rice = 1
    # -------------------------------------------------------------------------

    prefixes = {

        "soil_type": [
            "soiltype"
        ],

        "crop_type": [
            "croptype"
        ],

        "growth_stage": [
            "cropgrowthstage",
            "growthstage"
        ],

        "season": [
            "season"
        ],

        "irrigation_type": [
            "irrigationtype"
        ],

        "previous_crop": [
            "previouscrop"
        ],

        "region": [
            "region"
        ]
    }


    for category_name, category_value in categories.items():

        category_value_clean = clean_key(
            category_value
        )

        possible_prefixes = prefixes[
            category_name
        ]


        for feature in FERTILIZER_FEATURES:

            feature_clean = clean_key(
                feature
            )


            for prefix in possible_prefixes:

                if not feature_clean.startswith(prefix):

                    continue


                suffix = feature_clean[
                    len(prefix):
                ]


                if suffix == category_value_clean:

                    row[feature] = 1


    # -------------------------------------------------------------------------
    # Create DataFrame with EXACT model columns
    # -------------------------------------------------------------------------

    fertilizer_input = pd.DataFrame(
        [[
            row[feature]
            for feature in FERTILIZER_FEATURES
        ]],
        columns=FERTILIZER_FEATURES
    )


    return fertilizer_input


# =============================================================================
# FERTILIZER RECOMMENDATION
# =============================================================================

@app.post("/predict/fertilizer")
def predict_fertilizer():

    try:

        data = get_input_data()


        fertilizer_input = fertilizer_row(
            data
        )


        # ---------------------------------------------------------------------
        # Prediction
        # ---------------------------------------------------------------------

        encoded = fertilizer_model.predict(
            fertilizer_input
        )[0]


        prediction = fertilizer_encoder.inverse_transform(
            [int(encoded)]
        )[0]


        # ---------------------------------------------------------------------
        # Confidence
        # ---------------------------------------------------------------------

        confidence = None

        if hasattr(
            fertilizer_model,
            "predict_proba"
        ):

            probabilities = (
                fertilizer_model.predict_proba(
                    fertilizer_input
                )[0]
            )

            confidence = float(
                np.max(probabilities)
            )


        return jsonify(

            prediction=str(prediction),

            confidence=confidence
        )


    except Exception as exc:

        return bad(exc)


# =============================================================================
# DISEASE PREDICTION
# =============================================================================

@app.post("/predict/disease")
def predict_disease():

    # -------------------------------------------------------------------------
    # Check image
    # -------------------------------------------------------------------------

    if "image" not in request.files:

        return bad(
            "Leaf image is required."
        )


    try:

        uploaded_file = request.files["image"]


        if uploaded_file.filename == "":

            return bad(
                "Please select a leaf image."
            )


        # ---------------------------------------------------------------------
        # Read and resize image
        # ---------------------------------------------------------------------

        image = (
            Image
            .open(uploaded_file.stream)
            .convert("RGB")
            .resize((128, 128))
        )


        # ---------------------------------------------------------------------
        # Convert image to NumPy
        # ---------------------------------------------------------------------

        array = np.asarray(
            image,
            dtype=np.float32
        ) / 255.0


        input_array = np.expand_dims(
            array,
            axis=0
        )


        # ---------------------------------------------------------------------
        # Disease prediction
        # ---------------------------------------------------------------------

        scores = disease_model.predict(
            input_array,
            verbose=0
        )[0]


        index = int(
            np.argmax(scores)
        )


        if index < len(classes):

            label = classes[index]

        else:

            label = f"Class {index}"


        confidence = float(
            scores[index]
        )


        # ---------------------------------------------------------------------
        # Remedy
        # ---------------------------------------------------------------------

        healthy = (
            "healthy"
            in label.lower()
        )


        if healthy:

            remedy = (
                "Plant appears healthy. "
                "Continue regular monitoring and "
                "balanced crop management."
            )

        else:

            remedy = (
                "Isolate or remove severely affected leaves "
                "and consult a local agricultural officer "
                "for an approved treatment. "
                "Avoid applying chemicals without a "
                "confirmed diagnosis."
            )


        return jsonify(

            prediction=str(label),

            confidence=confidence,

            remedy=remedy
        )


    except Exception as exc:

        return bad(exc)


# =============================================================================
# ERROR HANDLERS
# =============================================================================

@app.errorhandler(404)
def not_found(error):

    return jsonify(
        error="Endpoint not found."
    ), 404


@app.errorhandler(405)
def method_not_allowed(error):

    return jsonify(
        error="HTTP method not allowed."
    ), 405


@app.errorhandler(500)
def internal_error(error):

    return jsonify(
        error="Internal ML service error."
    ), 500


# =============================================================================
# START FLASK SERVER
# =============================================================================

if __name__ == "__main__":

    print("=" * 70)
    print("AGRISMART ML SERVICE")
    print("=" * 70)

    print(
        "Crop model loaded:",
        type(crop_model).__name__
    )

    print(
        "Fertilizer model loaded:",
        type(fertilizer_model).__name__
    )

    print(
        "Disease model loaded:",
        type(disease_model).__name__
    )

    print(
        "Fertilizer features:",
        len(FERTILIZER_FEATURES)
    )

    print(
        "Disease classes:",
        len(classes)
    )

    print("=" * 70)
    print(
        "ML API running at http://127.0.0.1:5000"
    )
    print("=" * 70)


    app.run(
        host="127.0.0.1",
        port=5000,
        debug=False
    )