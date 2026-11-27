import { useEffect, useState } from 'react';
import { Lock, QrCode } from 'lucide-react';
import Modal from './ui/Modal';
import Button from './ui/Button';
import SummaryRow from './ui/SummaryRow';
import { rupiah } from '../lib/format';
import { paymentService } from '../services/paymentService';
import { USE_MOCK } from '../services/apiClient';

/**
 * Pembayaran sandbox diproses melalui API yang sama dengan transaksi checkout.
 * Hasil simulasi dicatat di backend agar status subscription/booking ikut berubah.
 */
export default function PaymentModal({ checkout, onClose, onResult }) {
  const [busy, setBusy] = useState(null);
  const payment = checkout?.payment;
  const sandbox = USE_MOCK || checkout?.redirect_url?.startsWith('/');

  useEffect(() => {
    if (checkout && !sandbox && checkout.redirect_url) window.location.assign(checkout.redirect_url);
  }, [checkout, sandbox]);
  if (!sandbox) return null;

  const simulate = async (status) => {
    setBusy(status);
    try {
      const res = await paymentService.simulate(payment.id, status);
      onResult(res.status === 'failed' ? 'failed' : 'success', res);
    } catch (e) {
      onResult('error', e);
    } finally {
      setBusy(null);
    }
  };

  return (
    <Modal
      open={!!checkout}
      onClose={() => onResult('pending')}
      title="Pembayaran"
      footer={
        <>
          <Button variant="secondary" onClick={() => simulate('failed')} loading={busy === 'failed'} disabled={!!busy}>
            Batalkan pembayaran
          </Button>
          <Button onClick={() => simulate('success')} loading={busy === 'success'} disabled={!!busy}>
            Bayar {payment ? rupiah(payment.amount) : ''}
          </Button>
        </>
      }
    >
      {payment && (
        <div className="space-y-5">
          <div className="notice">
            <Lock size={18} className="mt-0.5 shrink-0" />
            <span className="text-sm">
              Mode simulasi lokal: transaksi demo dicatat oleh mock/backend sandbox dan tidak mengirim uang sungguhan. Jangan gunakan mode ini untuk pembayaran produksi.
            </span>
          </div>
          <div className="grid place-items-center rounded-lg border border-ink-600 bg-ink-900 py-6">
            <QrCode size={96} className="text-zinc-200" aria-hidden="true" />
            <p className="mt-2 text-xs text-muted">Ilustrasi, bukan kode QR yang bisa dipindai. Gunakan tombol Bayar di bawah.</p>
            <p className="mt-3 text-sm text-muted">{payment.method} · {payment.code}</p>
          </div>
          <div>
            <SummaryRow label="Untuk" value={payment.booking_code} />
            <SummaryRow label="Metode" value={payment.method} />
            <div className="divider my-2" />
            <SummaryRow label="Total" value={rupiah(payment.amount)} strong />
          </div>
          <p className="text-[13px] text-muted">Menutup jendela ini menyimpan transaksi sebagai “menunggu pembayaran” dan dapat dilanjutkan nanti.</p>
        </div>
      )}
    </Modal>
  );
}
