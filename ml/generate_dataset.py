"""Bangkitkan dataset sintetis untuk model rekomendasi lawan sparring BRINGIT.

Aplikasi baru berjalan sehingga riwayat undangan asli masih sangat sedikit. Dataset ini
mensimulasikan populasi tim dan ribuan undangan sparring. Setiap baris berisi fitur yang
SAMA PERSIS dengan yang dihitung backend (src/Support/MatchRecommender.php), dan label:
1 jika undangan diterima dan pertandingannya benar-benar berlangsung, 0 jika ditolak,
kedaluwarsa, atau dibatalkan.

Pola perilaku ditanam lewat fungsi peluang tersembunyi (termasuk efek non-linear dan
interaksi) lalu ditambah noise, sehingga model harus *belajar* polanya dari data.

Jalankan:  python ml/generate_dataset.py   ->  ml/data/synthetic.csv
"""
from pathlib import Path

import numpy as np
import pandas as pd

SEED = 42
N_TEAMS = 240
N_INVITES = 6000
CITIES = ["Bandung", "Jakarta", "Bekasi", "Bogor", "Depok", "Tangerang"]
CITY_P = [0.38, 0.22, 0.12, 0.1, 0.09, 0.09]
LEVELS = ["Pemula", "Menengah", "Mahir"]
LEVEL_ELO = {0: 940, 1: 1080, 2: 1230}
DAYS = 7  # Senin..Minggu
SLOTS = 4  # pagi, siang, sore, malam

FEATURES = [
    "elo_gap", "level_diff", "same_city", "schedule_overlap", "accept_rate",
    "cancel_rate", "violations", "activity", "played_before",
]


def make_teams(rng: np.random.Generator) -> pd.DataFrame:
    level = rng.choice(3, N_TEAMS, p=[0.4, 0.4, 0.2])
    elo = np.array([rng.normal(LEVEL_ELO[l], 70) for l in level]).round()
    # Hari bermain: kebanyakan tim bermain akhir pekan, sebagian juga malam hari kerja.
    days = np.zeros((N_TEAMS, DAYS), dtype=bool)
    slots = np.zeros((N_TEAMS, SLOTS), dtype=bool)
    for i in range(N_TEAMS):
        if rng.random() < 0.75:
            days[i, 5] = rng.random() < 0.85
            days[i, 6] = rng.random() < 0.7
        extra = rng.choice(5, rng.integers(0, 3), replace=False)
        days[i, extra] = True
        if not days[i].any():
            days[i, rng.integers(0, DAYS)] = True
        slots[i, rng.choice(SLOTS, rng.integers(1, 3), replace=False, p=[0.2, 0.05, 0.3, 0.45])] = True
    reliability = rng.beta(6, 2, N_TEAMS)  # sifat tersembunyi: seberapa bisa dipercaya
    eagerness = rng.beta(4, 3, N_TEAMS)    # sifat tersembunyi: seberapa sering mau bertanding
    received = rng.poisson(6 * eagerness + 1)
    accepted = rng.binomial(received, np.clip(0.25 + 0.6 * eagerness, 0, 1))
    matches = rng.poisson(8 * eagerness)
    cancelled = rng.binomial(matches, np.clip(0.35 * (1 - reliability), 0, 1))
    violations = np.minimum(rng.poisson(1.6 * (1 - reliability) ** 2), 5)
    recent = np.minimum(rng.binomial(matches, 0.5), 10)
    return pd.DataFrame({
        "city": rng.choice(CITIES, N_TEAMS, p=CITY_P), "level": level, "elo": elo,
        "days": list(days), "slots": list(slots), "reliability": reliability, "eagerness": eagerness,
        # Statistik yang terlihat oleh aplikasi (dengan smoothing seperti di backend).
        "accept_rate": (accepted + 1) / (received + 2),
        "cancel_rate": cancelled / (matches + 2),
        "violations": violations,
        "activity": recent / 10,
    })


def schedule_overlap(a, b) -> float:
    da, db = a["days"], b["days"]
    day_j = (da & db).sum() / max((da | db).sum(), 1)
    slot_hit = 1.0 if (a["slots"] & b["slots"]).any() else 0.3
    return round(float(day_j * slot_hit), 4)


def sigmoid(z):
    return 1 / (1 + np.exp(-z))


def main() -> None:
    rng = np.random.default_rng(SEED)
    teams = make_teams(rng)
    played = set()
    rows = []
    for _ in range(N_INVITES):
        s, c = rng.choice(N_TEAMS, 2, replace=False)
        S, C = teams.iloc[s], teams.iloc[c]
        # Pengirim biasanya mencari di kotanya sendiri (filter default di aplikasi).
        if S.city != C.city and rng.random() < 0.6:
            continue
        pair = (min(s, c), max(s, c))
        f = {
            "elo_gap": abs(S.elo - C.elo) / 100,
            "level_diff": abs(int(S.level) - int(C.level)),
            "same_city": int(S.city == C.city),
            "schedule_overlap": schedule_overlap(S, C),
            "accept_rate": round(C.accept_rate, 4),
            "cancel_rate": round(C.cancel_rate, 4),
            "violations": int(C.violations),
            "activity": C.activity,
            "played_before": int(pair in played),
        }
        # Fungsi peluang tersembunyi: efek ELO non-linear, interaksi jarak x jadwal,
        # sifat tersembunyi lawan ikut berpengaruh (tidak seluruhnya terlihat di fitur).
        z = (
            0.4
            - 0.55 * f["elo_gap"] ** 1.4
            - 0.6 * f["level_diff"]
            + 0.9 * f["same_city"]
            + 1.6 * f["schedule_overlap"] * (0.6 + 0.4 * f["same_city"])
            + 1.4 * (C.eagerness - 0.55)
            + 2.2 * (C.reliability - 0.75)
            - 0.35 * f["violations"]
            + 0.5 * f["activity"]
            + 0.45 * f["played_before"]
            + rng.normal(0, 0.6)
        )
        label = int(rng.random() < sigmoid(z))
        if label:
            played.add(pair)
        rows.append({**f, "label": label})
    df = pd.DataFrame(rows, columns=FEATURES + ["label"])
    df["elo_gap"] = df["elo_gap"].round(2)
    out = Path(__file__).parent / "data" / "synthetic.csv"
    out.parent.mkdir(exist_ok=True)
    df.to_csv(out, index=False)
    print(f"{len(df)} baris -> {out} (label positif {df.label.mean():.1%})")


if __name__ == "__main__":
    main()
