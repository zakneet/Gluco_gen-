"""
GlucoGen synthetic data generator.

Assumptions (all data produced here is SIMULATED and has no clinical meaning):
  * Reference sequences are random 600 bp strings produced with a fixed seed. They are NOT the
    real genomic sequences of the genes; they only give the application something to align against.
  * Each gene carries one "mapped" position that stands in for a documented variant (rsID). The
    nucleotide letters follow the alleles reported in dbSNP, but the position inside the synthetic
    reference is arbitrary.
  * Genotypes are drawn with a Binomial(2, p) model using rough illustrative allele frequencies.
  * A hidden latent score combines age, BMI and genotypes with HAND PICKED weights. These weights are
    invented for the simulation and are not published effect sizes. Metabolic measurements are noisy
    functions of that latent score, and the experimental label is a tertile of the latent score plus
    noise. The label is a scenario class for model training, never a diagnosis.
  * Everything is reproducible: the same seed always gives the same dataset.
"""
from __future__ import annotations

import csv
import json
import os
from datetime import date, datetime, timedelta

import numpy as np

HERE = os.path.dirname(os.path.abspath(__file__))
DATASET_DIR = os.path.join(HERE, "dataset")
REFERENCE_SEED = 2024
SEQ_LENGTH = 600

# feature_key, gene, rsid, mapped position (1 based), ref, alt, illustrative alt frequency, simulated weight
VARIANTS = [
    ("tcf7l2_rs7903146", "TCF7L2", "rs7903146", 301, "C", "T", 0.30, 0.32),
    ("pparg_rs1801282", "PPARG", "rs1801282", 288, "C", "G", 0.12, -0.18),
    ("kcnj11_rs5219", "KCNJ11", "rs5219", 312, "C", "T", 0.35, 0.14),
    ("slc30a8_rs13266634", "SLC30A8", "rs13266634", 295, "C", "T", 0.30, -0.12),
]
GENES = [v[1] for v in VARIANTS]

FEATURES = [
    "age", "sex_male", "bmi", "hba1c", "glucose_mgdl", "systolic",
    "tcf7l2_rs7903146", "pparg_rs1801282", "kcnj11_rs5219", "slc30a8_rs13266634", "n_other_variants",
]
CLASSES = {
    "profil_a": "Profil métabolique simulé A (signal faible)",
    "profil_b": "Profil métabolique simulé B (signal intermédiaire)",
    "profil_c": "Profil métabolique simulé C (signal élevé)",
}

FIRST_F = ["Amira", "Salma", "Nour", "Ines", "Yasmine", "Leila", "Sarra", "Rania", "Mariem", "Hiba", "Camille", "Lina", "Emna", "Dorra"]
FIRST_M = ["Youssef", "Adam", "Mehdi", "Karim", "Omar", "Anis", "Walid", "Hamza", "Rayen", "Lucas", "Bilel", "Skander", "Aziz", "Firas"]
LAST = ["Ben Salah", "Trabelsi", "Gharbi", "Jaziri", "Mansour", "Bouzid", "Hammami", "Chaabane", "Riahi", "Ayari", "Dupont",
        "Khelifi", "Sassi", "Mejri", "Ferchichi", "Brahmi", "Zouari", "Belhadj"]


def reference_sequences() -> dict:
    rng = np.random.default_rng(REFERENCE_SEED)
    refs = {}
    for key, gene, rsid, pos, ref, alt, _f, _w in VARIANTS:
        # GC content around 48 percent for a natural looking string
        seq = rng.choice(list("ACGT"), size=SEQ_LENGTH, p=[0.26, 0.24, 0.24, 0.26])
        seq[pos - 1] = ref
        refs[gene] = "".join(seq)
    return refs


def _latent(age, bmi, sex_male, genotypes, rng):
    z = 0.045 * (age - 50) + 0.13 * (bmi - 27) + 0.10 * sex_male
    for v, g in zip(VARIANTS, genotypes):
        z += v[7] * g  # simulated weight, not a published effect size
    return z + rng.normal(0, 0.55)


