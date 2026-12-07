import { useEffect, useState } from 'react';
import { BadgeCheck, ChevronDown, Gavel, ShieldCheck, Sparkles } from 'lucide-react';
import Button from '../../components/ui/Button';
import Modal from '../../components/ui/Modal';
import StatCard from '../../components/ui/StatCard';
import { Input, Textarea } from '../../components/ui/Field';
import { EmptyState, ErrorState, LoadingBlock } from '../../components/ui/States';
import { useAsync, useAction } from '../../hooks/useAsync';
import { useToast } from '../../context/ToastContext';
import { adminService } from '../../services/adminService';
import { ROLE_LABEL } from '../../config/constants';
import { cx, dateShort, dayMonth, rupiah } from '../../lib/format';

/* ---------------- Ringkasan (FR-24) ---------------- */
export function AdminStats({ data }) {
  const s = data;
  const month = new Intl.DateTimeFormat('id-ID', { month: 'long' }).format(new Date());
  return (
    <section className="grid gap-4 sm:grid-cols-3">
      <StatCard
        loading={!s}
        label="Menunggu verifikasi"
        value={s && `${s.pending_count} akun`}
        note={s && `${s.pending_breakdown.team} tim · ${s.pending_breakdown.referee} wasit · ${s.pending_breakdown.photographer} fotografer`}
      />
      <StatCard loading={!s} label="Laporan konten" value={s?.report_count} note={s && `${s.high_priority} laporan prioritas tinggi · ${s.dispute_count} sengketa`} />
      <StatCard loading={!s} label={`Volume transaksi ${month}`} value={s && rupiah(s.volume_month)} note="Langganan premium & pemesanan jasa" />
    </section>
  );
}

