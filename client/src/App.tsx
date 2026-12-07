import { Component, useCallback, useEffect, useState, type ReactNode } from 'react';
import type { AuthUser, Dosen, Pengajuan, ToastItem } from './types/gradpath';
import { ApiError, clearToken, getToken, gradpathApi, setUnauthorizedHandler } from './services/api';
import { LoginView } from './components/views/LoginView';
import { MahasiswaView } from './components/views/MahasiswaView';
import { DosenView } from './components/views/DosenView';
import { KaprodiView } from './components/views/KaprodiView';
import { UiStatesView } from './components/views/UiStatesView';
import { RequestDetailModal } from './components/modals/RequestDetailModal';
import { ToastContainer } from './components/ui/Toast';

class ErrorBoundary extends Component<{ children: ReactNode }, { hasError: boolean }> {
  constructor(props: { children: ReactNode }) {
    super(props);
    this.state = { hasError: false };
  }

  static getDerivedStateFromError(): { hasError: boolean } {
    return { hasError: true };
  }

  componentDidCatch(error: unknown) {
    console.error('GradPath UI error:', error);
  }

  render() {
    if (this.state.hasError) {
      return (
        <div className="min-h-screen bg-[#F5F7FA] flex items-center justify-center p-6">
          <div className="max-w-md w-full bg-white border border-slate-200 rounded-[12px] p-6 text-center shadow-sm">
            <h1 className="text-base font-semibold text-slate-900 mb-2">Terjadi kesalahan saat menampilkan halaman.</h1>
            <p className="text-sm text-slate-600 mb-5">Muat ulang atau masuk kembali.</p>
            <button
              type="button"
              onClick={() => window.location.reload()}
              className="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-white bg-[#0F2A5C] rounded-[8px] hover:bg-[#163774] transition-colors"
            >
              Muat ulang
            </button>
          </div>
        </div>
      );
    }

    return this.props.children;
  }
}

