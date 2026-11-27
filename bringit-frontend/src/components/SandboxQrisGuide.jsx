import { QrCode } from 'lucide-react';

export const QRIS_SIMULATOR_URL = 'https://simulator.sandbox.midtrans.com/v2/qris/index';

/**
 * Panduan uji QRIS pada Midtrans Sandbox. QR Sandbox bukan QRIS sungguhan, sehingga
 * aplikasi e-wallet/m-banking asli tidak dapat membayarnya; pembayaran disimulasikan
 * lewat QRIS Simulator resmi Midtrans.
 */
export default function SandboxQrisGuide({ className = '' }) {
  return (
    <div className={`rounded-lg border border-ink-600 bg-ink-900 p-4 text-[13px] text-muted ${className}`}>
      <p className="flex items-center gap-2 font-medium text-white">
        <QrCode size={16} className="shrink-0" /> Cara uji bayar QRIS (Sandbox)
      </p>
      <p className="mt-2">
        QR di halaman Midtrans Sandbox <strong className="text-white">tidak bisa dipindai</strong> dengan GoPay, DANA, OVO, atau
        m-banking sungguhan. Gunakan simulator berikut:
      </p>
      <ol className="mt-2 list-decimal space-y-1 pl-5">
        <li>Di halaman checkout Midtrans, pilih <strong className="text-white">QRIS</strong> hingga kode QR tampil.</li>
        <li>Klik kanan gambar QR, lalu pilih <em>Salin alamat gambar</em> (Copy image address).</li>
        <li>
          Buka{' '}
          <a className="text-white underline" href={QRIS_SIMULATOR_URL} target="_blank" rel="noreferrer">QRIS Simulator Midtrans</a>, tempel
          alamat tersebut, klik <em>Scan QR</em>, lalu <em>Pay</em>.
        </li>
        <li>Kembali ke BRINGIT. Status pembayaran diperbarui otomatis, atau klik <em>Periksa status</em>.</li>
      </ol>
      <p className="mt-2">Di ponsel tanpa klik kanan: tekan lama gambar QR, lalu pilih <em>Salin alamat gambar</em>.</p>
    </div>
  );
}
