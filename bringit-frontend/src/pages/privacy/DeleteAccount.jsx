import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, ShieldAlert } from 'lucide-react';
import PageHeader from '../../components/ui/PageHeader';
import Button from '../../components/ui/Button';
import { Input } from '../../components/ui/Field';
import { useAction } from '../../hooks/useAsync';
import { useToast } from '../../context/ToastContext';
import { privacyService } from '../../services/privacyService';

export default function DeleteAccount() {
  const [password, setPassword] = useState('');
  const [confirmed, setConfirmed] = useState(false);
  const toast = useToast();
  const navigate = useNavigate();
  const [busy, run] = useAction(toast);
  const submit = async () => {
    const result = await run('delete', () => privacyService.request('deletion', password), { success: null });
    if (result) {
      toast(result.message || 'Permintaan penghapusan dikirim untuk ditinjau.', 'success');
      navigate('/akun/privasi');
    }
  };
  return (
    <>
      <Link to="/akun/privasi" className="mb-4 inline-flex items-center gap-2 text-sm text-muted hover:text-white"><ArrowLeft size={17} /> Kembali ke kontrol privasi</Link>
      <p className="mb-2 text-xs font-semibold uppercase tracking-[0.12em] text-brand">Privasi dan keamanan</p>
      <PageHeader title="Hapus akun & data" subtitle="Ajukan permintaan penghapusan akun untuk ditinjau tim Bringit." />
      <section className="card card-pad max-w-2xl">
        <div className="notice"><ShieldAlert size={19} className="mt-0.5 shrink-0" /><span>Pengajuan ini tidak menghapus akun secara langsung. Tim akan meninjau kewajiban pesanan, transaksi, sengketa, dan catatan yang wajib dipertahankan.</span></div>
        <ul className="mt-5 list-inside list-disc space-y-2 text-sm leading-relaxed text-zinc-300">
          <li>Akses akun tetap aktif selama peninjauan.</li>
          <li>Permintaan dapat memerlukan verifikasi tambahan.</li>
          <li>Status permintaan dapat dilihat di halaman kontrol data pribadi.</li>
        </ul>
        <Input label="Kata sandi untuk konfirmasi identitas" type="password" autoComplete="current-password" wrapClass="mt-5" value={password} onChange={(event) => setPassword(event.target.value)} />
        <label className="mt-4 flex cursor-pointer items-start gap-3 text-sm text-zinc-300"><input type="checkbox" checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} className="mt-1 accent-orange-500" /> Saya memahami bahwa ini adalah permintaan peninjauan, bukan penghapusan langsung.</label>
        <Button variant="secondary" className="mt-5 border-danger text-danger" onClick={submit} disabled={!password || !confirmed || !!busy} loading={busy === 'delete'}>Kirim permintaan penghapusan</Button>
      </section>
    </>
  );
}
