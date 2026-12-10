const nf = new Intl.NumberFormat('id-ID');

/** 1264 -> "1.264" */
export const num = (n) => nf.format(Math.round(Number(n) || 0));

/** 49000 -> "Rp49.000" (gaya penulisan pada desain) */
export const rupiah = (n) => `Rp${nf.format(Math.round(Number(n) || 0))}`;

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

/**
 * Tanggal dari Date / "YYYY-MM-DD" / ISO. Tanggal mustahil (mis. 2026-02-30, yang oleh JS digulirkan
 * ke 2 Maret) dan nilai kosong menjadi null agar tampilan memakai "—" alih-alih tanggal salah atau "NaN".
 */
const toDate = (d) => {
  if (d instanceof Date) return Number.isNaN(d.getTime()) ? null : d;
  if (d === null || d === undefined || `${d}`.trim() === '') return null;
  const s = `${d}`;
  const m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  const x = new Date(m ? `${s}T00:00:00` : s);
  if (Number.isNaN(x.getTime())) return null;
  if (m && (x.getFullYear() !== +m[1] || x.getMonth() + 1 !== +m[2] || x.getDate() !== +m[3])) return null;
  return x;
};
const NONE = '—';

/** "2026-10-17" -> "17 Oktober 2026" */
export const dateLong = (d) => {
  const x = toDate(d);
  if (!x) return NONE;
  return `${x.getDate()} ${BULAN[x.getMonth()]} ${x.getFullYear()}`;
};
/** "2026-10-17" -> "Sabtu, 17 Oktober 2026" */
export const dateDay = (d) => (toDate(d) ? `${HARI[toDate(d).getDay()]}, ${dateLong(d)}` : NONE);
/** "2026-10-17" -> "17 Okt 2026" */
export const dateShort = (d) => {
  const x = toDate(d);
  if (!x) return NONE;
  return `${x.getDate()} ${BLN[x.getMonth()]} ${x.getFullYear()}`;
};
/** "2026-10-17" -> "17 Okt" */
export const dayMonth = (d) => {
  const x = toDate(d);
  if (!x) return NONE;
  return `${x.getDate()} ${BLN[x.getMonth()]}`;
};

/** "19.00" + 60 -> "19.00–20.00" */
export const timeRange = (start, minutes = 60) => {
  const [h, m] = `${start ?? ''}`.split(/[.:]/).map(Number);
  const dur = Number(minutes);
  // Jam atau durasi tidak valid: tampilkan jam mulai saja, jangan "NaN".
  if (!Number.isFinite(h) || !Number.isFinite(dur) || `${start ?? ''}`.trim() === '') return `${start ?? ''}`;
  const end = (((h * 60 + (m || 0) + dur) % 1440) + 1440) % 1440;
  const pad = (v) => String(v).padStart(2, '0');
  return `${start}–${pad(Math.floor(end / 60))}.${pad(end % 60)}`;
};

/** "Garuda United" -> "GU". Aman untuk null dan emoji (huruf pertama diambil per code point, bukan per unit UTF-16). */
export const initials = (name = '') =>
  String(name ?? '')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => Array.from(w)[0])
    .join('')
    .toUpperCase();

export const todayISO = () => {
  const d = new Date();
  return new Date(d.getTime() - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10);
};

export const cx = (...c) => c.filter(Boolean).join(' ');

/** "2026-10-17" -> "Sabtu, 17 Okt 2026" */
export const dateDayShort = (d) => `${HARI[toDate(d).getDay()]}, ${dateShort(d)}`;
