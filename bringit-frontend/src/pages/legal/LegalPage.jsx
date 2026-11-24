import { Link } from 'react-router-dom';
import { ArrowLeft, FileText, ShieldCheck } from 'lucide-react';

export default function LegalPage({ type = 'privacy' }) {
  const privacy = type === 'privacy';
  const title = privacy ? 'Kebijakan Privasi' : 'Ketentuan Layanan';
  return (
    <main className="min-h-screen bg-ink-900 px-4 py-8 text-zinc-100 sm:px-6 sm:py-12">
      <div className="mx-auto max-w-3xl">
        <Link to="/masuk" className="inline-flex items-center gap-2 text-sm text-muted hover:text-white"><ArrowLeft size={17} /> Kembali</Link>
        <header className="mt-8">
          <div className="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.12em] text-brand">
            {privacy ? <ShieldCheck size={16} /> : <FileText size={16} />} Dokumen Bringit
          </div>
          <h1 className="text-3xl font-bold sm:text-4xl">{title}</h1>
          <p className="mt-3 text-muted">Informasi resmi yang berlaku untuk pengguna Bringit.</p>
        </header>
        <section className="card card-pad mt-8">
          <h2 className="card-title">Naskah resmi sedang disiapkan</h2>
          <p className="mt-3 text-[15px] leading-relaxed text-muted">
            Bringit belum menerbitkan {privacy ? 'Kebijakan Privasi' : 'Ketentuan Layanan'} resmi. Kami tidak mengganti dokumen ini dengan ketentuan sementara. Silakan kembali setelah naskah resmi tersedia.
          </p>
          {privacy && <Link to="/akun/privasi" className="btn-primary mt-5 inline-flex">Buka kontrol data pribadi</Link>}
        </section>
      </div>
    </main>
  );
}
