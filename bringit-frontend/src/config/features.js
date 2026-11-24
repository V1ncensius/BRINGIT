// Saklar cakupan progres (lihat PANDUAN-PROGRES-30.md 6.3).
// VITE_SCOPE=progress30 -> alur inti tim UC-01..UC-06.
// VITE_SCOPE=progress50 -> alur tim + profil penyedia UC-12/15 + administrasi UC-18/19.
// VITE_SCOPE=full      -> semua halaman yang tersedia.
const SCOPE = (import.meta.env?.VITE_SCOPE || 'full').toLowerCase();

export const IS_PROGRESS30 = SCOPE === 'progress30';
export const IS_PROGRESS50 = SCOPE === 'progress50';
export const IS_LIMITED_SCOPE = IS_PROGRESS30 || IS_PROGRESS50;

/** Filter item menu navigasi sesuai cakupan. */
export const filterNavItems = (items, role) => {
  if (!IS_LIMITED_SCOPE) return items;
  if (IS_PROGRESS50 && role === 'admin') return items;
  if (IS_PROGRESS50 && ['referee', 'photographer'].includes(role)) return items.filter((i) => i.to === '/penyedia/profil');
  const allowed = ['/tim', '/tim/profil', '/tim/cari-lawan', '/tim/pertandingan'];
  return items.filter((i) => allowed.includes(i.to));
};
