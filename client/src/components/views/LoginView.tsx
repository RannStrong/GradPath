import React, { useState } from 'react';
import { AlertCircle, Eye, EyeOff } from 'lucide-react';
import { Card } from '../ui/Card';
import type { AuthUser } from '../../types/gradpath';
import { ApiError, gradpathApi, setToken } from '../../services/api';

interface DemoCredential {
  label: string;
  email: string;
  password: string;
}

const DEMO_ACCOUNTS: DemoCredential[] = [
  { label: 'Mahasiswa', email: 'nadia@gradpath.test', password: 'password' },
  { label: 'Dosen', email: 'hendra@gradpath.test', password: 'password' },
  { label: 'Kaprodi', email: 'kaprodi@gradpath.test', password: 'password' },
];

interface LoginViewProps {
  onLoginSuccess: (user: AuthUser) => void;
}

export function LoginView({ onLoginSuccess }: LoginViewProps) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const normalizedEmail = email.trim().toLowerCase();

    if (!normalizedEmail || !password) {
      setErrorMessage('Mohon masukkan email dan kata sandi Anda.');
      return;
    }

    setSubmitting(true);
    setErrorMessage('');

    try {
      const result = await gradpathApi.login(normalizedEmail, password);
      setToken(result.token);
      const user = await gradpathApi.me();
      onLoginSuccess(user);
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : 'Email atau kata sandi tidak sesuai. Silakan periksa kembali kredensial Anda.';
      setErrorMessage(message);
    } finally {
      setSubmitting(false);
    }
  };

  const handleFillDemo = (account: DemoCredential) => {
    setEmail(account.email);
    setPassword(account.password);
    setErrorMessage('');
  };

  return (
    <div className="min-h-screen bg-[#F5F7FA] flex flex-col items-center justify-center p-4 sm:p-6">
      <div className="w-full max-w-[420px]">
        <Card padding="lg">
          <div className="text-center mb-7">
            <img
              src="/assets/aistudio/gradpath-icon-logo.png"
              alt="Logo GradPath"
              className="h-14 w-auto mx-auto mb-3 object-contain"
            />
            <h1 className="text-xl font-bold tracking-tight text-[#0F2A5C]">GradPath</h1>
            <p className="text-sm text-slate-500 mt-1">Ajukan. Pantau. Selesaikan.</p>
          </div>

          <form onSubmit={handleSubmit} noValidate className="space-y-4">
            {errorMessage && (
              <div
                role="alert"
                className="flex items-start gap-2.5 p-3 rounded-[8px] bg-red-50 border border-red-200 text-xs text-red-700 leading-relaxed"
              >
                <AlertCircle className="w-4 h-4 text-red-600 shrink-0 mt-0.5" />
                <span>{errorMessage}</span>
              </div>
            )}

            <div>
              <label htmlFor="login-email" className="block text-xs font-semibold text-slate-700 mb-1.5">
                Email
              </label>
              <input
                id="login-email"
                type="email"
                autoComplete="email"
                value={email}
                onChange={(e) => {
                  setEmail(e.target.value);
                  if (errorMessage) setErrorMessage('');
                }}
                placeholder="nama@gradpath.test"
                className="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-colors"
              />
            </div>

            <div>
              <label htmlFor="login-password" className="block text-xs font-semibold text-slate-700 mb-1.5">
                Kata sandi
              </label>
              <div className="relative">
                <input
                  id="login-password"
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  value={password}
                  onChange={(e) => {
                    setPassword(e.target.value);
                    if (errorMessage) setErrorMessage('');
                  }}
                  placeholder="Masukkan kata sandi"
                  className="w-full pl-3.5 pr-10 py-2.5 text-sm bg-white border border-slate-200 rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-colors"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((prev) => !prev)}
                  className="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded text-slate-400 hover:text-slate-600 transition-colors"
                  aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
                >
                  {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                </button>
              </div>
            </div>

            <button
              type="submit"
              disabled={submitting}
              className="w-full py-2.5 px-4 text-sm font-semibold text-white bg-[#0F2A5C] hover:bg-[#163774] rounded-[8px] transition-colors cursor-pointer mt-2 disabled:opacity-60 disabled:cursor-not-allowed"
            >
              {submitting ? 'Memproses...' : 'Masuk'}
            </button>
          </form>

          <div className="mt-6 pt-5 border-t border-slate-100">
            <p className="text-[11px] font-medium text-slate-400 text-center mb-2.5">
              Isi cepat akun demo
            </p>
            <div className="grid grid-cols-3 gap-2">
              {DEMO_ACCOUNTS.map((acc) => (
                <button
                  key={acc.label}
                  type="button"
                  onClick={() => handleFillDemo(acc)}
                  className="py-1.5 px-2 text-xs font-medium text-slate-600 bg-slate-50 hover:bg-[#EFF6FF] hover:text-[#0F2A5C] border border-slate-200/80 rounded-[6px] transition-colors whitespace-nowrap"
                >
                  {acc.label}
                </button>
              ))}
            </div>
          </div>
        </Card>
      </div>
    </div>
  );
}
