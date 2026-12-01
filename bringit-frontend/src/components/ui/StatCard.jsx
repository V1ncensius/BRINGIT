import { Lock } from 'lucide-react';

/** Angka statistik memakai Barlow Condensed dengan angka tabular, seperti papan skor. */
export default function StatCard({ label, value, note, noteClass = 'text-muted', loading, locked = false }) {
  return (
    <div className="card px-5 py-5 sm:px-6">
      <p className="flex items-center gap-1.5 text-[15px] text-muted">
        {label}
        {locked && <Lock size={13} aria-label="Khusus Premium" />}
      </p>
      {loading ? (
        <div className="mt-3 h-10 w-24 animate-pulse rounded bg-ink-700" />
      ) : (
        <p className={`stat-num mt-1 text-[44px] ${locked ? 'text-subtle' : 'text-white'}`}>{value}</p>
      )}
      {note && <p className={`mt-1 text-[13px] ${noteClass}`}>{note}</p>}
    </div>
  );
}
