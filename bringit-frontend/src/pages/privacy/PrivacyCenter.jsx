import { Link } from 'react-router-dom';
import { Download, FileJson, ShieldCheck, Trash2 } from 'lucide-react';
import PageHeader from '../../components/ui/PageHeader';
import Button from '../../components/ui/Button';
import { ErrorState, LoadingBlock } from '../../components/ui/States';
import { useAction, useAsync } from '../../hooks/useAsync';
import { useToast } from '../../context/ToastContext';
import { privacyService } from '../../services/privacyService';

const statusLabel = { received: 'Diterima', reviewing: 'Sedang ditinjau', completed: 'Selesai', rejected: 'Ditolak' };

function saveJson(data) {
  const file = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
  const url = URL.createObjectURL(file);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = `bringit-data-${new Date().toISOString().slice(0, 10)}.json`;
  anchor.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export default function PrivacyCenter() {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const requests = useAsync(() => privacyService.requests(), []);
  const exportData = async () => {
    const requested = await run('export', () => privacyService.request('export'), { success: null });
    if (!requested) return;
    const data = await run('download', () => privacyService.exportData(), { success: null });
    if (data) {
      saveJson(data);
      toast('Salinan data Bringit berhasil diunduh.', 'success');
      requests.reload();
    }
  };

  return (
    <>
      <p className="mb-2 text-xs font-semibold uppercase tracking-[0.12em] text-brand">Privasi dan keamanan</p>
      <PageHeader title="Privasi & data pribadi" subtitle="Kelola salinan data dan permintaan yang terkait dengan akun Bringit." />
      <div className="grid gap-5 lg:grid-cols-2">
        <section className="card card-pad">
          <div className="flex items-center gap-3"><FileJson className="text-brand" size={22} /><h2 className="card-title">Ekspor data pribadi</h2></div>
          <p className="mt-3 text-sm leading-relaxed text-muted">Unduh salinan JSON dari informasi akun, profil, aktivitas pesanan, ulasan, dan notifikasi yang terkait dengan akunmu.</p>
          <Button className="mt-5" onClick={exportData} loading={busy === 'export' || busy === 'download'} disabled={!!busy}><Download size={17} /> Minta & unduh data</Button>
        </section>
        <section className="card card-pad">
          <div className="flex items-center gap-3"><Trash2 className="text-warn" size={22} /><h2 className="card-title">Penghapusan akun & data</h2></div>
          <p className="mt-3 text-sm leading-relaxed text-muted">Kirim permintaan untuk ditinjau. Pengajuan tidak langsung menghapus akun; catatan transaksi atau sengketa dapat memerlukan masa penyimpanan.</p>
          <Link to="/akun/hapus-data" className="btn-secondary mt-5 inline-flex items-center gap-2"><ShieldCheck size={17} /> Ajukan penghapusan</Link>
        </section>
      </div>
      <section className="card card-pad mt-5">
        <h2 className="card-title">Status permintaan</h2>
        {requests.loading ? <LoadingBlock rows={2} /> : requests.error ? <ErrorState error={requests.error} onRetry={requests.reload} /> : !requests.data?.length ? <p className="mt-3 text-sm text-muted">Belum ada permintaan data.</p> : (
          <ul className="mt-4 divide-y divide-ink-600">
            {requests.data.map((item) => <li key={item.code} className="flex flex-wrap justify-between gap-3 py-3 text-sm"><span className="text-zinc-200">{item.request_type === 'export' ? 'Ekspor data' : 'Penghapusan akun'} · {item.code}</span><span className="badge-neutral">{statusLabel[item.status] || item.status}</span></li>)}
          </ul>
        )}
      </section>
      <p className="mt-5 flex items-start gap-2 text-xs leading-relaxed text-muted"><ShieldCheck size={15} className="mt-0.5 shrink-0" /> Naskah Kebijakan Privasi resmi belum dipublikasikan. Riwayat legal dan masa retensi data tetap mengikuti kebijakan resmi setelah diterbitkan.</p>
    </>
  );
}
