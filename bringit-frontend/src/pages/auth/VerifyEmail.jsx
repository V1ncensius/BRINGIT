import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { CheckCircle2, CircleAlert, MailCheck } from 'lucide-react';
import Button from '../../components/ui/Button';
import { authService } from '../../services/authService';

export default function VerifyEmail() {
  const [params] = useSearchParams();
  const token = params.get('token') || '';
  const [state, setState] = useState({ loading: true, success: false, message: '' });

  useEffect(() => {
    let active = true;
    if (!token) {
      setState({ loading: false, success: false, message: 'Tautan verifikasi tidak lengkap.' });
      return () => { active = false; };
    }
    authService.verifyEmail(token)
      .then((result) => active && setState({ loading: false, success: true, message: result.message }))
      .catch((error) => active && setState({ loading: false, success: false, message: error.message }))
      .catch(() => {});
    return () => { active = false; };
  }, [token]);

  const Icon = state.loading ? MailCheck : state.success ? CheckCircle2 : CircleAlert;
  return (
    <section className="mx-auto max-w-lg py-12 text-center">
      <Icon size={42} className={`mx-auto ${state.success ? 'text-brand' : state.loading ? 'text-muted' : 'text-danger'}`} />
      <h1 className="mt-5 text-2xl font-bold text-white">{state.loading ? 'Memverifikasi email…' : state.success ? 'Email terverifikasi' : 'Verifikasi belum berhasil'}</h1>
      <p className="mt-3 text-sm text-muted">{state.loading ? 'Mohon tunggu sebentar.' : state.message}</p>
      {!state.loading && <Link to="/masuk"><Button className="mt-6">Lanjut ke masuk</Button></Link>}
    </section>
  );
}
