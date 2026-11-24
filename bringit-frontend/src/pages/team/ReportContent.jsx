import { useRef, useState } from 'react';
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { ArrowLeft, BriefcaseBusiness, CalendarDays, FileText, ShieldCheck, Star, Upload, Users, X } from 'lucide-react';
import PageHeader from '../../components/ui/PageHeader';
import Button from '../../components/ui/Button';
import { Select, Textarea } from '../../components/ui/Field';
import { useAction } from '../../hooks/useAsync';
import { useToast } from '../../context/ToastContext';
import { adminService } from '../../services/adminService';
import { cx } from '../../lib/format';

const TYPES = [
  { id: 'team', label: 'Tim', Icon: Users },
  { id: 'provider', label: 'Penyedia', Icon: BriefcaseBusiness },
  { id: 'match', label: 'Pertandingan', Icon: CalendarDays },
  { id: 'review', label: 'Ulasan', Icon: Star },
];
const REASONS = ['Spam atau penipuan', 'Pelecehan', 'Konten tidak pantas', 'Lainnya'];

export default function ReportContent() {
  const [params] = useSearchParams();
  const location = useLocation();
  const navigate = useNavigate();
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const inputRef = useRef(null);
  const [reason, setReason] = useState('');
  const [detail, setDetail] = useState('');
  const [evidence, setEvidence] = useState(null);
  const targetType = TYPES.some((item) => item.id === params.get('type')) ? params.get('type') : 'team';
  const targetId = Number(params.get('id')) || 0;
  const context = location.state || {};
  const selected = TYPES.find((item) => item.id === targetType) || TYPES[0];
  const hasTarget = targetId > 0;

  const submit = async () => {
    if (!hasTarget) return toast('Buka formulir laporan dari konten yang ingin dilaporkan.', 'error');
    if (!reason || detail.trim().length < 10) return toast('Pilih alasan dan jelaskan laporan minimal 10 karakter.', 'error');
    const form = new FormData();
    form.set('target_type', targetType);
    form.set('target_id', String(targetId));
    form.set('reason', reason);
    form.set('excerpt', detail.trim());
    if (evidence) form.set('evidence', evidence);
    const result = await run('submit', () => adminService.submitReport(form), { success: null });
    if (result) {
      toast('Laporan dikirim ke admin untuk ditinjau.', 'success');
      navigate(-1);
    }
  };

  const chooseEvidence = (event) => {
    const file = event.target.files?.[0] || null;
    if (file && file.size > 5 * 1024 * 1024) {
      toast('Ukuran bukti maksimal 5 MB.', 'error');
      event.target.value = '';
      return;
    }
    if (file && !['application/pdf', 'image/jpeg', 'image/png'].includes(file.type)) {
      toast('Bukti harus berupa PDF, JPG, atau PNG.', 'error');
      event.target.value = '';
      return;
    }
    setEvidence(file);
  };

  return (
    <>
      <button type="button" onClick={() => navigate(-1)} className="mb-4 inline-flex items-center gap-2 text-sm text-muted hover:text-white">
        <ArrowLeft size={17} /> Kembali
      </button>
      <PageHeader title={`Laporkan ${selected.label.toLowerCase()}`} subtitle="Bantu menjaga Bringit tetap aman dan sportif." />
      <p className="-mt-2 text-xs font-semibold uppercase tracking-[0.12em] text-brand">Keamanan komunitas</p>

      <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        {TYPES.map(({ id, label, Icon }) => (
          <div key={id} className={cx('flex h-12 items-center justify-center gap-2 rounded-lg border text-sm font-medium', id === targetType ? 'border-brand bg-brand-soft text-brand' : 'border-ink-600 bg-ink-800 text-zinc-300')}>
            <Icon size={17} /> {label}
          </div>
        ))}
      </div>

      <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <section className="card p-5 sm:p-6">
          <h2 className="card-title">Konten yang dilaporkan</h2>
          <div className="mt-4 rounded-lg border border-ink-600 bg-ink-850 p-4">
            <p className="font-semibold text-white">{context.targetTitle || `${selected.label} #${targetId || '—'}`}</p>
            {context.targetMeta && <p className="mt-2 text-sm text-muted">{context.targetMeta}</p>}
            {context.targetExcerpt && <p className="mt-3 line-clamp-3 text-sm leading-relaxed text-zinc-300">“{context.targetExcerpt}”</p>}
            {!hasTarget && <p className="mt-2 text-sm text-warn">Pilih tautan Laporkan pada konten yang ingin kamu laporkan.</p>}
          </div>

          <div className="mt-5 space-y-4">
            <Select label="Alasan laporan *" value={reason} onChange={(event) => setReason(event.target.value)}>
              <option value="">Pilih alasan ⌄</option>
              {REASONS.map((item) => <option key={item}>{item}</option>)}
            </Select>
            <Textarea label="Keterangan tambahan *" rows={4} maxLength={1000} value={detail} onChange={(event) => setDetail(event.target.value)} placeholder="Jelaskan bagian yang bermasalah dan apa yang terjadi." />
            <p className="-mt-2 text-right text-xs text-muted">{detail.length} / 1.000 karakter</p>
            <div>
              <label className="label">Bukti pendukung (opsional)</label>
              <input ref={inputRef} type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" onChange={chooseEvidence} className="sr-only" />
              {evidence ? (
                <div className="flex items-center gap-3 rounded-lg border border-ink-600 bg-ink-850 p-3">
                  <FileText size={19} className="text-brand" />
                  <span className="min-w-0 flex-1 truncate text-sm text-zinc-200">{evidence.name}</span>
                  <button type="button" onClick={() => { setEvidence(null); if (inputRef.current) inputRef.current.value = ''; }} className="text-muted hover:text-white" aria-label="Hapus bukti"><X size={18} /></button>
                </div>
              ) : (
                <button type="button" onClick={() => inputRef.current?.click()} className="flex h-12 w-full items-center justify-center gap-2 rounded-lg border border-ink-600 bg-ink-850 text-sm font-medium text-zinc-200 hover:border-ink-500">
                  <Upload size={17} /> Tambah bukti
                </button>
              )}
              <p className="mt-2 text-xs text-muted">PDF, JPG, atau PNG · maksimal 5 MB. Jangan sertakan kata sandi atau data pribadi sensitif.</p>
            </div>
            <div className="flex flex-col gap-3 pt-1 sm:flex-row">
              <Button onClick={submit} loading={busy === 'submit'} disabled={!hasTarget || !reason || detail.trim().length < 10 || !!busy}>
                Kirim laporan
              </Button>
              <Button variant="secondary" onClick={() => navigate(-1)} disabled={!!busy}>Batal</Button>
            </div>
            <p className="text-xs text-muted">Pilih alasan dan isi keterangan minimal 10 karakter untuk mengirim laporan.</p>
          </div>
        </section>

        <aside className="card card-pad self-start">
          <div className="flex items-center gap-2 text-warn"><ShieldCheck size={19} /><h2 className="font-semibold text-white">Laporan bukan pembatalan</h2></div>
          <p className="mt-3 text-sm leading-relaxed text-muted">Pelaporan konten tidak membatalkan pesanan dan tidak membuka sengketa pembayaran.</p>
          <h3 className="mt-5 font-semibold text-white">Apa yang terjadi berikutnya?</h3>
          <ol className="mt-3 list-inside list-decimal space-y-2 text-sm leading-relaxed text-zinc-300">
            <li>Laporan diterima untuk ditinjau admin.</li>
            <li>Admin meninjau konteks dan bukti.</li>
            <li>Tindakan mengikuti hasil peninjauan.</li>
          </ol>
          <p className="mt-5 border-t border-ink-600 pt-4 text-xs leading-relaxed text-muted">Mengirim laporan tidak otomatis menyembunyikan konten atau menjamin penghapusan.</p>
        </aside>
      </div>
    </>
  );
}
