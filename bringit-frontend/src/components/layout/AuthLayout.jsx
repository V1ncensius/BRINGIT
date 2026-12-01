import { Link, Outlet } from 'react-router-dom';
import Logo from '../ui/Logo';

// Enam cabang olahraga versi awal (SRS 1.3).
const TAGS = ['Futsal', 'Basket', 'Tenis', 'Padel', 'Bulu Tangkis', 'Mini Soccer'];

function Hero({ compact = false }) {
  return (
    <>
      <h2 className={compact ? 'font-display text-[26px] font-semibold leading-[1.05] text-zinc-200' : 'font-display text-[56px] font-bold leading-[0.98] xl:text-[68px]'}>
        Cari lawan sparring
        <br />
        selevel di kotamu.
      </h2>
      {!compact && (
        <p className="mt-5 max-w-[46ch] text-[17px] leading-relaxed text-zinc-300">
          Cocokkan tim berdasarkan kota, cabang olahraga, dan level. Atur jadwal, catat skor, dan pesan wasit atau fotografer untuk laganya.
        </p>
      )}
    </>
  );
}

export default function AuthLayout() {
  return (
    <div className="min-h-screen bg-ink-900 lg:grid lg:grid-cols-[44.4%_1fr]">
      {/* Panel foto (desktop) */}
      <aside className="relative hidden overflow-hidden bg-ink-950 lg:block">
        <img src="/images/hero-sports.jpg" alt="Pemain futsal, bulu tangkis, dan basket beraksi" className="absolute inset-x-0 top-0 h-[76%] w-full object-cover object-top" />
        <div className="absolute inset-0 bg-gradient-to-b from-ink-950/70 via-transparent via-[22%] to-ink-950 to-[80%]" />
        <div className="relative flex h-full min-h-screen flex-col px-14 pb-14 pt-12">
          <Logo size="lg" />
          <div className="mt-auto max-w-[560px]">
            <Hero />
            <div className="mt-7 flex flex-wrap gap-3">
              {TAGS.map((t) => (
                <span key={t} className="badge-neutral px-2.5 py-1.5 text-[13px]">
                  {t}
                </span>
              ))}
            </div>
          </div>
        </div>
      </aside>

      {/* Panel form */}
      <div className="flex min-h-screen flex-col px-5 pb-8 pt-7 sm:px-10 lg:px-[100px] lg:pt-11">
        <div className="flex items-center justify-between">
          <div className="lg:hidden">
            <Logo />
          </div>
        </div>

        {/* Hero mobile */}
        <div className="relative mt-8 grid grid-cols-[1fr_46%] items-center gap-2 lg:hidden">
          <div className="relative z-10">
            <Hero compact />
            <p className="mt-3 text-[13px] leading-snug text-muted">{TAGS.join(', ')}</p>
          </div>
          <div className="relative -mr-5 self-stretch">
            <img src="/images/hero-sports.jpg" alt="" className="h-full max-h-[180px] w-full object-cover object-left-top" />
            <div className="absolute inset-0 bg-gradient-to-t from-ink-900 via-transparent to-transparent" />
          </div>
        </div>

        <main className="mx-auto my-auto w-full max-w-[600px] py-10 lg:py-12">
          <Outlet />
        </main>

        <footer className="flex flex-col gap-2 text-sm text-muted sm:flex-row sm:items-center sm:justify-between">
          <p>© 2026 Bringit</p>
          <p>
            <Link to="/privasi" className="hover:text-white">Privasi</Link> <span className="mx-1">·</span>{' '}
            <Link to="/ketentuan" className="hover:text-white">Ketentuan</Link> <span className="mx-1">·</span>{' '}
            <a href="mailto:bantuan@bringit.id" className="hover:text-white">Bantuan</a>
          </p>
        </footer>
      </div>
    </div>
  );
}
