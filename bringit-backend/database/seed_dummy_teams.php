<?php
// Tim dummy untuk matchmaking: setiap kombinasi kota × cabang aktif × level punya
// minimal 3 tim lawan terverifikasi, sehingga filter bawaan halaman "Cari lawan" selalu berisi.
// Idempoten: akun dikenali dari email @dummy.bringit.test dan tidak pernah dibuat dua kali.
// Jalankan: php database/seed_dummy_teams.php   (opsional: DUMMY_TEAM_PASSWORD=<sandi> agar akun bisa dipakai login)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Jakarta');
require __DIR__ . '/../src/Core/Database.php';

mt_srand(2026); // data sama setiap kali dijalankan
$pick = function (array $items) { return $items[mt_rand(0, count($items) - 1)]; };

$password = (string) (getenv('DUMMY_TEAM_PASSWORD') ?: '');
$loginEnabled = strlen($password) >= 8;
$hash = password_hash($loginEnabled ? $password : bin2hex(random_bytes(24)), PASSWORD_DEFAULT);

// Kota: daftar CITIES di frontend + kota yang sudah dipakai tim nyata.
$cities = ['Bandung', 'Jakarta', 'Balikpapan', 'Surabaya', 'Yogyakarta', 'Cimahi'];
foreach (Database::all("SELECT DISTINCT city FROM teams WHERE city <> ''") as $row) {
    if (!in_array($row['city'], $cities, true)) $cities[] = $row['city'];
}
$sports = Database::all('SELECT id,name FROM sport_categories WHERE active = 1 ORDER BY id');
if (!$sports) { fwrite(STDERR, "Tidak ada cabang olahraga aktif.\n"); exit(1); }
$levels = ['Pemula' => [880, 1080], 'Menengah' => [1080, 1300], 'Mahir' => [1300, 1560]];

