"""Menyusun ml/train.ipynb dari sel-sel di bawah (agar notebook mudah ditinjau di git).

    python ml/build_notebook.py
    python -m jupyter nbconvert --to notebook --execute --inplace ml/train.ipynb
"""
from pathlib import Path

import nbformat as nbf

md, code = nbf.v4.new_markdown_cell, nbf.v4.new_code_cell
cells = [
    md("""# BRINGIT — Model AI Rekomendasi Lawan Sparring

Notebook ini melatih model *machine learning* yang memperkirakan **peluang sebuah undangan sparring diterima dan pertandingannya benar-benar berlangsung** untuk setiap pasangan (tim pencari, tim kandidat). Peluang ini menjadi **skor kecocokan** yang dipakai fitur *Cari Lawan* (UC-04) untuk mengurutkan rekomendasi.

| Fitur | Arti | Sumber di aplikasi |
|---|---|---|
| `elo_gap` | Selisih ELO absolut / 100 | `elo_ratings` |
| `level_diff` | Selisih level (Pemula=0, Menengah=1, Mahir=2) | `teams.level` |
| `same_city` | 1 bila satu kota | `teams.city` |
| `schedule_overlap` | Kecocokan hari & jam bermain (0–1) | `teams.schedule` |
| `accept_rate` | Rasio undangan yang diterima kandidat (smoothing Laplace) | `opponent_requests` |
| `cancel_rate` | Rasio pertandingan kandidat yang batal | `matches` |
| `violations` | Jumlah catatan pelanggaran kandidat (maks. 5) | `team_violations` |
| `activity` | Pertandingan kandidat dalam 90 hari terakhir / 10 | `matches` |
| `played_before` | 1 bila kedua tim pernah bertanding | `matches` |

**Label**: 1 = undangan diterima dan pertandingan tidak dibatalkan; 0 = ditolak, kedaluwarsa, atau batal.

**Data**: `data/synthetic.csv` (dibangkitkan `generate_dataset.py` karena aplikasi baru berjalan) digabung `data/real.csv` bila ada (diekspor dari database dengan `php bin/export_matchmaking_dataset.php`)."""),
    code("""import json
from datetime import datetime, timezone, timedelta
from pathlib import Path

import numpy as np
import pandas as pd
import matplotlib.pyplot as plt
from sklearn.model_selection import train_test_split, cross_val_score, StratifiedKFold
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler
from sklearn.linear_model import LogisticRegression
from sklearn.tree import DecisionTreeClassifier
from sklearn.ensemble import RandomForestClassifier
from sklearn.metrics import accuracy_score, precision_score, recall_score, f1_score, roc_auc_score, roc_curve, confusion_matrix, ConfusionMatrixDisplay
import sklearn

ROOT = Path.cwd() if (Path.cwd() / 'generate_dataset.py').exists() else Path.cwd() / 'ml'
FEATURES = ['elo_gap', 'level_diff', 'same_city', 'schedule_overlap', 'accept_rate', 'cancel_rate', 'violations', 'activity', 'played_before']
SEED = 42
plt.rcParams.update({'figure.dpi': 90, 'axes.spines.top': False, 'axes.spines.right': False})"""),
    md("## 1. Memuat data"),
    code("""frames = [pd.read_csv(ROOT / 'data' / 'synthetic.csv').assign(source='synthetic')]
real_path = ROOT / 'data' / 'real.csv'
if real_path.exists():
    real = pd.read_csv(real_path)
    if len(real):
        frames.append(real[FEATURES + ['label']].assign(source='real'))
df = pd.concat(frames, ignore_index=True)
print(df.groupby('source').size().to_string())
print(f'Total {len(df)} baris, label positif {df.label.mean():.1%}')
df[FEATURES + ['label']].describe().round(2)"""),
    md("## 2. Eksplorasi: bagaimana tiap fitur berhubungan dengan diterimanya undangan"),
    code("""fig, axes = plt.subplots(2, 3, figsize=(13, 6.5))
bins = {
    'elo_gap': pd.cut(df.elo_gap, [-0.01, 0.5, 1, 1.5, 2, 10], labels=['<50', '50-100', '100-150', '150-200', '>200']),
    'level_diff': df.level_diff, 'same_city': df.same_city,
    'schedule_overlap': pd.cut(df.schedule_overlap, [-0.01, 0.2, 0.4, 0.6, 1.0], labels=['0-0.2', '0.2-0.4', '0.4-0.6', '0.6-1']),
    'cancel_rate': pd.cut(df.cancel_rate, [-0.01, 0.05, 0.15, 0.3, 1], labels=['<5%', '5-15%', '15-30%', '>30%']),
    'violations': df.violations.clip(upper=3),
}
for ax, (name, b) in zip(axes.flat, bins.items()):
    df.groupby(b, observed=True).label.mean().plot.bar(ax=ax, color='#d9f99d', edgecolor='#3f6212')
    ax.set_title(name); ax.set_xlabel(''); ax.set_ylim(0, 1); ax.set_ylabel('rasio diterima'); ax.tick_params(axis='x', rotation=0)
fig.tight_layout()"""),
    md("## 3. Pembagian data latih & uji (80/20, stratified)"),
    code("""X, y = df[FEATURES].values, df.label.values
X_train, X_test, y_train, y_test = train_test_split(X, y, test_size=0.2, stratify=y, random_state=SEED)
print(f'Latih: {len(X_train)} baris · Uji: {len(X_test)} baris')"""),
    md("## 4. Melatih & membandingkan tiga algoritma"),
    code("""candidates = {
    'Logistic Regression': make_pipeline(StandardScaler(), LogisticRegression(max_iter=1000)),
    'Decision Tree': DecisionTreeClassifier(max_depth=5, min_samples_leaf=20, random_state=SEED),
    'Random Forest': RandomForestClassifier(n_estimators=300, min_samples_leaf=10, random_state=SEED, n_jobs=-1),
}
cv = StratifiedKFold(5, shuffle=True, random_state=SEED)
rows, probs = [], {}
for name, model in candidates.items():
    cv_auc = cross_val_score(model, X_train, y_train, cv=cv, scoring='roc_auc')
    model.fit(X_train, y_train)
    p = model.predict_proba(X_test)[:, 1]; pred = (p >= 0.5).astype(int); probs[name] = p
    rows.append({'model': name, 'cv_roc_auc': cv_auc.mean(), 'roc_auc': roc_auc_score(y_test, p), 'accuracy': accuracy_score(y_test, pred),
                 'precision': precision_score(y_test, pred), 'recall': recall_score(y_test, pred), 'f1': f1_score(y_test, pred)})
comparison = pd.DataFrame(rows).set_index('model').round(3)
comparison"""),
    code("""fig, (a1, a2) = plt.subplots(1, 2, figsize=(12, 4.5))
for name, p in probs.items():
    fpr, tpr, _ = roc_curve(y_test, p)
    a1.plot(fpr, tpr, label=f"{name} (AUC {comparison.loc[name, 'roc_auc']:.3f})")
a1.plot([0, 1], [0, 1], '--', color='grey', lw=1); a1.set_xlabel('False positive rate'); a1.set_ylabel('True positive rate'); a1.set_title('Kurva ROC (data uji)'); a1.legend()
ConfusionMatrixDisplay(confusion_matrix(y_test, (probs['Logistic Regression'] >= 0.5).astype(int)), display_labels=['Gagal', 'Terjadi']).plot(ax=a2, cmap='Greens', colorbar=False)
a2.set_title('Confusion matrix — Logistic Regression')
fig.tight_layout()"""),
    md("""## 5. Model terpilih: Logistic Regression

Logistic Regression memberi ROC-AUC tertinggi (Random Forest hampir sama, Decision Tree paling rendah). **Logistic Regression** dipilih karena:
1. **Dapat dijelaskan** — setiap fitur punya bobot yang jelas arahnya, sehingga aplikasi bisa menampilkan *alasan* rekomendasi ("ELO setara", "jadwal cocok").
2. **Ringan** — inferensi cukup `sigmoid(bobot · fitur_terstandardisasi + bias)`, dijalankan langsung oleh backend PHP tanpa server Python.
3. **Tidak mudah overfit** pada data yang masih sedikit."""),
    code("""lr = candidates['Logistic Regression']
scaler, clf = lr.named_steps['standardscaler'], lr.named_steps['logisticregression']
coef = pd.Series(clf.coef_[0], index=FEATURES).sort_values()
ax = coef.plot.barh(figsize=(7, 4), color=['#fca5a5' if v < 0 else '#bef264' for v in coef])
ax.set_title('Bobot fitur (terstandardisasi)'); ax.axvline(0, color='grey', lw=1)
coef.round(3).to_frame('bobot')"""),
    md("## 6. Ekspor model untuk aplikasi"),
    code("""lr_row = comparison.loc['Logistic Regression']
model_json = {
    'name': 'bringit-matchmaking',
    'version': '1.0.0',
    'algorithm': 'logistic_regression',
    'library': f'scikit-learn {sklearn.__version__}',
    'trained_at': datetime.now(timezone(timedelta(hours=7))).isoformat(timespec='seconds'),
    'features': FEATURES,
    'scaler': {'mean': [round(float(v), 6) for v in scaler.mean_], 'scale': [round(float(v), 6) for v in scaler.scale_]},
    'coef': [round(float(v), 6) for v in clf.coef_[0]],
    'intercept': round(float(clf.intercept_[0]), 6),
    'metrics': {k: float(lr_row[k]) for k in ['roc_auc', 'cv_roc_auc', 'accuracy', 'precision', 'recall', 'f1']},
    'comparison': [{'model': m, 'roc_auc': float(r.roc_auc), 'accuracy': float(r.accuracy)} for m, r in comparison.iterrows()],
    'training': {'rows': int(len(df)), 'train_rows': int(len(X_train)), 'test_rows': int(len(X_test)),
                 'positive_rate': round(float(df.label.mean()), 4),
                 'synthetic_rows': int((df.source == 'synthetic').sum()), 'real_rows': int((df.source == 'real').sum())},
}
targets = [ROOT.parent / 'bringit-backend' / 'ml' / 'matchmaking_model.json',
           ROOT.parent / 'bringit-frontend' / 'src' / 'services' / 'mock' / 'matchmakingModel.json']
for t in targets:
    t.parent.mkdir(parents=True, exist_ok=True)
    t.write_text(json.dumps(model_json, indent=2) + '\\n', encoding='utf-8')
    print('Model disimpan ->', t.relative_to(ROOT.parent))"""),
    md("## 7. Verifikasi: rumus inferensi di aplikasi = prediksi scikit-learn"),
    code("""def app_predict(x, m=model_json):
    z = m['intercept'] + sum(c * (v - mu) / s for c, v, mu, s in zip(m['coef'], x, m['scaler']['mean'], m['scaler']['scale']))
    return 1 / (1 + np.exp(-z))

manual = np.array([app_predict(x) for x in X_test[:200]])
print('Selisih maksimum:', np.abs(manual - lr.predict_proba(X_test[:200])[:, 1]).max())
example = dict(zip(FEATURES, [0.3, 0, 1, 0.8, 0.7, 0.0, 0, 0.4, 0]))
print('Contoh pasangan ideal ->', f"{app_predict(list(example.values())):.0%}")
example_bad = dict(zip(FEATURES, [2.5, 2, 0, 0.0, 0.3, 0.4, 3, 0.0, 0]))
print('Contoh pasangan buruk ->', f"{app_predict(list(example_bad.values())):.0%}")"""),
]

nb = nbf.v4.new_notebook(cells=cells, metadata={"kernelspec": {"name": "python3", "display_name": "Python 3", "language": "python"}})
out = Path(__file__).parent / "train.ipynb"
nbf.write(nb, out)
print("Notebook ->", out)