function AppContent() {
  const [currentUser, setCurrentUser] = useState<AuthUser | null>(null);
  const [authReady, setAuthReady] = useState(false);
  const [showUiStates, setShowUiStates] = useState(false);

  const [dosens, setDosens] = useState<Dosen[]>([]);
  const [pengajuans, setPengajuans] = useState<Pengajuan[]>([]);
  const [mahasiswaLoading, setMahasiswaLoading] = useState(false);
  const [mahasiswaError, setMahasiswaError] = useState<string | null>(null);
  const [dosenLoading, setDosenLoading] = useState(false);
  const [dosenError, setDosenError] = useState<string | null>(null);

  const [inspectRequest, setInspectRequest] = useState<Pengajuan | null>(null);
  const [toasts, setToasts] = useState<ToastItem[]>([]);

  const dismissToast = useCallback((id: string) => {
    setToasts((prev) => prev.filter((t) => t.id !== id));
  }, []);

  const addToast = useCallback((toast: Omit<ToastItem, 'id'>) => {
    const id = `${Date.now()}-${Math.random().toString(16).slice(2)}`;
    setToasts((prev) => [...prev, { ...toast, id }]);
    window.setTimeout(() => {
      setToasts((prev) => prev.filter((t) => t.id !== id));
    }, 4200);
  }, []);

  const handleAuthExpired = useCallback(() => {
    clearToken();
    setCurrentUser(null);
    addToast({ type: 'warning', title: 'Sesi berakhir', message: 'Silakan login kembali.' });
  }, [addToast]);

  useEffect(() => {
    setUnauthorizedHandler(handleAuthExpired);
    return () => setUnauthorizedHandler(null);
  }, [handleAuthExpired]);

  useEffect(() => {
    const token = getToken();
    if (!token) {
      setAuthReady(true);
      return;
    }

    gradpathApi
      .me()
      .then((user) => setCurrentUser(user))
      .catch(() => {
        clearToken();
        setCurrentUser(null);
      })
      .finally(() => setAuthReady(true));
  }, []);

  const loadMahasiswaData = useCallback(async () => {
    setMahasiswaLoading(true);
    setMahasiswaError(null);
    try {
      const [dosenRes, pengajuanRes] = await Promise.all([
        gradpathApi.listDosens(),
        gradpathApi.listPengajuans(),
      ]);
      setDosens(dosenRes.data);
      setPengajuans(pengajuanRes.data);
    } catch (err) {
      const message = err instanceof ApiError ? err.message : 'Gagal memuat data.';
      setMahasiswaError(message);
      addToast({
        type: 'error',
        title: 'Gagal memuat data',
        message,
        code: err instanceof ApiError ? err.code : undefined,
      });
    } finally {
      setMahasiswaLoading(false);
    }
  }, [addToast]);

  const loadDosenData = useCallback(async () => {
    setDosenLoading(true);
    setDosenError(null);
    try {
      const [dosenRes, pengajuanRes] = await Promise.all([
        gradpathApi.listDosens(),
        gradpathApi.listPengajuans(),
      ]);
      setDosens(dosenRes.data);
      setPengajuans(pengajuanRes.data);
    } catch (err) {
      const message = err instanceof ApiError ? err.message : 'Gagal memuat data.';
      setDosenError(message);
      addToast({
        type: 'error',
        title: 'Gagal memuat data',
        message,
        code: err instanceof ApiError ? err.code : undefined,
      });
    } finally {
      setDosenLoading(false);
    }
  }, [addToast]);

  useEffect(() => {
    if (currentUser?.role === 'mahasiswa') {
      void loadMahasiswaData();
    } else if (currentUser?.role === 'dosen') {
      void loadDosenData();
    }
  }, [currentUser, loadMahasiswaData, loadDosenData]);

  const handleLoginSuccess = (user: AuthUser) => {
    setCurrentUser(user);
    setShowUiStates(false);
  };

  const handleLogout = async () => {
    try {
      await gradpathApi.logout();
    } catch {
      clearToken();
    } finally {
      setCurrentUser(null);
      setShowUiStates(false);
      setInspectRequest(null);
      setDosens([]);
      setPengajuans([]);
      setMahasiswaError(null);
      setDosenError(null);
    }
  };

  const notWired = () => {
    addToast({ type: 'info', title: 'Belum terhubung', message: 'Aksi dashboard akan dihubungkan pada langkah berikutnya.' });
  };

  const handleSubmitRequest = async (payload: { dosenId: number; judul: string; deskripsi: string }) => {
    try {
      await gradpathApi.createPengajuan({
        dosen_id: payload.dosenId,
        judul: payload.judul,
        deskripsi: payload.deskripsi,
      });
      addToast({ type: 'success', title: 'Pengajuan terkirim', message: 'Pengajuan bimbingan berhasil dibuat.' });
      await loadMahasiswaData();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Pengajuan gagal', message: err.message, code: err.code });
        if (err.status === 409) {
          await loadMahasiswaData();
        }
      } else {
        addToast({ type: 'error', title: 'Pengajuan gagal', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  const handleCancelRequest = async (requestId: number) => {
    try {
      await gradpathApi.batalkanPengajuan(requestId);
      addToast({ type: 'success', title: 'Pengajuan dibatalkan', message: 'Pengajuan berhasil dibatalkan.' });
      await loadMahasiswaData();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Gagal membatalkan', message: err.message, code: err.code });
        if (err.status === 409) {
          await loadMahasiswaData();
        }
      } else {
        addToast({ type: 'error', title: 'Gagal membatalkan', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  const handleApproveRequest = async (requestId: number) => {
    try {
      await gradpathApi.setujuiPengajuan(requestId);
      addToast({ type: 'success', title: 'Pengajuan disetujui', message: 'Pengajuan bimbingan berhasil disetujui.' });
      await loadDosenData();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Gagal menyetujui', message: err.message, code: err.code });
        if (err.status === 409) {
          await loadDosenData();
        }
      } else {
        addToast({ type: 'error', title: 'Gagal menyetujui', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  const handleRejectRequest = async (requestId: number, alasan: string) => {
    try {
      await gradpathApi.tolakPengajuan(requestId, alasan);
      addToast({ type: 'success', title: 'Pengajuan ditolak', message: 'Pengajuan bimbingan berhasil ditolak.' });
      await loadDosenData();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Gagal menolak', message: err.message, code: err.code });
        if (err.status === 409) {
          await loadDosenData();
        }
      } else {
        addToast({ type: 'error', title: 'Gagal menolak', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  if (!authReady) {
    return <div className="min-h-screen bg-[#F5F7FA]" />;
  }

  if (showUiStates) {
    return <UiStatesView onTriggerToast={addToast} onBack={() => setShowUiStates(false)} />;
  }

  if (!currentUser) {
    return (
      <>
        <LoginView onLoginSuccess={handleLoginSuccess} />
        <ToastContainer toasts={toasts} onDismiss={dismissToast} />
      </>
    );
  }

  const currentDosen = currentUser.dosen_id
    ? dosens.find((d) => d.id === currentUser.dosen_id) ?? null
    : null;

  return (
    <>
      {currentUser.role === 'mahasiswa' && (
        <MahasiswaView
          currentUser={currentUser}
          dosens={dosens}
          pengajuans={pengajuans}
          isLoading={mahasiswaLoading}
          error={mahasiswaError}
          onRetry={() => void loadMahasiswaData()}
          onSubmitRequest={(payload) => void handleSubmitRequest(payload)}
          onCancelRequest={(requestId) => void handleCancelRequest(requestId)}
          onOpenUiStates={() => setShowUiStates(true)}
          onLogout={() => void handleLogout()}
        />
      )}

      {currentUser.role === 'dosen' && (
        <DosenView
          currentUser={currentUser}
          dosen={currentDosen}
          requests={pengajuans}
          isLoading={dosenLoading}
          error={dosenError}
          onRetry={() => void loadDosenData()}
          onApproveRequest={handleApproveRequest}
          onRejectRequest={handleRejectRequest}
          onInspectRequest={(request) => setInspectRequest(request)}
          onOpenUiStates={() => setShowUiStates(true)}
          onLogout={() => void handleLogout()}
        />
      )}

      {currentUser.role === 'kaprodi' && (
        <KaprodiView
          currentUser={currentUser}
          dosens={dosens}
          requests={pengajuans}
          isLoading={false}
          onApproveRequest={() => notWired()}
          onRejectRequest={() => notWired()}
          onCancelApproval={() => notWired()}
          onInspectRequest={(request) => setInspectRequest(request)}
          onOpenUiStates={() => setShowUiStates(true)}
          onLogout={() => void handleLogout()}
        />
      )}

      <RequestDetailModal request={inspectRequest} onClose={() => setInspectRequest(null)} />
      <ToastContainer toasts={toasts} onDismiss={dismissToast} />
    </>
  );
}

export default function App() {
  return (
    <ErrorBoundary>
      <AppContent />
    </ErrorBoundary>
  );
}
