import { useCallback, useEffect, useState } from 'react';
import type { AuthUser, Dosen, Pengajuan, ToastItem } from './types/gradpath';
import { ApiError, clearToken, getToken, gradpathApi, setUnauthorizedHandler } from './services/api';
import { LoginView } from './components/views/LoginView';
import { MahasiswaView } from './components/views/MahasiswaView';
import { DosenView } from './components/views/DosenView';
import { KaprodiView } from './components/views/KaprodiView';
import { UiStatesView } from './components/views/UiStatesView';
import { RequestDetailModal } from './components/modals/RequestDetailModal';
import { ToastContainer } from './components/ui/Toast';

export default function App() {
  const [currentUser, setCurrentUser] = useState<AuthUser | null>(null);
  const [authReady, setAuthReady] = useState(false);
  const [showUiStates, setShowUiStates] = useState(false);

  const [dosens, setDosens] = useState<Dosen[]>([]);
  const [pengajuans, setPengajuans] = useState<Pengajuan[]>([]);
  const [mahasiswaLoading, setMahasiswaLoading] = useState(false);
  const [mahasiswaError, setMahasiswaError] = useState<string | null>(null);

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

  useEffect(() => {
    if (currentUser?.role === 'mahasiswa') {
      void loadMahasiswaData();
    }
  }, [currentUser, loadMahasiswaData]);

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
          isLoading={false}
          onApproveRequest={() => notWired()}
          onRejectRequest={() => notWired()}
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