$areas = [
    'Bandung' => ['Coblong', 'Dago', 'Antapani', 'Buahbatu', 'Sukajadi', 'Cicendo', 'Arcamanik', 'Lengkong'],
    'Jakarta' => ['Kemang', 'Senayan', 'Tebet', 'Kelapa Gading', 'Cempaka Putih', 'Grogol', 'Cilandak', 'Rawamangun'],
    'Balikpapan' => ['Klandasan', 'Gunung Samarinda', 'Sepinggan', 'Batu Ampar', 'Damai', 'Manggar'],
    'Surabaya' => ['Gubeng', 'Rungkut', 'Wonokromo', 'Tegalsari', 'Mulyorejo', 'Sukolilo', 'Darmo'],
    'Yogyakarta' => ['Depok', 'Umbulharjo', 'Gondokusuman', 'Mergangsan', 'Kotagede', 'Jetis'],
    'Cimahi' => ['Cimahi Tengah', 'Cibabat', 'Leuwigajah', 'Baros', 'Cibeureum', 'Padasuka'],
];
$nicknames = [
    'Bandung' => ['Parahyangan', 'Pasundan', 'Braga', 'Dago', 'Kiara', 'Siliwangi'],
    'Jakarta' => ['Batavia', 'Monas', 'Sunda Kelapa', 'Kemayoran', 'Ancol', 'Menteng'],
    'Balikpapan' => ['Borneo', 'Beruang Madu', 'Teluk', 'Mahakam', 'Klandasan', 'Manggar'],
    'Surabaya' => ['Suroboyo', 'Arek', 'Tugu Pahlawan', 'Kenjeran', 'Bonek', 'Gubeng'],
    'Yogyakarta' => ['Mataram', 'Malioboro', 'Merapi', 'Tugu', 'Kraton', 'Prambanan'],
    'Cimahi' => ['Cimahi', 'Baros', 'Gunung Bohong', 'Cibabat', 'Leuwigajah', 'Melong'],
];
$mascots = ['Garuda', 'Rajawali', 'Macan', 'Banteng', 'Elang', 'Badak', 'Kancil', 'Hiu', 'Kobra', 'Serigala', 'Petir', 'Bintang', 'Phoenix', 'Titan', 'Comet', 'Thunder'];
$firstNames = ['Rizky', 'Dimas', 'Fajar', 'Hendra', 'Gilang', 'Reza', 'Bagas', 'Yoga', 'Arif', 'Ilham', 'Raka', 'Adit', 'Bayu', 'Galih', 'Iqbal', 'Wahyu', 'Putri', 'Nadia', 'Salsa', 'Ayu', 'Rani', 'Dewi', 'Intan', 'Laras', 'Tegar', 'Fikri', 'Hafiz', 'Kevin', 'Andre', 'Yusuf'];
$lastNames = ['Pratama', 'Saputra', 'Nugraha', 'Wijaya', 'Ramadhan', 'Hidayat', 'Kurniawan', 'Setiawan', 'Siregar', 'Nasution', 'Putra', 'Santoso', 'Gunawan', 'Firmansyah', 'Lestari', 'Maharani', 'Purnomo', 'Halim', 'Sitompul', 'Wibowo'];
$schedules = ['Sabtu, 16.00–18.00', 'Sabtu, 19.00–21.00', 'Minggu, 07.00–09.00', 'Minggu, 16.00–18.00', 'Jumat, 19.00–21.00', 'Rabu, 19.00–21.00', 'Selasa & Kamis, 19.00–21.00', 'Sabtu & Minggu, 18.00–21.00'];
$abouts = [
    'Pemula' => ['Tim komunitas yang baru mulai rutin latihan. Cari lawan santai untuk menambah jam terbang.', 'Kumpulan teman kantor yang ingin main lebih teratur. Fair play nomor satu.', 'Tim baru, semangat besar. Terbuka sparring dengan tim level mana pun.'],
    'Menengah' => ['Rutin latihan tiap pekan dan sudah beberapa kali ikut turnamen lokal. Siap sparring kompetitif.', 'Tim kampus yang sedang persiapan liga antar-kampus. Cari lawan dengan tempo cepat.', 'Komunitas solid sejak beberapa musim. Sportif, tepat waktu, dan serius soal skor.'],
    'Mahir' => ['Langganan semifinal turnamen amatir kota. Mencari lawan sepadan untuk menjaga performa.', 'Skuad berpengalaman dengan pelatih tetap. Hanya sparring dengan standar pertandingan resmi.', 'Juara liga amatir musim lalu. Terbuka untuk sparring berkualitas tinggi.'],
];
$sportStyle = function ($sportName) {
    $s = strtolower($sportName);
    if (strpos($s, 'futsal') !== false) return ['venue' => 'Futsal Arena', 'positions' => ['Kiper', 'Anchor', 'Flank', 'Pivot'], 'size' => [8, 12]];
    if (strpos($s, 'mini soccer') !== false) return ['venue' => 'Mini Soccer Field', 'positions' => ['Kiper', 'Bek', 'Gelandang', 'Penyerang'], 'size' => [10, 16]];
    if (strpos($s, 'basket') !== false) return ['venue' => 'Basketball Court', 'positions' => ['PG', 'SG', 'SF', 'PF', 'C'], 'size' => [8, 12]];
    if (strpos($s, 'bulu') !== false) return ['venue' => 'GOR Bulu Tangkis', 'positions' => ['Tunggal', 'Ganda'], 'size' => [4, 8]];
    if (strpos($s, 'padel') !== false) return ['venue' => 'Padel Court', 'positions' => ['Drive', 'Revés'], 'size' => [2, 6]];
    if (strpos($s, 'tenis') !== false || strpos($s, 'tennis') !== false) return ['venue' => 'Tennis Court', 'positions' => ['Tunggal', 'Ganda'], 'size' => [2, 6]];
    return ['venue' => 'Sport Center', 'positions' => ['Pemain'], 'size' => [6, 12]];
};
$slug = function ($text) { return trim(preg_replace('/[^a-z0-9]+/', '.', strtolower($text)), '.'); };

$usedNames = array_flip(array_map('strtolower', array_column(Database::all('SELECT team_name FROM teams'), 'team_name')));
$created = 0; $skipped = 0;
$sportCount = count($sports);
$perGroup = max(6, $sportCount);
$today = date('Y-m-d');
$pdo = Database::pdo();

