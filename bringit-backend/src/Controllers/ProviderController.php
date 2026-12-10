<?php
// Profil penyedia wasit/fotografer (UC-12, UC-15).
class ProviderController
{
    private static function current()
    {
        $user = Auth::require(false);
        if (!in_array($user['role'], ['referee', 'photographer'], true)) {
            Http::fail(403, 'Fitur ini hanya untuk akun penyedia jasa.');
        }
        $profile = Database::one('SELECT * FROM provider_profiles WHERE user_id = ?', [$user['id']]);
        if (!$profile) Http::fail(404, 'Profil penyedia belum dibuat. Jalankan migrasi UC-12/15.');
        return [$user, $profile];
    }

    private static function view($user, $profile)
    {
        $specialization = json_decode($profile['specialization'], true);
        if (!is_array($specialization)) $specialization = [];
        return [
            'id' => (int) $profile['id'],
            'user_id' => (int) $user['id'],
            'type' => $profile['service_type'],
            'name' => $user['name'],
            'email' => $user['email'],
            'city' => $profile['city'],
            'rate' => (int) $profile['rate'],
            'unit' => $profile['service_type'] === 'referee' ? 'laga' : 'sesi',
            'specialization' => $specialization,
            'license' => $profile['license'],
            'experience_years' => (int) $profile['experience_years'],
            'duration' => $profile['duration'],
            'package' => $profile['package_description'],
            'delivery' => $profile['delivery'],
            'portfolio' => $profile['portfolio'],
            'bio' => $profile['bio'],
            'verification_status' => $profile['verification_status'],
            'verification_note' => $profile['verification_note'],
            'document' => Database::one('SELECT file_name,mime_type,file_size,updated_at FROM provider_documents WHERE user_id=?', [$user['id']]),
            'verification_files' => Database::all('SELECT f.id,f.file_kind,f.sport_category_id,s.name sport_name,f.file_name,f.file_size,f.created_at FROM provider_verification_files f LEFT JOIN sport_categories s ON s.id=f.sport_category_id WHERE f.user_id=? ORDER BY f.file_kind,f.sport_category_id', [$user['id']]),
            'rating' => 0,
            'review_count' => 0,
            'slots' => [],
        ];
    }

    public static function me()
    {
        [$user, $profile] = self::current();
        return self::view($user, $profile);
    }

