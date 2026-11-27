"""
Training pipeline for the GlucoGen experimental classifier.

Random Forest is the main model, a scaled Logistic Regression is trained as a baseline.
Metrics are computed on a held out stratified split of the SYNTHETIC dataset. They describe how well
the model recovers the simulation rules, not any clinical performance.
"""
from __future__ import annotations

import json
import os
import sys
from datetime import datetime

import joblib
import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.inspection import permutation_importance
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, confusion_matrix, precision_recall_fscore_support
from sklearn.model_selection import train_test_split
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, HERE)
from generator import CLASSES, DATASET_DIR, FEATURES  # noqa: E402

MODEL_DIR = os.path.join(HERE, "models")
MODEL_PATH = os.path.join(MODEL_DIR, "glucogen_rf.joblib")
META_PATH = os.path.join(MODEL_DIR, "model_meta.json")


def _metrics(y_true, y_pred, labels):
    p, r, f, _ = precision_recall_fscore_support(y_true, y_pred, labels=labels, average="macro", zero_division=0)
    pc, rc, fc, sc = precision_recall_fscore_support(y_true, y_pred, labels=labels, average=None, zero_division=0)
    return {
        "accuracy": round(float(accuracy_score(y_true, y_pred)), 4),
        "precision_macro": round(float(p), 4),
        "recall_macro": round(float(r), 4),
        "f1_macro": round(float(f), 4),
        "per_class": {lab: {"precision": round(float(a), 4), "recall": round(float(b), 4), "f1": round(float(c), 4), "support": int(d)}
                      for lab, a, b, c, d in zip(labels, pc, rc, fc, sc)},
        "confusion_matrix": confusion_matrix(y_true, y_pred, labels=labels).tolist(),
    }


def train(random_state: int = 7) -> dict:
    csv_path = os.path.join(DATASET_DIR, "synthetic_training.csv")
    if not os.path.exists(csv_path):
        raise FileNotFoundError("Jeu de données absent. Générez d'abord le dataset synthétique.")
    df = pd.read_csv(csv_path)
    X = df[FEATURES].astype(float)
    y = df["label"].astype(str)
    labels = sorted(CLASSES.keys())

    X_train, X_test, y_train, y_test = train_test_split(X, y, test_size=0.25, stratify=y, random_state=random_state)

    rf = RandomForestClassifier(n_estimators=300, max_depth=9, min_samples_leaf=4, class_weight="balanced",
                                random_state=random_state, n_jobs=-1)
    rf.fit(X_train, y_train)
    rf_pred = rf.predict(X_test)

    lr = make_pipeline(StandardScaler(), LogisticRegression(max_iter=2000))
    lr.fit(X_train, y_train)
    lr_pred = lr.predict(X_test)

    perm = permutation_importance(rf, X_test, y_test, n_repeats=8, random_state=random_state, n_jobs=-1)
    version = "rf-" + datetime.now().strftime("%Y%m%d-%H%M%S")
    meta = {
        "name": "GlucoGen Random Forest expérimental",
        "version": version,
        "algorithm": "RandomForestClassifier (scikit-learn), 300 arbres, profondeur max 9",
        "baseline": "LogisticRegression avec standardisation",
        "trained_at": datetime.now().isoformat(timespec="seconds"),
        "features": FEATURES,
        "classes": {k: CLASSES[k] for k in labels},
        "class_order": [str(c) for c in rf.classes_],
        "dataset": {"rows": int(len(df)), "train_rows": int(len(X_train)), "test_rows": int(len(X_test)), "path": "dataset/synthetic_training.csv"},
        "split": "Stratifié 75 / 25, random_state=%d" % random_state,
        "metrics": _metrics(y_test, rf_pred, labels),
        "baseline_metrics": _metrics(y_test, lr_pred, labels),
        "feature_importance_model": {f: round(float(v), 5) for f, v in zip(FEATURES, rf.feature_importances_)},
        "permutation_importance": {f: round(float(v), 5) for f, v in zip(FEATURES, perm.importances_mean)},
        "disclaimer": "Métriques calculées sur données synthétiques. Aucune validation clinique.",
    }
    ds_meta = os.path.join(DATASET_DIR, "dataset_meta.json")
    if os.path.exists(ds_meta):
        with open(ds_meta, encoding="utf-8") as fh:
            meta["dataset"]["seed"] = json.load(fh).get("seed")

    os.makedirs(MODEL_DIR, exist_ok=True)
    joblib.dump(rf, MODEL_PATH)
    with open(META_PATH, "w", encoding="utf-8") as fh:
        json.dump(meta, fh, ensure_ascii=False, indent=2)
    return meta


if __name__ == "__main__":
    m = train()
    print(json.dumps({"version": m["version"], "rf": {k: m["metrics"][k] for k in ("accuracy", "f1_macro")},
                      "baseline": {k: m["baseline_metrics"][k] for k in ("accuracy", "f1_macro")}}, ensure_ascii=False))
