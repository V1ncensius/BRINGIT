# Model AI rekomendasi lawan sparring (FR-28)

Fitur **Cari Lawan** (UC-04) mengurutkan kandidat lawan memakai model *machine learning*. Untuk setiap pasangan (tim pencari, kandidat), model memperkirakan peluang undangan sparring **diterima dan pertandingannya benar-benar berlangsung**. Peluang ini tampil sebagai skor "Cocok xx%" beserta alasannya.

## Isi folder

| Berkas | Fungsi |
|---|---|
| `generate_dataset.py` | Membangkitkan `data/synthetic.csv`, berisi sekitar 3.300 undangan simulasi (aplikasi baru berjalan, jadi data nyata masih sedikit) |
| `data/real.csv` | Data nyata hasil `php bin/export_matchmaking_dataset.php` (opsional, tidak di-commit) |
| `build_notebook.py` | Menyusun `train.ipynb` |
| `train.ipynb` | Notebook: eksplorasi data, training, perbandingan algoritma, evaluasi, dan ekspor model |
| `../bringit-backend/ml/matchmaking_model.json` | **Model hasil training** yang dipakai backend |
| `../bringit-frontend/src/services/mock/matchmakingModel.json` | Salinan model untuk mode mock frontend |

## Fitur model

`elo_gap`, `level_diff`, `same_city`, `schedule_overlap`, `accept_rate`, `cancel_rate`, `violations`, `activity`, `played_before`. Penjelasan tiap fitur ada di sel pertama notebook.

Label bernilai 1 bila undangan diterima dan pertandingannya tidak dibatalkan, dan 0 bila undangan ditolak, kedaluwarsa, atau pertandingannya batal.

## Hasil (data uji 20%)

| Algoritma | ROC-AUC | Akurasi |
|---|---|---|
| **Logistic Regression (dipakai)** | 0,811 | 72,9% |
| Random Forest | 0,805 | 72,8% |
| Decision Tree | 0,775 | 69,6% |

Logistic Regression dipilih karena akurat, dapat dijelaskan (bobot per fitur menjadi alasan rekomendasi), dan cukup ringan untuk dihitung langsung di PHP tanpa server Python.

## Alur kerja

```
generate_dataset.py ─┐
                     ├─> train.ipynb ──> matchmaking_model.json ──> MatchRecommender.php ──> GET /api/teams (skor + alasan)
bin/export_...php ───┘   (scikit-learn)                              (inferensi: sigmoid(w·x + b))   GET /api/teams/me/recommendations (3 teratas)
```

## Melatih ulang

```bash
python -m pip install -r ml/requirements.txt
python ml/generate_dataset.py                                   # data sintetis
php bringit-backend/bin/export_matchmaking_dataset.php          # opsional: data nyata -> ml/data/real.csv
python -m nbconvert --to notebook --execute --inplace ml/train.ipynb
```

Notebook menulis model baru ke backend dan ke mock frontend. Commit kedua berkas JSON itu, lalu deploy. Kalau berkas model hilang atau tidak valid, pencarian lawan otomatis kembali ke urutan ELO terdekat. Halaman admin **Model AI matchmaking** menampilkan versi model, metrik evaluasinya, bobot fitur, dan jumlah data nyata yang siap dipakai untuk training ulang.

Catatan: model awal dilatih dari data sintetis karena riwayat penggunaan aplikasi belum cukup. Setiap fitur dihitung dengan kode yang sama, baik saat training (ekspor data nyata) maupun saat inferensi (`MatchRecommender::features`).