/* ---------------- Verifikasi akun (FR-21) ---------------- */
export function VerificationPanel({ onChanged }) {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const list = useAsync(() => adminService.verifications(), []);
  const [sel, setSel] = useState(null);
  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState('');
  const requirementsReady = sel?.role === 'team' || (!!sel?.verification_requirements?.length && sel.verification_requirements.every((item) => item.submitted));

  const downloadDocument = async (file) => {
    if (!file?.id) return;
    const blob = await run(`document-${file.id}`, () => adminService.downloadVerificationFile(file.id));
    if (!blob) return;
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = file.file_name || `dokumen-verifikasi-${file.id}`;
    anchor.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  };

  useEffect(() => {
    if (list.data && (!sel || !list.data.some((x) => x.id === sel.id))) setSel(list.data[0] || null);
  }, [list.data, sel]);

  const decide = async (action) => {
    if (action !== 'approve' && !reason.trim()) return toast(action === 'request_info' ? 'Tuliskan data yang perlu dilengkapi.' : 'Tuliskan alasan penolakan.', 'error');
    const ok = await run(action, () => adminService.verify(sel.id, action, reason));
    if (ok) {
      setRejecting(false);
      setReason('');
      list.reload();
      onChanged?.();
    }
  };

  return (
    <section className="card card-pad">
      <div className="mb-5 flex items-baseline justify-between">
        <h2 className="card-title">Verifikasi akun</h2>
        <span className="text-[15px] text-muted">{list.data?.length ?? 0} menunggu</span>
      </div>
      {list.loading ? (
        <LoadingBlock rows={3} />
      ) : list.error ? (
        <ErrorState error={list.error} onRetry={list.reload} />
      ) : !list.data.length ? (
        <EmptyState icon={BadgeCheck} title="Semua akun sudah ditinjau" text="Pendaftar baru akan muncul di sini." />
      ) : (
        <>
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Nama</th>
                  <th>Peran</th>
                  <th>Dokumen</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                {list.data.map((u) => (
                  <tr key={u.id} className={sel?.id === u.id ? 'bg-ink-750/60' : ''}>
                    <td className="font-semibold text-white">{u.name}</td>
                    <td>{ROLE_LABEL[u.role]}</td>
                    <td>{u.document}</td>
                    <td>
                      <button onClick={() => setSel(u)} className="inline-flex items-center gap-1 text-brand hover:underline">
                        Tinjau
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {sel && (
            <div className="mt-5 flex flex-col gap-4 border-t border-ink-600 pt-5 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <p className="text-lg font-semibold text-white">
                  {sel.name} · {ROLE_LABEL[sel.role]}
                </p>
                <p className="mt-1 text-[13px] text-muted">
                  {sel.document} · {sel.city} · Diajukan {dayMonth(sel.created_at)}
                </p>
                {sel.note && <p className="mt-1 text-[13px] text-warn">Diminta melengkapi: {sel.note}</p>}
                <p className="mt-1 text-[13px] text-muted">{sel.email}</p>
                <p className={`mt-1 text-[13px] ${sel.email_verified ? 'text-brand' : 'text-danger'}`}>{sel.email_verified ? 'Email terverifikasi' : 'Email belum diverifikasi; persetujuan akun dikunci'}</p>
                {sel.role !== 'team' && <div className="mt-3 space-y-2">
                  {sel.verification_requirements?.map((item) => <p key={item.sport || 'portfolio'} className={`text-sm ${item.submitted ? 'text-ok' : 'text-danger'}`}>{sel.role === 'referee' ? `Sertifikat ${item.sport}` : 'Portofolio'}: {item.submitted ? 'sudah dikirim' : 'belum dikirim'}</p>)}
                  {sel.verification_files?.map((file) => <button key={file.id} type="button" onClick={() => downloadDocument(file)} disabled={!!busy} className="block text-sm text-brand hover:underline disabled:text-muted">Unduh {file.file_name}{file.sport_name ? ` · ${file.sport_name}` : ' · Portofolio'}</button>)}
                  {!sel.verification_files?.length && <p className="text-sm text-muted">Belum ada berkas verifikasi.</p>}
                </div>}
              </div>
              <div className="flex gap-2">
                <Button size="sm" className="px-4 py-2.5" onClick={() => decide('approve')} loading={busy === 'approve'} disabled={!!busy || !sel.email_verified || !requirementsReady}>
                  Verifikasi
                </Button>
                <Button size="sm" variant="secondary" className="px-4 py-2.5" onClick={() => setRejecting('request_info')} disabled={!!busy}>
                  Minta data
                </Button>
                <Button size="sm" variant="secondary" className="px-4 py-2.5" onClick={() => setRejecting('reject')} disabled={!!busy}>
                  Tolak
                </Button>
              </div>
            </div>
          )}
        </>
      )}
      <Modal
        open={!!rejecting}
        onClose={() => setRejecting(false)}
        title={rejecting === 'request_info' ? `Minta data tambahan dari ${sel?.name || ''}` : `Tolak verifikasi ${sel?.name || ''}`}
        footer={
          <>
            <button className="btn-secondary" onClick={() => setRejecting(false)}>Batal</button>
            <Button onClick={() => decide(rejecting || 'reject')} loading={busy === rejecting}>{rejecting === 'request_info' ? 'Kirim permintaan' : 'Kirim penolakan'}</Button>
          </>
        }
      >
        <Textarea
          label={rejecting === 'request_info' ? 'Data yang perlu dilengkapi' : 'Alasan penolakan'}
          rows={3}
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          placeholder="Contoh: foto lisensi tidak terbaca, mohon unggah ulang."
          hint={rejecting === 'request_info' ? 'Akun tetap menunggu verifikasi; pengguna diberi tahu lewat notifikasi.' : 'Penolakan bersifat final; alasan muncul saat pengguna mencoba masuk.'}
        />
      </Modal>
    </section>
  );
}

/* ---------------- Moderasi konten (FR-22) ---------------- */
export function ModerationPanel({ onChanged }) {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const list = useAsync(() => adminService.reports(), []);
  const [idx, setIdx] = useState(0);
  const items = list.data || [];
  const r = items[Math.min(idx, items.length - 1)];
  const canHideTarget = ['team', 'provider', 'match', 'review'].includes(r?.target_type) && Number(r?.target_id) > 0;
  const targetLabel = ({ team: 'profil tim', provider: 'profil penyedia', match: 'pertandingan', review: 'ulasan' })[r?.target_type] || 'konten';

  const downloadEvidence = async () => {
    const blob = await run('evidence', () => adminService.downloadReportEvidence(r.id), { success: null });
    if (!blob) return;
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = r.evidence_file_name || `bukti-${r.code}`;
    anchor.click();
    URL.revokeObjectURL(url);
  };

  const act = async (action) => {
    const ok = await run(action, () => adminService.moderate(r.id, action));
    if (ok) {
      setIdx(0);
      list.reload();
      onChanged?.();
    }
  };

  return (
    <section className="card card-pad">
      <div className="flex items-baseline justify-between gap-3">
        <h2 className="card-title">Moderasi konten</h2>
        {items.length > 1 && (
          <span className="text-[13px] text-muted">
            {Math.min(idx, items.length - 1) + 1} / {items.length}
          </span>
        )}
      </div>
      {list.loading ? (
        <div className="mt-5"><LoadingBlock rows={2} /></div>
      ) : !r ? (
        <EmptyState icon={ShieldCheck} title="Tidak ada laporan terbuka" />
      ) : (
        <>
          <span className={cx('mt-5', r.priority === 'high' ? 'badge-brand' : 'badge-neutral')}>{r.priority === 'high' ? 'Prioritas tinggi' : 'Prioritas normal'}</span>
          <h3 className="mt-4 text-lg font-semibold">{r.title}</h3>
          <p className="mt-3 text-[15px] text-muted">
            Laporan {r.code} · {r.reason}
          </p>
          <p className="mt-4 text-[15px] leading-relaxed text-zinc-100">“{r.excerpt}”</p>
          {r.evidence_file_name && (
            <button className="mt-3 text-sm font-medium text-brand underline underline-offset-4" onClick={downloadEvidence} disabled={!!busy}>
              Unduh bukti: {r.evidence_file_name}
            </button>
          )}
          <p className="mt-4 text-[13px] text-muted">
            Pelapor: {r.reporter} · {r.created_at}
          </p>
          <div className="divider my-5" />
          <div className="flex flex-wrap gap-3">
            <Button onClick={() => act('remove')} loading={busy === 'remove'} disabled={!!busy || !canHideTarget}>
              Sembunyikan {targetLabel}
            </Button>
            <Button variant="secondary" onClick={() => act('dismiss')} loading={busy === 'dismiss'} disabled={!!busy}>
              Abaikan
            </Button>
            {items.length > 1 && (
              <button className="btn-ghost" onClick={() => setIdx((i) => (i + 1) % items.length)}>
                Berikutnya
              </button>
            )}
          </div>
          <p className="mt-4 text-[13px] text-muted">{canHideTarget ? 'Konten sasaran akan disembunyikan dari pengguna.' : 'Laporan lama ini tidak terhubung ke konten sasaran; hanya dapat diabaikan.'} Keputusan dicatat dalam log moderasi.</p>
        </>
      )}
    </section>
  );
}

/* ---------------- Permintaan penghapusan data (NFR-12) ---------------- */
export function PrivacyRequestsPanel() {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const list = useAsync(() => adminService.privacyRequests(), []);
  const [selected, setSelected] = useState(null);
  const [reason, setReason] = useState('');
  const [confirm, setConfirm] = useState(false);
  const update = async (item, action, payload = {}) => {
    const result = await run(`${item.id}-${action}`, () => adminService.reviewPrivacyRequest(item.id, { action, ...payload }));
    if (result) { setConfirm(false); setSelected(null); setReason(''); list.reload(); }
  };
  return (
    <section className="card card-pad">
      <div className="mb-5 flex items-baseline justify-between gap-3"><h2 className="card-title">Permintaan hapus akun & data</h2><span className="text-sm text-muted">{list.data?.length ?? 0} menunggu</span></div>
      {list.loading ? <LoadingBlock rows={2} /> : list.error ? <ErrorState error={list.error} onRetry={list.reload} /> : !list.data?.length ? <EmptyState icon={ShieldCheck} title="Tidak ada permintaan terbuka" text="Permintaan penghapusan yang masuk akan ditinjau di sini." /> : (
        <ul className="divide-y divide-ink-600">
          {list.data.map((item) => <li key={item.id} className="py-5 first:pt-0 last:pb-0">
            <div className="flex flex-wrap items-start justify-between gap-3"><div><p className="font-semibold text-white">{item.name} · {ROLE_LABEL[item.role]}</p><p className="mt-1 text-sm text-muted">{item.email} · {item.code}</p><p className="mt-1 text-xs text-muted">Diajukan {dateShort(item.requested_at)} · {item.status === 'reviewing' ? 'Sedang ditinjau' : 'Diterima'}</p></div>{item.status === 'received' && <Button size="sm" variant="secondary" onClick={() => update(item, 'review')} loading={busy === `${item.id}-review`} disabled={!!busy}>Tandai ditinjau</Button>}</div>
            {selected?.id === item.id && <Textarea className="mt-4" label="Alasan penolakan" rows={2} value={reason} onChange={(event) => setReason(event.target.value)} placeholder="Wajib diisi jika permintaan ditolak." />}
            <div className="mt-4 flex flex-wrap gap-2"><Button size="sm" onClick={() => { setSelected(item); setConfirm(true); }} disabled={!!busy}>Setujui & hapus identitas</Button><Button size="sm" variant="secondary" onClick={() => { if (selected?.id !== item.id) { setSelected(item); setReason(''); } else if (!reason.trim()) toast('Tuliskan alasan penolakan.', 'error'); else update(item, 'reject', { reason }); }} loading={busy === `${item.id}-reject`} disabled={!!busy}>Tolak</Button></div>
          </li>)}
        </ul>
      )}
      <p className="mt-5 border-t border-ink-600 pt-4 text-xs leading-relaxed text-muted">Persetujuan mencabut sesi, menghapus pengenal langsung dan berkas verifikasi, serta menyamarkan label transaksi. Riwayat keuangan/sengketa yang harus diaudit tetap disimpan tanpa identitas langsung.</p>
      <Modal open={confirm} onClose={() => setConfirm(false)} title="Setujui penghapusan akun?" footer={<><button className="btn-secondary" onClick={() => setConfirm(false)}>Batal</button><Button onClick={() => selected && update(selected, 'approve')} loading={busy === `${selected?.id}-approve`}>Setujui & hapus identitas</Button></>}>
        <p className="text-sm leading-relaxed text-muted">Akun {selected?.name} akan kehilangan akses. Nama, email, nomor telepon, profil publik, dan dokumen verifikasi dihapus atau diganti penanda anonim. Aksi ini tidak dapat dibatalkan. Data transaksi/sengketa yang wajib diaudit akan dipertahankan secara tersamarkan.</p>
      </Modal>
    </section>
  );
}

/* ---------------- Sengketa hasil (FR-25) ---------------- */
export function DisputePanel({ onChanged }) {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const list = useAsync(() => adminService.disputes(), []);
  const [scores, setScores] = useState({});
  const [violations, setViolations] = useState({});
  const toggleViolation = (disputeId, teamId) =>
    setViolations((v) => {
      const cur = v[disputeId] || [];
      return { ...v, [disputeId]: cur.includes(teamId) ? cur.filter((x) => x !== teamId) : [...cur, teamId] };
    });

  const resolve = async (d) => {
    const s = scores[d.id] || { a: d.report_a?.score_a ?? '', b: d.report_a?.score_b ?? '' };
    if (s.a === '' || s.b === '') return toast('Isi skor keputusan.', 'error');
    const ok = await run(`r-${d.id}`, () => adminService.resolveDispute(d.id, { score_a: Number(s.a), score_b: Number(s.b), violation_team_ids: violations[d.id] || [] }));
    if (ok) {
      list.reload();
      onChanged?.();
    }
  };
  const askInfo = (d) => run(`i-${d.id}`, () => adminService.resolveDispute(d.id, { action: 'request_info' }));

  return (
    <section className="card card-pad">
      <div className="mb-5 flex items-baseline justify-between">
        <h2 className="card-title">Sengketa hasil pertandingan</h2>
        <span className="text-[15px] text-muted">{list.data?.length ?? 0} terbuka</span>
      </div>
      {list.loading ? (
        <LoadingBlock rows={2} />
      ) : !list.data?.length ? (
        <EmptyState icon={Gavel} title="Tidak ada sengketa terbuka" />
      ) : (
        <ul className="divide-y divide-ink-600">
          {list.data.map((d) => {
            const s = scores[d.id] || { a: d.report_a?.score_a ?? '', b: d.report_a?.score_b ?? '' };
            return (
              <li key={d.id} className="py-5 first:pt-0 last:pb-0">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                  <p className="text-lg font-semibold text-white">
                    {d.match.team_a} vs {d.match.team_b}
                  </p>
                  <span className="text-[13px] text-muted">
                    {d.code} · {d.match.code} · {dateShort(d.match.date)}
                  </span>
                </div>
                <p className="mt-2 text-[15px] text-muted">{d.description}</p>
                <div className="mt-3 grid gap-2 text-[15px] sm:grid-cols-2">
                  <p className="rounded-md bg-ink-750 px-3 py-2">
                    Laporan {d.match.team_a}: <b className="text-white">{d.report_a ? `${d.report_a.score_a}–${d.report_a.score_b}` : '—'}</b>
                  </p>
                  <p className="rounded-md bg-ink-750 px-3 py-2">
                    Laporan {d.match.team_b}: <b className="text-white">{d.report_b ? `${d.report_b.score_a}–${d.report_b.score_b}` : '—'}</b>
                  </p>
                </div>
                <div className="mt-4 flex flex-wrap items-end gap-3">
                  <div className="flex items-end gap-2">
                    <Input label="Skor A" inputMode="numeric" className="w-20" value={s.a} onChange={(e) => setScores({ ...scores, [d.id]: { ...s, a: e.target.value.replace(/\D/g, '') } })} />
                    <span className="pb-3 font-bold text-muted">:</span>
                    <Input label="Skor B" inputMode="numeric" className="w-20" value={s.b} onChange={(e) => setScores({ ...scores, [d.id]: { ...s, b: e.target.value.replace(/\D/g, '') } })} />
                  </div>
                  <Button onClick={() => resolve(d)} loading={busy === `r-${d.id}`} disabled={!!busy}>
                    Tetapkan hasil
                  </Button>
                  <Button variant="secondary" onClick={() => askInfo(d)} loading={busy === `i-${d.id}`} disabled={!!busy}>
                    Minta data tambahan
                  </Button>
                </div>
                <fieldset className="mt-3 flex flex-wrap items-center gap-4 text-[13px] text-muted">
                  <legend className="sr-only">Catat pelanggaran</legend>
                  <span>Catat pelanggaran (tim tetap menolak keputusan):</span>
                  {[
                    [d.match.team_a_id, d.match.team_a],
                    [d.match.team_b_id, d.match.team_b],
                  ].map(([id, name]) => (
                    <label key={id} className="inline-flex cursor-pointer items-center gap-2">
                      <input type="checkbox" checked={(violations[d.id] || []).includes(id)} onChange={() => toggleViolation(d.id, id)} />
                      {name}
                    </label>
                  ))}
                </fieldset>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}

/* ---------------- Paket langganan (FR-23) ---------------- */
export function PlanForm() {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const plans = useAsync(() => adminService.plans(), []);
  const [id, setId] = useState(null);
  const [f, setF] = useState(null);

  useEffect(() => {
    if (plans.data?.length) {
      const p = plans.data.find((x) => x.id === id) || plans.data[0];
      setId(p.id);
      setF({ name: p.name, price: String(p.price), duration_days: String(p.duration_days), active: p.active, features: p.features });
    }
  }, [plans.data, id]);

  if (!f) return <section className="card card-pad"><LoadingBlock rows={3} /></section>;
  const save = async () => (await run('plan', () => adminService.savePlan(id, { ...f, price: Number(f.price), duration_days: Number(f.duration_days) }))) && plans.reload();

  return (
    <section className="card card-pad">
      <div className="flex items-center justify-between gap-3">
        <h2 className="card-title">Paket langganan</h2>
        {plans.data.length > 1 && (
          <label className="relative inline-flex items-center text-sm text-muted">
            <select value={id} onChange={(e) => setId(Number(e.target.value))} className="cursor-pointer appearance-none bg-transparent pr-5 hover:text-white focus:outline-none" aria-label="Pilih paket">
              {plans.data.map((p) => (
                <option key={p.id} value={p.id} className="bg-ink-800">{p.name}</option>
              ))}
            </select>
            <ChevronDown size={14} className="pointer-events-none absolute right-0" />
          </label>
        )}
      </div>
      <div className="mt-5 space-y-4">
        <Input label="Nama paket" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
        <div className="grid grid-cols-2 gap-3">
          <Input label="Harga" inputMode="numeric" value={f.price ? rupiah(f.price) : ''} onChange={(e) => setF({ ...f, price: e.target.value.replace(/\D/g, '') })} />
          <Input label="Durasi" inputMode="numeric" value={f.duration_days ? `${f.duration_days} hari` : ''} onChange={(e) => setF({ ...f, duration_days: e.target.value.replace(/\D/g, '') })} />
        </div>
      </div>
      <div className="mt-4 flex items-center justify-between">
        <span className="text-[15px] text-muted">Status paket</span>
        <button onClick={() => setF({ ...f, active: !f.active })} className={f.active ? 'badge-ok px-2.5 py-1.5 text-[13px]' : 'badge-neutral px-2.5 py-1.5 text-[13px]'} aria-pressed={f.active}>
          {f.active ? 'Aktif' : 'Nonaktif'}
        </button>
      </div>
      <p className="mt-4 text-[13px] text-muted">{f.features}</p>
      <Button variant="secondary" className="mt-5" onClick={save} loading={busy === 'plan'}>
        Simpan paket
      </Button>
    </section>
  );
}

/* ---------------- Komisi & biaya (FR-23) ---------------- */
export function CommissionForm() {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const data = useAsync(() => adminService.commission(), []);
  const [f, setF] = useState(null);
  useEffect(() => {
    if (data.data) setF({ provider_commission: String(data.data.provider_commission), team_fee: String(data.data.team_fee) });
  }, [data.data]);
  if (!f) return <section className="card card-pad"><LoadingBlock rows={3} /></section>;
  const pc = Number(f.provider_commission) || 0;
  const tf = Number(f.team_fee) || 0;
  const ex = 350000;
  const save = () => run('com', () => adminService.saveCommission({ provider_commission: pc, team_fee: tf }));
  return (
    <section className="card card-pad">
      <h2 className="card-title">Komisi &amp; biaya</h2>
      <div className="mt-5 space-y-4">
        <Input label="Komisi penyedia jasa (%)" inputMode="numeric" value={f.provider_commission} onChange={(e) => setF({ ...f, provider_commission: e.target.value.replace(/[^\d.]/g, '') })} hint={`${pc}% dari tarif jasa`} />
        <Input label="Biaya layanan tim (%)" inputMode="numeric" value={f.team_fee} onChange={(e) => setF({ ...f, team_fee: e.target.value.replace(/[^\d.]/g, '') })} hint={`${tf}% dari tarif jasa`} />
      </div>
      <p className="mt-4 text-[13px] text-muted">
        Contoh tarif {rupiah(ex)}: penyedia menerima {rupiah(ex - (ex * pc) / 100)}; tim membayar {rupiah(ex + (ex * tf) / 100)}.
      </p>
      <p className="mt-3 text-[13px] text-muted">Perubahan berlaku hanya untuk pesanan baru.</p>
      <Button variant="secondary" className="mt-5" onClick={save} loading={busy === 'com'}>
        Simpan komisi
      </Button>
    </section>
  );
}

/* ---------------- Cabang olahraga (FR-26, NFR-14) ---------------- */
export function SportsPanel() {
  const toast = useToast();
  const [busy, run] = useAction(toast);
  const sports = useAsync(() => adminService.sports(), []);
  const [name, setName] = useState('');
  const add = async (e) => {
    e.preventDefault();
    if (!name.trim()) return toast('Nama cabang wajib diisi.', 'error');
    const ok = await run('add', () => adminService.addSport(name));
    if (ok) {
      setName('');
      sports.reload();
    }
  };
  const toggle = async (s) => (await run(`t-${s.id}`, () => adminService.toggleSport(s.id, !s.active))) && sports.reload();
  return (
    <section className="card card-pad">
      <h2 className="card-title">Cabang olahraga</h2>
      {sports.loading ? (
        <div className="mt-4"><LoadingBlock rows={3} /></div>
      ) : (
        <ul className="mt-2 divide-y divide-ink-600">
          {sports.data.map((s) => (
            <li key={s.id} className="flex items-center justify-between py-3.5">
              <span className={s.active ? 'text-zinc-100' : 'text-muted line-through'}>{s.name}</span>
              <button onClick={() => toggle(s)} disabled={!!busy} className={s.active ? 'badge-ok px-2.5 py-1.5 text-[13px] hover:opacity-80' : 'badge-neutral px-2.5 py-1.5 text-[13px] hover:opacity-80'} title={s.active ? 'Klik untuk menonaktifkan' : 'Klik untuk mengaktifkan'}>
                {s.active ? 'Aktif' : 'Nonaktif'}
              </button>
            </li>
          ))}
        </ul>
      )}
      <form onSubmit={add} className="mt-2 flex items-end gap-3">
        <Input label="Cabang baru" wrapClass="flex-1" placeholder="Nama olahraga" value={name} onChange={(e) => setName(e.target.value)} />
        <Button type="submit" variant="secondary" loading={busy === 'add'} className="mb-[3px]">
          Tambah
        </Button>
      </form>
    </section>
  );
}

/* ---------------- Laporan transaksi (FR-24) ---------------- */
export function downloadCSV(rows, filename = 'laporan-transaksi-bringit.csv') {
  const head = ['ID transaksi', 'Pengguna', 'Jenis', 'Metode', 'Total', 'Status', 'Tanggal'];
  // Cegah CSV/formula injection: sel yang diawali = + - @ tab/CR diberi awalan ' agar tidak dijalankan Excel.
  const esc = (v) => {
    let s = String(v ?? '');
    if (/^[=+\-@\t\r]/.test(s)) s = `'${s}`;
    return `"${s.replace(/"/g, '""')}"`;
  };
  const body = rows.map((r) => [r.code, r.user_label, r.type_label, r.method, r.amount, r.status_label, r.created_at].map(esc).join(','));
  const blob = new Blob([`﻿${[head.map(esc).join(','), ...body].join('\n')}`], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

const STATUS_OPTS = [
  ['', 'Semua status'],
  ['held', 'Dana ditahan'],
  ['success', 'Berhasil'],
  ['done', 'Selesai'],
  ['paid_out', 'Dibayarkan'],
  ['refunded', 'Dikembalikan'],
  ['failed', 'Gagal'],
  ['pending', 'Menunggu'],
];

export function TransactionsTable({ limit }) {
  const [type, setType] = useState('');
  const [status, setStatus] = useState('');
  const tx = useAsync(() => adminService.transactions({ type, status }), [type, status]);
  const rows = tx.data || [];
  const reportMonth = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(new Date());
  const shown = limit ? rows.slice(0, limit) : rows;
  const tone = (s) => (s === 'failed' ? 'text-danger' : s === 'refunded' || s === 'pending' ? 'text-muted' : 'text-brand');

  const chip = 'relative inline-flex items-center rounded bg-ink-700 text-[13px] font-semibold text-zinc-200';
  return (
    <section className="card card-pad">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="card-title">Laporan transaksi</h2>
        <span className="text-[15px] text-muted">{reportMonth}</span>
      </div>
      <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap gap-3">
          <label className={chip}>
            <select value={type} onChange={(e) => setType(e.target.value)} className="cursor-pointer appearance-none bg-transparent py-1.5 pl-2.5 pr-7 focus:outline-none" aria-label="Jenis transaksi">
              <option value="" className="bg-ink-800">Semua jenis</option>
              <option value="subscription" className="bg-ink-800">Langganan premium</option>
              <option value="booking" className="bg-ink-800">Pemesanan jasa</option>
            </select>
            <ChevronDown size={13} className="pointer-events-none absolute right-2" />
          </label>
          <label className={chip}>
            <select value={status} onChange={(e) => setStatus(e.target.value)} className="cursor-pointer appearance-none bg-transparent py-1.5 pl-2.5 pr-7 focus:outline-none" aria-label="Status transaksi">
              {STATUS_OPTS.map(([v, l]) => (
                <option key={v} value={v} className="bg-ink-800">{l}</option>
              ))}
            </select>
            <ChevronDown size={13} className="pointer-events-none absolute right-2" />
          </label>
        </div>
        <button onClick={() => downloadCSV(rows)} className="inline-flex items-center gap-1 text-[15px] text-brand hover:underline" disabled={!rows.length}>
          Unduh CSV
        </button>
      </div>
      <div className="mt-5">
        {tx.loading ? (
          <LoadingBlock rows={4} />
        ) : tx.error ? (
          <ErrorState error={tx.error} onRetry={tx.reload} />
        ) : !rows.length ? (
          <p className="py-6 text-center text-muted">Tidak ada transaksi untuk filter ini.</p>
        ) : (
          <div className="table-wrap">
            <table className="table min-w-[680px]">
              <thead>
                <tr>
                  <th>ID transaksi</th>
                  <th>Pengguna</th>
                  <th>Jenis</th>
                  <th>Total</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                {shown.map((t) => (
                  <tr key={t.id}>
                    <td className="font-semibold text-white">{t.code}</td>
                    <td>{t.user_label}</td>
                    <td>{t.type_label}</td>
                    <td>{rupiah(t.amount)}</td>
                    <td className={tone(t.status)}>{t.status_label}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
      <p className="mt-5 text-[13px] text-muted">
        Pembayaran direkonsiliasi melalui payment gateway{limit && rows.length > limit ? ` · Menampilkan ${limit} dari ${rows.length} transaksi` : ''}.
      </p>
    </section>
  );
}

/* ---------------- Model AI matchmaking (FR-28) ---------------- */
export const AI_FEATURE_LABEL = {
  elo_gap: 'Selisih ELO',
  level_diff: 'Selisih level',
  same_city: 'Satu kota',
  schedule_overlap: 'Kecocokan jadwal',
  accept_rate: 'Rasio menerima undangan',
  cancel_rate: 'Rasio membatalkan',
  violations: 'Catatan pelanggaran',
  activity: 'Keaktifan 90 hari',
  played_before: 'Pernah bertanding',
};
const pct = (v) => (v == null ? '-' : `${(v * 100).toFixed(1)}%`);

export function AiModelPanel() {
  const m = useAsync(() => adminService.mlModel(), []);
  if (m.loading) return <LoadingBlock rows={3} />;
  if (m.error) return <ErrorState error={m.error} onRetry={m.reload} />;
  const d = m.data;
  if (!d.active) {
    return (
      <div className="card">
        <EmptyState icon={Sparkles} title="Model AI belum aktif" text="Berkas model tidak ditemukan. Pencarian lawan memakai urutan ELO terdekat." />
      </div>
    );
  }
  const max = Math.max(...d.weights.map((w) => Math.abs(w.weight)), 0.001);
  return (
    <div className="space-y-6">
      <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Model Logistic Regression" value={`v${d.version}`} note={`${d.name} · ${d.library || ''}`} />
        <StatCard label="ROC-AUC (data uji)" value={d.metrics.roc_auc?.toFixed(3)} note={`Validasi silang 5-fold: ${d.metrics.cv_roc_auc?.toFixed(3)}`} />
        <StatCard label="Akurasi" value={pct(d.metrics.accuracy)} note={`Precision ${pct(d.metrics.precision)} · Recall ${pct(d.metrics.recall)}`} />
        <StatCard label="Data latih" value={`${d.training.rows} baris`} note={`${d.training.synthetic_rows} sintetis · ${d.training.real_rows} nyata · dilatih ${dateShort(d.trained_at.slice(0, 10))}`} />
      </section>
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <section className="card card-pad">
          <h2 className="card-title">Bobot fitur model</h2>
          <p className="mt-1 text-sm text-muted">Hijau menaikkan skor kecocokan, merah menurunkan. Panjang batang = kekuatan pengaruh.</p>
          <ul className="mt-5 space-y-3">
            {d.weights.map((w) => (
              <li key={w.feature} className="grid grid-cols-[150px_1fr_56px] items-center gap-3 text-sm">
                <span className="text-zinc-200">{AI_FEATURE_LABEL[w.feature] || w.feature}</span>
                <span className="h-2 rounded bg-ink-700">
                  <span className={cx('block h-2 rounded', w.weight >= 0 ? 'bg-ok' : 'bg-danger')} style={{ width: `${(Math.abs(w.weight) / max) * 100}%` }} />
                </span>
                <span className={cx('text-right tabular-nums', w.weight >= 0 ? 'text-ok' : 'text-danger')}>{w.weight > 0 ? '+' : ''}{w.weight.toFixed(2)}</span>
              </li>
            ))}
          </ul>
        </section>
        <section className="card card-pad">
          <h2 className="card-title">Perbandingan algoritma</h2>
          <p className="mt-1 text-sm text-muted">Diuji pada data yang sama. Logistic Regression dipilih karena akurat, ringan, dan dapat menjelaskan alasan rekomendasi.</p>
          <div className="table-wrap mt-4">
            <table className="table !min-w-0">
              <thead><tr><th>Algoritma</th><th className="text-right">ROC-AUC</th><th className="text-right">Akurasi</th></tr></thead>
              <tbody>
                {d.comparison.map((c) => (
                  <tr key={c.model}>
                    <td>{c.model}{c.model === 'Logistic Regression' && <span className="badge-brand ml-2">Dipakai</span>}</td>
                    <td className="text-right tabular-nums">{c.roc_auc.toFixed(3)}</td>
                    <td className="text-right tabular-nums">{pct(c.accuracy)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="divider my-5" />
          <h3 className="font-semibold text-white">Data nyata untuk pelatihan ulang</h3>
          <p className="mt-2 text-[15px] text-muted">
            {d.real_labeled} undangan sudah memiliki hasil ({d.real_accepted} diterima). Ekspor dengan <code className="text-zinc-200">php bin/export_matchmaking_dataset.php</code>, lalu jalankan ulang notebook <code className="text-zinc-200">ml/train.ipynb</code>.
          </p>
        </section>
      </div>
    </div>
  );
}