def _metabolic(z, rng):
    hba1c = float(np.clip(5.3 + 0.55 * z + rng.normal(0, 0.35), 4.3, 12.5))
    glucose = float(np.clip(94 + 17 * z + rng.normal(0, 11), 65, 320))
    return round(hba1c, 1), round(glucose, 1)


def _label(z, rng):
    score = z + rng.normal(0, 0.25)
    if score < -0.35:
        return "profil_a"
    if score < 0.55:
        return "profil_b"
    return "profil_c"


def _profile(rng, force_no_variant=False):
    age = int(rng.integers(22, 79))
    sex_male = int(rng.random() < 0.5)
    bmi = float(np.clip(rng.normal(27.2, 4.8), 17.5, 45))
    if force_no_variant:
        genotypes = [0, 0, 0, 0]
        n_other = 0
    else:
        genotypes = [int(rng.binomial(2, v[6])) for v in VARIANTS]
        n_other = int(rng.poisson(1.2))
    z = _latent(age, bmi, sex_male, genotypes, rng)
    hba1c, glucose = _metabolic(z, rng)
    systolic = int(np.clip(rng.normal(118 + 0.35 * (age - 40) + 0.6 * (bmi - 25), 11), 92, 185))
    return {
        "age": age, "sex_male": sex_male, "bmi": round(bmi, 1), "hba1c": hba1c, "glucose_mgdl": glucose,
        "systolic": systolic, **{v[0]: g for v, g in zip(VARIANTS, genotypes)}, "n_other_variants": n_other,
        "label": _label(z, rng), "_z": z,
    }


def generate_training(seed: int, rows: int) -> tuple[str, dict]:
    rng = np.random.default_rng(seed)
    os.makedirs(DATASET_DIR, exist_ok=True)
    path = os.path.join(DATASET_DIR, "synthetic_training.csv")
    counts = {k: 0 for k in CLASSES}
    with open(path, "w", newline="", encoding="utf-8") as fh:
        w = csv.writer(fh)
        w.writerow(["synthetic_id"] + FEATURES + ["label"])
        for i in range(rows):
            p = _profile(rng, force_no_variant=rng.random() < 0.08)
            counts[p["label"]] += 1
            w.writerow([f"SYN-{seed}-{i:05d}"] + [p[f] for f in FEATURES] + [p["label"]])
    meta = {"seed": seed, "rows": rows, "class_distribution": counts, "generated_at": datetime.now().isoformat(timespec="seconds")}
    with open(os.path.join(DATASET_DIR, "dataset_meta.json"), "w", encoding="utf-8") as fh:
        json.dump(meta, fh, ensure_ascii=False, indent=2)
    return path, meta


def _mutate(rng, base: str, avoid: int) -> tuple[str, int, str, str]:
    while True:
        pos = int(rng.integers(20, SEQ_LENGTH - 20))
        if abs(pos - avoid) > 5:
            break
    ref = base[pos - 1]
    alt = str(rng.choice([n for n in "ACGT" if n != ref]))
    return alt, pos, ref, alt


