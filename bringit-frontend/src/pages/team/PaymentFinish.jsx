import { useCallback, useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import PageHeader from '../../components/ui/PageHeader';
import Button from '../../components/ui/Button';
import { ErrorState, LoadingBlock } from '../../components/ui/States';
import { paymentService } from '../../services/paymentService';
import { rupiah } from '../../lib/format';
import SandboxQrisGuide from '../../components/SandboxQrisGuide';

const STATUS = {
  pending: 'Pembayaran masih menunggu konfirmasi Midtrans.',
  success: 'Pembayaran terverifikasi. Premium sudah aktif.',
  held: 'Pembayaran terverifikasi. Pesanan diteruskan kepada penyedia jasa.',
  failed: 'Pembayaran gagal atau kedaluwarsa. Transaksi tidak diproses.',
  refunded: 'Pembayaran dikembalikan.',
};

export default function PaymentFinish() {
  const [params] = useSearchParams();
  const paymentId = params.get('payment_id');
  const [payment, setPayment] = useState(null);
  const [error, setError] = useState(null);
  const [checking, setChecking] = useState(false);
  const [reopening, setReopening] = useState(false);

  const refresh = useCallback(async () => {
    if (!paymentId) return;
    setChecking(true);
    setError(null);
    try {
      setPayment(await paymentService.refresh(paymentId));
    } catch (e) {
      setError(e);
    } finally {
      setChecking(false);
    }
  }, [paymentId]);

  const reopen = async () => {
    setReopening(true);
    setError(null);
    try {
      const checkout = await paymentService.reopen(paymentId);
      if (checkout?.redirect_url) window.location.assign(checkout.redirect_url);
      else setError(new Error('Tautan checkout baru tidak tersedia.'));
    } catch (e) {
      setError(e);
    } finally {
      setReopening(false);
    }
  };

  useEffect(() => { refresh(); }, [refresh]);
  useEffect(() => {
    if (!payment || payment.status !== 'pending') return undefined;
    const timer = window.setTimeout(refresh, 5000);
    return () => window.clearTimeout(timer);
  }, [payment, refresh]);

  if (!paymentId) return <ErrorState error="ID transaksi Midtrans tidak ditemukan." />;
  if (error && !payment) return <ErrorState error={error} onRetry={refresh} />;
  if (!payment) return <LoadingBlock rows={3} />;

  const nextUrl = payment.booking_type === 'subscription' ? '/tim/premium' : '/tim/jasa?tab=pesanan';
  const heading = payment.status === 'success' || payment.status === 'held' ? 'Pembayaran terverifikasi' : 'Status pembayaran';

  return (
    <>
      <PageHeader title={heading} subtitle={STATUS[payment.status] || 'Status pembayaran sedang diperbarui.'} />
      <section className="card card-pad mt-6 max-w-2xl">
        <dl className="space-y-3 text-sm">
          <div className="flex justify-between gap-4"><dt className="text-muted">Kode transaksi</dt><dd className="text-white">{payment.code}</dd></div>
          <div className="flex justify-between gap-4"><dt className="text-muted">Jumlah</dt><dd className="text-white">{rupiah(payment.amount)}</dd></div>
          <div className="flex justify-between gap-4"><dt className="text-muted">Status Midtrans</dt><dd className="text-white">{payment.gateway_status || 'Menunggu pembayaran'}</dd></div>
        </dl>
        {error && <p className="mt-4 text-sm text-danger">Status belum dapat diperbarui. Coba periksa lagi.</p>}
        <div className="mt-6 flex flex-wrap gap-3">
          <Button variant="secondary" onClick={refresh} loading={checking}>Periksa status</Button>
          {payment.status === 'pending' && payment.gateway_status === 'not_started' && (
            <Button onClick={reopen} loading={reopening}>Buka ulang checkout</Button>
          )}
          <Link className="btn-primary" to={nextUrl}>Lanjut ke BRINGIT</Link>
        </div>
        {payment.status === 'pending' && payment.gateway_status === 'not_started' && (
          <p className="mt-4 text-sm text-muted">Belum ada metode pembayaran yang diproses Midtrans. Jika sesi checkout tadi kedaluwarsa atau tertutup, buka ulang checkout untuk mencoba kembali.</p>
        )}
        {payment.status === 'pending' && <SandboxQrisGuide className="mt-5" />}
      </section>
    </>
  );
}
