import { useEffect, useState } from 'react';
import { Clock3 } from 'lucide-react';

function remainingLabel(milliseconds) {
  if (milliseconds <= 0) return 'Tenggat terlewati';
  const totalMinutes = Math.ceil(milliseconds / 60000);
  const days = Math.floor(totalMinutes / 1440);
  const hours = Math.floor((totalMinutes % 1440) / 60);
  const minutes = totalMinutes % 60;
  if (days) return `${days} hari ${hours} jam tersisa`;
  if (hours) return `${hours} jam ${minutes} menit tersisa`;
  return `${minutes} menit tersisa`;
}

export default function DeadlineCountdown({ at, label = 'Batas waktu respons' }) {
  const [now, setNow] = useState(Date.now());
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 30000);
    return () => clearInterval(timer);
  }, []);
  if (!at || Number.isNaN(Date.parse(at))) return null;
  const expired = Date.parse(at) <= now;
  return (
    <span className={`inline-flex items-center gap-1.5 text-xs font-medium ${expired ? 'text-danger' : 'text-warn'}`} aria-live="polite">
      <Clock3 size={14} /> {label}: {remainingLabel(Date.parse(at) - now)}
    </span>
  );
}