def generate_app_bundle(seed: int, n_patients: int) -> dict:
    """Patients shown inside the application. Drawn from a different RNG stream than the
    training rows (seed + 7919) so the model is not evaluated on the people it was trained on."""
    rng = np.random.default_rng(seed + 7919)
    refs = reference_sequences()
    today = date.today()
    patients = []
    for i in range(n_patients):
        p = _profile(rng, force_no_variant=(i % 6 == 5))
        sex = "M" if p["sex_male"] else "F"
        first = str(rng.choice(FIRST_M if sex == "M" else FIRST_F))
        last = str(rng.choice(LAST))
        birth = today - timedelta(days=int(p["age"] * 365.25 + rng.integers(0, 300)))
        height = round(float(rng.normal(176 if sex == "M" else 163, 6)), 0)
        weight = round(p["bmi"] * (height / 100) ** 2, 1)

        # 8 measurements over roughly 6 months with a slow drift around the baseline
        measures = []
        drift = float(rng.normal(0, 0.05))
        for k in range(8):
            when = datetime.combine(today - timedelta(days=int(175 - k * 24 + rng.integers(-3, 3))), datetime.min.time()) + timedelta(hours=int(rng.integers(7, 10)))
            measures.append({
                "measured_at": when.strftime("%Y-%m-%d %H:%M:00"),
                "glucose_mgdl": round(float(np.clip(p["glucose_mgdl"] + rng.normal(0, 9) + drift * k * 10, 65, 320)), 1),
                "hba1c": round(float(np.clip(p["hba1c"] + rng.normal(0, 0.15) + drift * k, 4.3, 12.5)), 1) if k % 2 == 1 or k == 7 else None,
                "weight_kg": round(weight + float(rng.normal(0, 0.8)), 1),
                "height_cm": height,
                "systolic": int(p["systolic"] + rng.normal(0, 5)),
                "diastolic": int(np.clip(p["systolic"] * 0.62 + rng.normal(0, 4), 55, 110)),
            })
        # make the most recent visit exactly reflect the profile used for the label
        measures[-1].update({"glucose_mgdl": p["glucose_mgdl"], "hba1c": p["hba1c"], "systolic": p["systolic"]})

        sequences = []
        for v in VARIANTS:
            key, gene, rsid, pos, ref, alt, _f, _w = v
            seq = list(refs[gene])
            variants = []
            g = p[key]
            if g > 0:
                seq[pos - 1] = alt
                variants.append({"position": pos, "ref": ref, "alt": alt, "zygosity": "homozygote" if g == 2 else "heterozygote",
                                 "feature_key": key, "annotation": f"Allèle {alt} simulé à la position associée à {rsid} (illustration)"})
            sequences.append({"gene": gene, "sequence": seq, "variants": variants})
        # spread the unannotated synthetic SNVs over the gene sequences
        for _ in range(p["n_other_variants"]):
            s = sequences[int(rng.integers(0, len(sequences)))]
            mapped = VARIANTS[GENES.index(s["gene"])][3]
            _a, pos, ref, alt = _mutate(rng, "".join(s["sequence"]), mapped)
            if any(x["position"] == pos for x in s["variants"]):
                continue
            s["sequence"][pos - 1] = alt
            s["variants"].append({"position": pos, "ref": ref, "alt": alt, "zygosity": "non_determine", "feature_key": None,
                                  "annotation": "Variation synthétique sans annotation connue"})
        for s in sequences:
            s["sequence"] = "".join(s["sequence"])

        scenario = "sans_variant_simule" if all(p[v[0]] == 0 for v in VARIANTS) and p["n_other_variants"] == 0 else "variants_simules"
        patients.append({
            "index": i, "first_name": first, "last_name": last, "sex": sex, "birth_date": birth.isoformat(),
            "scenario": scenario, "label": p["label"], "label_text": CLASSES[p["label"]],
            "features": {f: p[f] for f in FEATURES}, "measurements": measures, "sequences": sequences,
        })
    return {
        "seed": seed, "generated_at": datetime.now().isoformat(timespec="seconds"),
        "reference_seed": REFERENCE_SEED,
        "references": [{"gene": g, "sequence": s, "length": len(s)} for g, s in refs.items()],
        "mapped_variants": [{"feature_key": v[0], "gene": v[1], "rsid": v[2], "position": v[3], "ref": v[4], "alt": v[5]} for v in VARIANTS],
        "patients": patients,
    }


if __name__ == "__main__":
    import argparse

    ap = argparse.ArgumentParser(description="Génère le jeu de données synthétique GlucoGen")
    ap.add_argument("--seed", type=int, default=42)
    ap.add_argument("--rows", type=int, default=3000)
    ap.add_argument("--patients", type=int, default=24)
    ap.add_argument("--bundle", default=os.path.join(DATASET_DIR, "app_bundle.json"))
    a = ap.parse_args()
    path, meta = generate_training(a.seed, a.rows)
    bundle = generate_app_bundle(a.seed, a.patients)
    bundle["training"] = meta
    with open(a.bundle, "w", encoding="utf-8") as fh:
        json.dump(bundle, fh, ensure_ascii=False)
    print(json.dumps({"training_csv": path, "bundle": a.bundle, **meta}, ensure_ascii=False))
