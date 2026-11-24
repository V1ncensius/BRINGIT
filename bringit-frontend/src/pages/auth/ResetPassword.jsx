import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import Button from '../../components/ui/Button';
import { Input } from '../../components/ui/Field';
import { authService } from '../../services/authService';

export default function ResetPassword() {
  const [params] = useSearchParams();
  const token = params.get('token') || '';
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState('');
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);

  const submit = async (event) => {
    event.preventDefault();
    setError('');
    if (!token) return setError('Tautan atur ulang tidak lengkap. Minta tautan baru dari halaman masuk.');
    if (password !== confirm) return setError('Konfirmasi kata sandi tidak sama.');
    setBusy(true);
    try {
      const result = await authService.resetPassword(token, password);
      setDone(true);
      setError(result.message);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="mx-auto max-w-md py-8">
      <p className="eyebrow">Keamanan akun</p>
      <h1 className="mt-3 text-3xl font-bold text-white">Atur ulang kata sandi</h1>
      {done ? (
        <><p className="mt-4 text-sm text-muted">{error}</p><Link to="/masuk"><Button className="mt-6">Masuk ke BRINGIT</Button></Link></>
      ) : (
        <form onSubmit={submit} className="mt-7 space-y-5">
          <Input label="Kata sandi baru" type="password" autoComplete="new-password" value={password} onChange={(event) => setPassword(event.target.value)} hint="Minimal 8 karakter, termasuk huruf dan angka." />
          <Input label="Ulangi kata sandi baru" type="password" autoComplete="new-password" value={confirm} onChange={(event) => setConfirm(event.target.value)} />
          {error && <p role="alert" className="text-sm text-danger">{error}</p>}
          <Button type="submit" loading={busy} className="w-full">Simpan kata sandi</Button>
        </form>
      )}
    </section>
  );
}