foreach ($cities as $city) {
    $cityAreas = $areas[$city] ?? [$city];
    $cityNicks = $nicknames[$city] ?? [$city];
    foreach ($levels as $level => [$eloMin, $eloMax]) {
        for ($i = 0; $i < $perGroup; $i++) {
            // Cabang utama berputar; tambahan 1–2 cabang lain, sehingga tiap cabang ≥3 tim per kota×level.
            $primary = $sports[$i % $sportCount];
            $teamSports = [$primary];
            if ($sportCount > 1) $teamSports[] = $sports[($i + 1) % $sportCount];
            if ($sportCount > 2) $teamSports[] = $sports[($i + 2) % $sportCount];
            $style = $sportStyle($primary['name']);

            $email = sprintf('%s.%s.%d@dummy.bringit.test', $slug($city), strtolower($level), $i + 1);
            if (Database::one('SELECT id FROM users WHERE email = ?', [$email])) { $skipped++; continue; }

            do {
                // Akhiran netral: tiap tim ikut 3 cabang, jadi nama tidak boleh khas satu cabang.
                $name = $pick($cityNicks) . ' ' . $pick($mascots) . ' ' . $pick(['SC', 'United', 'Athletic', 'Squad', 'Club', 'Community', 'Sport Club', 'Warriors']);
            } while (isset($usedNames[strtolower($name)]));
            $usedNames[strtolower($name)] = true;
            $captain = $pick($firstNames) . ' ' . $pick($lastNames);
            $area = $pick($cityAreas);
            $size = mt_rand($style['size'][0], $style['size'][1]);
            $joined = date('Y-m-d', strtotime('-' . mt_rand(20, 420) . ' days'));

            $pdo->beginTransaction();
            try {
                // Nomor HP harus unik antar-akun (format kanonik 62xxxx di phone_normalized).
                do { $phone = '08' . mt_rand(1100000000, 9999999999); $normalized = '62' . substr($phone, 1); }
                while (Database::one('SELECT id FROM users WHERE phone_normalized=?', [$normalized]));
                Database::run("INSERT INTO users (name,email,password,phone,phone_normalized,role,status,email_verified) VALUES (?,?,?,?,?, 'team','verified',1)",
                    [$captain, $email, $hash, $phone, $normalized]);
                $userId = Database::lastId();
                Database::run('INSERT INTO teams (user_id,team_name,city,area,level,players,venue,schedule,about,primary_sport_id,verified,joined) VALUES (?,?,?,?,?,?,?,?,?,?,1,?)',
                    [$userId, $name, $city, $area, $level, $size, "{$area} {$style['venue']}, {$city}", $pick($schedules), $pick($abouts[$level]), $primary['id'], $joined]);
                $teamId = Database::lastId();
                foreach ($teamSports as $sport) {
                    Database::run('INSERT INTO team_sports (team_id,sport_category_id) VALUES (?,?)', [$teamId, $sport['id']]);
                    Database::run('INSERT INTO elo_ratings (team_id,sport_category_id,rating,updated_at) VALUES (?,?,?,?)', [$teamId, $sport['id'], mt_rand($eloMin, $eloMax), $today]);
                }
                for ($p = 1; $p <= $size; $p++) {
                    Database::run('INSERT INTO team_players (team_id,name,position,number) VALUES (?,?,?,?)',
                        [$teamId, $pick($firstNames) . ' ' . $pick($lastNames), $style['positions'][($p - 1) % count($style['positions'])], $p + mt_rand(0, 3) * 10]);
                }
                $pdo->commit();
                $created++;
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                fwrite(STDERR, "Gagal membuat {$email}: {$error->getMessage()}\n");
                exit(1);
            }
        }
    }
}

// Verifikasi cakupan: kombinasi kota × cabang × level dengan tim dummy paling sedikit.
$min = PHP_INT_MAX;
foreach ($cities as $city) foreach (array_keys($levels) as $level) foreach ($sports as $sport) {
    $n = (int) Database::one("SELECT COUNT(*) n FROM teams t JOIN team_sports ts ON ts.team_id=t.id JOIN users u ON u.id=t.user_id
        WHERE t.city=? AND t.level=? AND ts.sport_category_id=? AND t.verified=1 AND t.moderation_hidden=0 AND u.email LIKE '%@dummy.bringit.test'", [$city, $level, $sport['id']])['n'];
    $min = min($min, $n);
}
// Akun dummy dipakai untuk demo seperti akun biasa: sandi bersama juga diterapkan ke akun yang sudah ada.
if ($loginEnabled) {
    Database::run("UPDATE users SET password=?, status='verified', email_verified=1 WHERE email LIKE '%@dummy.bringit.test'", [$hash]);
    Database::run("DELETE a FROM auth_login_attempts a JOIN users u ON a.email_ref=SHA2(u.email,256) WHERE u.email LIKE '%@dummy.bringit.test'");
    $rows = Database::all("SELECT u.email,t.team_name,t.city,t.level,GROUP_CONCAT(s.name ORDER BY s.id SEPARATOR ', ') sports
        FROM users u JOIN teams t ON t.user_id=u.id JOIN team_sports ts ON ts.team_id=t.id JOIN sport_categories s ON s.id=ts.sport_category_id
        WHERE u.email LIKE '%@dummy.bringit.test' GROUP BY u.id ORDER BY t.city,FIELD(t.level,'Pemula','Menengah','Mahir'),u.email");
    foreach ($rows as $r) fwrite(STDOUT, "AKUN|{$r['email']}|{$r['team_name']}|{$r['city']}|{$r['level']}|{$r['sports']}\n");
}
$total = (int) Database::one("SELECT COUNT(*) n FROM users WHERE email LIKE '%@dummy.bringit.test'")['n'];
fwrite(STDOUT, sprintf("Tim dummy: %d dibuat, %d sudah ada, total %d. Kota %d × cabang %d × level 3; minimal %d tim per kombinasi. Login dummy: %s.\n",
    $created, $skipped, $total, count($cities), $sportCount, $min, $loginEnabled ? 'aktif (DUMMY_TEAM_PASSWORD)' : 'nonaktif'));
