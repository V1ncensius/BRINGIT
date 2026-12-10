import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import Button from '../../components/ui/Button';
import { Input } from '../../components/ui/Field';
import { useToast } from '../../context/ToastContext';
import { authService } from '../../services/authService';

/** UC-02 Atur ulang kata sandi dengan kode 6 digit yang dikirim ke email. */
export default function ResetPassword() {
  const [params] = useSearchParams();
  const toast = useToast();
  const [form, setForm] = useState({ email: params.get('email') || '', code: '', password: '', confirm: '' });
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState('');
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);
  const [resending, setResending] = useState(false);

  const set = (key) => (event) => {
    const value = key === 'code' ? event.target.value.replace(/\D/g, '').slice(0, 6) : event.target.value;
    setForm((f) => ({ ...f, [key]: value }));
  };

  const submit = async (event) => {
    event.preventDefault();
    const errs = {};
    if (!/^\S+@\S+\.\S+$/.test(form.email.trim())) errs.email = 'Masukkan email yang valid.';
    if (!/^\d{6}$/.test(form.code)) errs.code = 'Masukkan 6 angka dari email.';
    if (!/^(?=.*[A-Za-z])(?=.*\d).{8,72}$/.test(form.password)) errs.password = 'Minimal 8 dan maksimal 72 karakter, termasuk huruf dan angka.';
    if (form.password !== form.confirm) errs.confirm = 'Konfirmasi kata sandi tidak sama.';
    setErrors(errs);
    setMessage('');
    if (Object.keys(errs).length) return;
    setBusy(true);
    try {
      const result = await authService.resetPassword(form.email.trim(), form.code, form.password);
      setDone(true);
      setMessage(result.message);
    } catch (requestError) {
      setErrors(requestError.errors || {});
      setMessage(requestError.message);
    } finally {
      setBusy(false);
    }
  };

  const resend = async () => {
    if (!/^\S+@\S+\.\S+$/.test(form.email.trim())) return setErrors({ email: 'Masukkan email yang valid.' });
    setResending(true);
    try {
      const result = await authService.forgotPassword(form.email.trim());
      toast(result.message, 'info');
      setForm((f) => ({ ...f, code: '' }));
      setErrors({});
      setMessage('');
    } catch (requestError) {
      toast(requestError.message, 'error');
    } finally {
      setResending(false);
    }
  };

  return (
    <section className="mx-auto max-w-md py-8">
      <h1 className="text-[40px] leading-none">Atur ulang kata sandi</h1>
      {done ? (
        <>
          <p className="mt-4 text-sm text-muted">{message}</p>
          <Link to="/masuk"><Button className="mt-6">Masuk ke BRINGIT</Button></Link>
        </>
      ) : (
        <>
          <p className="mt-3 text-sm text-muted">Masukkan kode 6 digit yang kami kirim ke email Anda. Kode berlaku 15 menit dan hangus setelah 5 kali salah.</p>
          <form onSubmit={submit} noValidate className="mt-7 space-y-5">
            <Input label="Email" type="email" autoComplete="email" value={form.email} onChange={set('email')} error={errors.email} />
            <Input
              label="Kode verifikasi"
              inputMode="numeric"
              autoComplete="one-time-code"
              placeholder="123456"
              value={form.code}
              onChange={set('code')}
              error={errors.code}
              className="tracking-[0.4em]"
            />
            <Input label="Kata sandi baru" type="password" autoComplete="new-password" value={form.password} onChange={set('password')} error={errors.password} hint="Minimal 8 dan maksimal 72 karakter, termasuk huruf dan angka." />
            <Input label="Ulangi kata sandi baru" type="password" autoComplete="new-password" value={form.confirm} onChange={set('confirm')} error={errors.confirm} />
            {message && !errors.code && <p role="alert" className="text-sm text-danger">{message}</p>}
            <Button type="submit" loading={busy} className="w-full">Simpan kata sandi</Button>
          </form>
          <p className="mt-6 text-sm text-muted">
            Tidak menerima kode? Periksa folder spam, atau{' '}
            <button type="button" onClick={resend} disabled={resending} className="font-semibold text-brand hover:underline disabled:opacity-60">
              {resending ? 'mengirim…' : 'kirim ulang kode'}
            </button>
            .
          </p>
        </>
      )}
    </section>
  );
}
