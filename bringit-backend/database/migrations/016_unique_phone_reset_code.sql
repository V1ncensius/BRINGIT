-- Nomor HP unik per akun (dibandingkan dalam format kanonik 62xxxxxxxx) dan kode atur ulang
-- kata sandi 6 digit dengan batas percobaan.
ALTER TABLE users ADD COLUMN IF NOT EXISTS phone_normalized VARCHAR(20) NULL AFTER phone;

UPDATE users SET phone_normalized = NULLIF(REGEXP_REPLACE(phone, '[^0-9]', ''), '');
UPDATE users SET phone_normalized = CONCAT('62', SUBSTRING(phone_normalized, 2)) WHERE phone_normalized LIKE '0%';
UPDATE users SET phone_normalized = CONCAT('62', phone_normalized) WHERE phone_normalized LIKE '8%';
UPDATE users SET phone_normalized = NULL WHERE status = 'deleted';

-- Indeks biasa (bukan UNIQUE) agar migrasi tidak gagal bila data lama sudah memuat nomor ganda;
-- keunikan untuk data baru ditegakkan aplikasi saat registrasi dan ubah akun.
CREATE INDEX idx_users_phone_normalized ON users (phone_normalized);

ALTER TABLE auth_tokens ADD COLUMN IF NOT EXISTS attempts TINYINT UNSIGNED NOT NULL DEFAULT 0;
