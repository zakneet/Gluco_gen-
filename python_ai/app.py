"""
GlucoGen AI service (Flask). Listens on 127.0.0.1 only and requires the shared token
(header X-AI-Token) on every endpoint except /health.

Outputs are experimental: the model is trained on synthetic data and is not a diagnostic tool.
"""
from __future__ import annotations

import json
import os
import sys
import threading
from datetime import datetime

import joblib
import numpy as np
import pandas as pd
from flask import Flask, jsonify, request

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, "training"))

from generator import CLASSES, FEATURES, generate_app_bundle, generate_training  # noqa: E402
from train import META_PATH, MODEL_PATH, train  # noqa: E402

TOKEN = os.environ.get("GLUCOGEN_AI_TOKEN", "glucogen-local-dev-token")
LIMITATIONS = [
    "Modèle expérimental entraîné exclusivement sur des données synthétiques générées par GlucoGen.",
    "La classification décrit un scénario de simulation et ne constitue pas un diagnostic médical.",
    "Les contributions SHAP décrivent le comportement du modèle, pas une causalité biologique.",
    "Les variants sont simulés : leur présence dans une séquence synthétique n'a aucune valeur clinique.",
    "Toute interprétation relève exclusivement du médecin.",
]
FEATURE_BOUNDS = {
    "age": (0, 120), "sex_male": (0, 1), "bmi": (10, 80), "hba1c": (3, 20), "glucose_mgdl": (30, 700), "systolic": (60, 260),
    "tcf7l2_rs7903146": (0, 2), "pparg_rs1801282": (0, 2), "kcnj11_rs5219": (0, 2), "slc30a8_rs13266634": (0, 2), "n_other_variants": (0, 500),
}

app = Flask(__name__)
_lock = threading.Lock()
_state = {"model": None, "meta": None, "explainer": None}


def load_model() -> bool:
    if not os.path.exists(MODEL_PATH) or not os.path.exists(META_PATH):
        _state.update(model=None, meta=None, explainer=None)
        return False
    model = joblib.load(MODEL_PATH)
    with open(META_PATH, encoding="utf-8") as fh:
        meta = json.load(fh)
    explainer = None
    try:
        import shap  # noqa: WPS433

        explainer = shap.TreeExplainer(model)
    except Exception as exc:  # pragma: no cover, environment dependent
        app.logger.warning("SHAP indisponible, repli sur l'importance du modèle: %s", exc)
    _state.update(model=model, meta=meta, explainer=explainer)
    return True


@app.before_request
def check_token():
    if request.path == "/health":
        return None
    if request.headers.get("X-AI-Token", "") != TOKEN:
        return jsonify({"ok": False, "error": "Jeton invalide"}), 401
    return None


@app.get("/health")
def health():
    return jsonify({"ok": True, "service": "glucogen-ai", "model_loaded": _state["model"] is not None,
                    "time": datetime.now().isoformat(timespec="seconds")})


@app.get("/model")
def model_info():
    if _state["meta"] is None:
        return jsonify({"ok": False, "error": "Aucun modèle entraîné"}), 404
    return jsonify({"ok": True, "model": _state["meta"], "shap_available": _state["explainer"] is not None})


def _validate(payload: dict):
    feats = payload.get("features")
    if not isinstance(feats, dict):
        return None, "Le champ features est requis."
    missing = [f for f in FEATURES if f not in feats or feats[f] is None]
    if missing:
        return None, "Variables manquantes : " + ", ".join(missing)
    row = {}
    for f in FEATURES:
        try:
            val = float(feats[f])
        except (TypeError, ValueError):
            return None, f"Valeur non numérique pour {f}"
        lo, hi = FEATURE_BOUNDS[f]
        if not (lo <= val <= hi) or np.isnan(val):
            return None, f"Valeur hors limites pour {f}"
        row[f] = val
    return row, None


def _shap_for(X: pd.DataFrame, class_index: int):
    explainer = _state["explainer"]
    if explainer is None:
        return None
    values = explainer.shap_values(X)
    if isinstance(values, list):  # older SHAP: list per class
        arr = np.asarray(values[class_index])[0]
    else:
        arr = np.asarray(values)
        arr = arr[0, :, class_index] if arr.ndim == 3 else arr[0]
    base = explainer.expected_value
    base = float(np.asarray(base).reshape(-1)[class_index]) if np.ndim(base) else float(base)
    return arr, base


@app.post("/predict")
def predict():
    if _state["model"] is None:
        return jsonify({"ok": False, "error": "Modèle non disponible. Lancez l'entraînement."}), 503
    row, err = _validate(request.get_json(silent=True) or {})
    if err:
        return jsonify({"ok": False, "error": err}), 422
    model, meta = _state["model"], _state["meta"]
    X = pd.DataFrame([row], columns=FEATURES)
    with _lock:
        proba = model.predict_proba(X)[0]
        classes = [str(c) for c in model.classes_]
        idx = int(np.argmax(proba))
        shap_res = _shap_for(X, idx)
    if shap_res is not None:
        contrib, base = shap_res
        method = "shap"
        contributions = [{"feature": f, "value": row[f], "contribution": round(float(c), 5)} for f, c in zip(FEATURES, contrib)]
    else:
        base = None
        method = "importance_modele"
        imp = meta["feature_importance_model"]
        contributions = [{"feature": f, "value": row[f], "contribution": imp[f]} for f in FEATURES]
    contributions.sort(key=lambda c: abs(c["contribution"]), reverse=True)
    return jsonify({
        "ok": True,
        "prediction": classes[idx],
        "label": CLASSES.get(classes[idx], classes[idx]),
        "probability": round(float(proba[idx]), 4),
        "probabilities": {c: round(float(p), 4) for c, p in zip(classes, proba)},
        "explanation": {"method": method, "base_value": base, "target_class": classes[idx], "contributions": contributions},
        "global_importance": {"model": meta["feature_importance_model"], "permutation": meta["permutation_importance"]},
        "model": {"name": meta["name"], "version": meta["version"], "algorithm": meta["algorithm"]},
        "features_used": FEATURES,
        "limitations": LIMITATIONS,
        "dataset_status": "Données synthétiques (seed %s, %s lignes)" % (meta["dataset"].get("seed"), meta["dataset"]["rows"]),
        "analysed_at": datetime.now().isoformat(timespec="seconds"),
    })


@app.post("/train")
def retrain():
    with _lock:
        meta = train()
        load_model()
    return jsonify({"ok": True, "model": meta})


@app.post("/dataset/generate")
def dataset_generate():
    body = request.get_json(silent=True) or {}
    try:
        seed = int(body.get("seed", 42))
        n_patients = int(body.get("patients", 24))
        rows = int(body.get("rows", 3000))
    except (TypeError, ValueError):
        return jsonify({"ok": False, "error": "Paramètres invalides"}), 422
    if not (0 <= seed <= 10_000_000 and 4 <= n_patients <= 200 and 500 <= rows <= 50_000):
        return jsonify({"ok": False, "error": "Paramètres hors limites"}), 422
    with _lock:
        _path, meta = generate_training(seed, rows)
        bundle = generate_app_bundle(seed, n_patients)
    bundle["training"] = meta
    return jsonify({"ok": True, "bundle": bundle})


if __name__ == "__main__":
    if not load_model():
        app.logger.warning("Aucun modèle trouvé. Utilisez /train ou python training/train.py")
    port = int(os.environ.get("GLUCOGEN_AI_PORT", "5055"))
    app.run(host="127.0.0.1", port=port, debug=False)
