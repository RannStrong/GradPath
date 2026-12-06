import { useCallback, useEffect, useState } from 'react';
import type { AuthUser, Dosen, Pengajuan, ToastItem } from './types/gradpath';
import { ApiError, clearToken, gradpathApi, getToken, setUnauthorizedHandler } from './services/api';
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

  const [dosens] = useState<Dosen[]>([]);
  const [pengajuans] = useState<Pengajuan[]>([]);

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

  const handleLoginSuccess = (user: AuthUser) => {
    setCurrentUser(user);
    setShowUiStates(false);
  };

  const handleLogout = async () => {
    try {
      await gradpathApi.logout();
    } catch {
      // Tetap bersihkan sesi lokal agar pengguna bisa keluar.
      clearToken();
    } finally {
      setCurrentUser(null);
      setShowUiStates(false);
      setInspectRequest(null);
    }
  };

  const notWired = () => {
    addToast({ type: 'info', title: 'Belum terhubung', message: 'Aksi dashboard akan dihubungkan pada langkah berikutnya.' });
  };

  if (!authReady) {
    return <div className="min-h-screen bg-[#F5F7FA]" />;
  }

  if (showUiStates) {
    return (
      <UiStatesView
        onTriggerToast={addToast}
        onBack={() => setShowUiStates(false)}
      />
    );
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
          onSubmitRequest={() => notWired()}
          onCancelRequest={() => notWired()}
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