    public static function update()
    {
        [$user, $profile] = self::current();
        $body = Http::body();
        foreach (['name', 'city', 'rate', 'license', 'experience_years', 'duration', 'package', 'delivery', 'portfolio', 'bio'] as $field) {
            if (isset($body[$field]) && !is_scalar($body[$field])) Http::fail(422, 'Format data tidak valid.', [$field => 'Format tidak valid.']);
        }
        $errors = [];
        $name = trim((string) ($body['name'] ?? ''));
        $city = trim((string) ($body['city'] ?? ''));
        $rate = filter_var($body['rate'] ?? null, FILTER_VALIDATE_INT);
        if ($name === '') $errors['name'] = 'Nama penyedia wajib diisi.';
        if ($city === '') $errors['city'] = 'Kota layanan wajib diisi.';
        if ($rate === false || $rate < 1) $errors['rate'] = 'Tarif harus berupa angka lebih dari 0.';
        elseif ($rate > 100000000) $errors['rate'] = 'Tarif terlalu besar.';
        $years = $body['experience_years'] ?? 0;
        if ($years !== '' && $years !== null && filter_var($years, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 80]]) === false) {
            $errors['experience_years'] = 'Pengalaman harus 0-80 tahun.';
        }
        // Batas panjang sesuai kolom database.
        foreach (['name' => 100, 'city' => 50, 'license' => 150, 'duration' => 80, 'package' => 180, 'delivery' => 100, 'portfolio' => 255, 'bio' => 500] as $field => $max) {
            if (mb_strlen(trim((string) ($body[$field] ?? ''))) > $max) $errors[$field] = "Maksimal {$max} karakter.";
        }

        $sports = $body['specialization'] ?? [];
        if (!is_array($sports)) $sports = [];
        $validSports = [];
        foreach ($sports as $sport) {
            $id = P::sportId($sport);
            if ($id) $validSports[] = P::sportName($id);
        }
        $validSports = array_values(array_unique($validSports));
        if ($profile['service_type'] === 'referee' && !$validSports) {
            $errors['specialization'] = 'Pilih minimal satu spesialisasi cabang.';
        }
        if ($errors) Http::fail(422, 'Periksa kembali profil penyedia.', $errors);

        $currentSports = json_decode($profile['specialization'], true);
        if (!is_array($currentSports)) $currentSports = [];
        $specializationChanged = $validSports !== array_values(array_unique($currentSports));
        $portfolioChanged = trim((string) ($body['portfolio'] ?? '')) !== $profile['portfolio'];
        Database::run('UPDATE users SET name = ? WHERE id = ?', [$name, $user['id']]);
        Database::run(
            'UPDATE provider_profiles SET city=?, rate=?, specialization=?, license=?, experience_years=?, duration=?, package_description=?, delivery=?, portfolio=?, bio=? WHERE user_id=?',
            [
                $city,
                (int) $rate,
                json_encode($validSports, JSON_UNESCAPED_UNICODE),
                trim((string) ($body['license'] ?? '')),
                max(0, (int) ($body['experience_years'] ?? 0)),
                trim((string) ($body['duration'] ?? '60 menit / pertandingan')),
                trim((string) ($body['package'] ?? '')),
                trim((string) ($body['delivery'] ?? '')),
                trim((string) ($body['portfolio'] ?? '')),
                trim((string) ($body['bio'] ?? '')),
                $user['id'],
            ]
        );
        if ($profile['verification_status'] === 'verified' && ($specializationChanged || $portfolioChanged)) {
            Database::run("UPDATE users SET status='pending' WHERE id=?", [$user['id']]);
            Database::run("UPDATE provider_profiles SET verification_status='pending',verification_note='' WHERE user_id=?", [$user['id']]);
            foreach (Database::all("SELECT id FROM users WHERE role='admin' AND status='verified'") as $admin) {
                Notifier::toUser($admin['id'], "Data verifikasi penyedia {$name} berubah dan perlu ditinjau kembali.", '/admin/verifikasi');
            }
        }
        return ['message' => 'Profil penyedia berhasil diperbarui.', 'profile' => self::view(Database::one('SELECT * FROM users WHERE id=?', [$user['id']]), Database::one('SELECT * FROM provider_profiles WHERE user_id=?', [$user['id']]))];
    }

    public static function uploadDocument()
    {
        [$user, $profile] = self::current();
        $file = $_FILES['document'] ?? null;
        if (!$file || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Http::fail(422, 'Pilih dokumen yang berhasil diunggah.', ['document' => 'Berkas tidak diterima.']);
        }
        if (!is_uploaded_file($file['tmp_name']) || (int) $file['size'] < 1 || (int) $file['size'] > 3 * 1024 * 1024) {
            Http::fail(422, 'Ukuran dokumen harus maksimal 3 MB.', ['document' => 'Pilih berkas hingga 3 MB.']);
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowed = ['application/pdf', 'image/jpeg', 'image/png'];
        if (!in_array($mime, $allowed, true)) Http::fail(422, 'Format dokumen harus PDF, JPG, atau PNG.', ['document' => 'Format berkas tidak didukung.']);
        $contents = file_get_contents($file['tmp_name']);
        if ($contents === false) Http::fail(422, 'Dokumen tidak dapat dibaca.');
        $name = basename(str_replace('\\', '/', (string) ($file['name'] ?? 'dokumen')));
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
        $name = substr($name ?: 'dokumen', 0, 180);
        $pdo = Database::pdo();
        $statement = $pdo->prepare('INSERT INTO provider_documents (user_id,file_name,mime_type,file_size,file_data) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE file_name=VALUES(file_name),mime_type=VALUES(mime_type),file_size=VALUES(file_size),file_data=VALUES(file_data),updated_at=NOW()');
        $statement->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
        $statement->bindValue(2, $name, PDO::PARAM_STR);
        $statement->bindValue(3, $mime, PDO::PARAM_STR);
        $statement->bindValue(4, strlen($contents), PDO::PARAM_INT);
        $statement->bindValue(5, $contents, PDO::PARAM_LOB);
        $statement->execute();

        // Replacing verification material invalidates an earlier provider approval.
        if ($profile['verification_status'] === 'verified') {
            Database::run("UPDATE users SET status='pending' WHERE id=?", [$user['id']]);
            Database::run("UPDATE provider_profiles SET verification_status='pending',verification_note='' WHERE user_id=?", [$user['id']]);
            foreach (Database::all("SELECT id FROM users WHERE role='admin' AND status='verified'") as $admin) {
                Notifier::toUser($admin['id'], "Dokumen verifikasi penyedia {$user['name']} diperbarui dan menunggu tinjauan.", '/admin/verifikasi');
            }
        }
        return ['message' => 'Dokumen pendukung berhasil diunggah.', 'document' => ['file_name' => $name, 'mime_type' => $mime, 'file_size' => strlen($contents)]];
    }

    /** Upload private evidence matched to the provider role and selected sport. */
    public static function uploadVerificationFile()
    {
        [$user, $profile] = self::current();
        $kind = $profile['service_type'] === 'referee' ? 'referee_certificate' : 'photographer_portfolio';
        $sportId = null;
        if ($kind === 'referee_certificate') {
            $sportId = filter_var($_POST['sport_category_id'] ?? null, FILTER_VALIDATE_INT);
            $selected = json_decode($profile['specialization'], true);
            if (!is_array($selected)) $selected = [];
            $sport = $sportId ? Database::one('SELECT id,name FROM sport_categories WHERE id=? AND active=1', [(int) $sportId]) : null;
            if (!$sport || !in_array($sport['name'], $selected, true)) Http::fail(422, 'Sertifikat hanya dapat diunggah untuk cabang olahraga spesialisasi yang dipilih.', ['sport_category_id' => 'Pilih cabang spesialisasi yang aktif.']);
        }
        $file = $_FILES['document'] ?? null;
        if (!$file || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) Http::fail(422, 'Pilih berkas pendukung yang berhasil diunggah.', ['document' => 'Berkas tidak diterima.']);
        if (!is_uploaded_file($file['tmp_name']) || (int) $file['size'] < 1 || (int) $file['size'] > 5 * 1024 * 1024) Http::fail(422, 'Berkas harus berukuran maksimal 5 MB.', ['document' => 'Pilih berkas hingga 5 MB.']);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, ['application/pdf','image/jpeg','image/png'], true)) Http::fail(422, 'Berkas harus berupa PDF, JPG, atau PNG.');
        $contents = file_get_contents($file['tmp_name']);
        if ($contents === false) Http::fail(422, 'Berkas tidak dapat dibaca.');
        $name = basename(str_replace('\\', '/', (string) ($file['name'] ?? 'dokumen')));
        $name = substr(preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?: 'dokumen', 0, 180);

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if ($sportId) Database::run('DELETE FROM provider_verification_files WHERE user_id=? AND file_kind=? AND sport_category_id=?', [$user['id'],$kind,(int) $sportId]);
            else Database::run('DELETE FROM provider_verification_files WHERE user_id=? AND file_kind=? AND sport_category_id IS NULL', [$user['id'],$kind]);
            $statement = $pdo->prepare('INSERT INTO provider_verification_files (user_id,file_kind,sport_category_id,file_name,mime_type,file_size,file_data) VALUES (?,?,?,?,?,?,?)');
            foreach ([(int)$user['id'],$kind,$sportId ? (int)$sportId : null,$name,$mime,strlen($contents),$contents] as $index => $value) {
                $param = $index + 1;
                $statement->bindValue($param, $value, $index === 0 || $index === 2 || $index === 5 ? ($value === null ? PDO::PARAM_NULL : PDO::PARAM_INT) : ($index === 6 ? PDO::PARAM_LOB : PDO::PARAM_STR));
            }
            $statement->execute();
            if ($profile['verification_status'] === 'verified' || $user['status'] === 'verified') {
                Database::run("UPDATE users SET status='pending' WHERE id=?", [$user['id']]);
                Database::run("UPDATE provider_profiles SET verification_status='pending',verification_note='' WHERE user_id=?", [$user['id']]);
            }
            $fileId = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        foreach (Database::all("SELECT id FROM users WHERE role='admin' AND status='verified'") as $admin) {
            Notifier::toUser($admin['id'], $kind === 'referee_certificate' ? "Sertifikat {$name} untuk {$sport['name']} menunggu verifikasi." : "Portofolio {$name} menunggu verifikasi.", '/admin/verifikasi');
        }
        return ['message' => $kind === 'referee_certificate' ? "Sertifikat {$sport['name']} berhasil dikirim untuk ditinjau admin." : 'Portofolio berhasil dikirim untuk ditinjau admin.', 'file' => ['id' => $fileId,'file_kind' => $kind,'sport_category_id' => $sportId ? (int) $sportId : null,'sport_name' => $sport['name'] ?? null,'file_name' => $name]];
    }
}
