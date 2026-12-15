import { Component, useCallback, useEffect, useState, type ReactNode } from 'react';
import type { AuthUser, Dosen, PaginationMeta, Pengajuan, RequestStatus, ToastItem } from './types/gradpath';
import { ApiError, clearToken, getToken, gradpathApi, setUnauthorizedHandler } from './services/api';
import { LoginView } from './components/views/LoginView';
import { MahasiswaView } from './components/views/MahasiswaView';
import { DosenView } from './components/views/DosenView';
import { KaprodiView } from './components/views/KaprodiView';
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

  const [dosens, setDosens] = useState<Dosen[]>([]);
  const [pengajuans, setPengajuans] = useState<Pengajuan[]>([]);
  const [mahasiswaLoading, setMahasiswaLoading] = useState(false);
  const [mahasiswaError, setMahasiswaError] = useState<string | null>(null);
  const [dosenLoading, setDosenLoading] = useState(false);
  const [dosenError, setDosenError] = useState<string | null>(null);

  const [kaprodiDosens, setKaprodiDosens] = useState<Dosen[]>([]);
  const [kaprodiPengajuans, setKaprodiPengajuans] = useState<Pengajuan[]>([]);
  const [kaprodiMeta, setKaprodiMeta] = useState<PaginationMeta | null>(null);
  const [kaprodiLoading, setKaprodiLoading] = useState(false);
  const [kaprodiError, setKaprodiError] = useState<string | null>(null);
  const [kaprodiPage, setKaprodiPage] = useState(1);
  const [kaprodiStatusFilter, setKaprodiStatusFilter] = useState<'semua' | RequestStatus>('semua');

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

  const loadKaprodiData = useCallback(async (page: number, statusFilter: 'semua' | RequestStatus) => {
    setKaprodiLoading(true);
    setKaprodiError(null);
    try {
      const [dosenRes, pengajuanRes] = await Promise.all([
        gradpathApi.listDosens(),
        gradpathApi.listPengajuans({
          page,
          status: statusFilter === 'semua' ? undefined : statusFilter,
        }),
      ]);
      setKaprodiDosens(dosenRes.data);
      setKaprodiPengajuans(pengajuanRes.data);
      const m = pengajuanRes.meta;
      setKaprodiMeta({
        current_page: m?.current_page ?? page,
        per_page: m?.per_page ?? 15,
        total: m?.total ?? pengajuanRes.data.length,
        last_page: m?.last_page ?? 1,
      });
    } catch (err) {
      const message = err instanceof ApiError ? err.message : 'Gagal memuat data.';
      setKaprodiError(message);
      addToast({
        type: 'error',
        title: 'Gagal memuat data',
        message,
        code: err instanceof ApiError ? err.code : undefined,
      });
    } finally {
      setKaprodiLoading(false);
    }
  }, [addToast]);

  useEffect(() => {
    if (currentUser?.role === 'mahasiswa') {
      void loadMahasiswaData();
    } else if (currentUser?.role === 'dosen') {
      void loadDosenData();
    }
  }, [currentUser, loadMahasiswaData, loadDosenData]);

  useEffect(() => {
    if (currentUser?.role === 'kaprodi') {
      void loadKaprodiData(kaprodiPage, kaprodiStatusFilter);
    }
  }, [currentUser, kaprodiPage, kaprodiStatusFilter, loadKaprodiData]);

  const handleLoginSuccess = (user: AuthUser) => {
    setCurrentUser(user);
  };

  const handleLogout = async () => {
    try {
      await gradpathApi.logout();
    } catch {
      clearToken();
    } finally {
      setCurrentUser(null);
      setInspectRequest(null);
      setDosens([]);
      setPengajuans([]);
      setMahasiswaError(null);
      setDosenError(null);
      setKaprodiDosens([]);
      setKaprodiPengajuans([]);
      setKaprodiMeta(null);
      setKaprodiError(null);
      setKaprodiPage(1);
      setKaprodiStatusFilter('semua');
    }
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

  const reloadKaprodi = useCallback(async () => {
    await loadKaprodiData(kaprodiPage, kaprodiStatusFilter);
  }, [loadKaprodiData, kaprodiPage, kaprodiStatusFilter]);

  const handleKaprodiApprove = async (requestId: number) => {
    try {
      await gradpathApi.setujuiPengajuan(requestId);
      addToast({ type: 'success', title: 'Pengajuan disetujui', message: 'Pengajuan bimbingan berhasil disetujui.' });
      await reloadKaprodi();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Gagal menyetujui', message: err.message, code: err.code });
        if (err.status === 409) {
          await reloadKaprodi();
        }
      } else {
        addToast({ type: 'error', title: 'Gagal menyetujui', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  const handleKaprodiReject = async (requestId: number, alasan: string) => {
    try {
      await gradpathApi.tolakPengajuan(requestId, alasan);
      addToast({ type: 'success', title: 'Pengajuan ditolak', message: 'Pengajuan bimbingan berhasil ditolak.' });
      await reloadKaprodi();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Gagal menolak', message: err.message, code: err.code });
        if (err.status === 409) {
          await reloadKaprodi();
        }
      } else {
        addToast({ type: 'error', title: 'Gagal menolak', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  const handleKaprodiCancelApproval = async (requestId: number, alasan: string) => {
    try {
      await gradpathApi.batalkanPersetujuan(requestId, alasan);
      addToast({ type: 'success', title: 'Persetujuan dibatalkan', message: 'Persetujuan bimbingan berhasil dibatalkan.' });
      await reloadKaprodi();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Gagal membatalkan persetujuan', message: err.message, code: err.code });
        if (err.status === 409) {
          await reloadKaprodi();
        }
      } else {
        addToast({ type: 'error', title: 'Gagal membatalkan persetujuan', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  const handleKaprodiUpdateQuota = async (dosenId: number, kuota: number) => {
    try {
      await gradpathApi.updateDosenKuota(dosenId, kuota);
      addToast({ type: 'success', title: 'Kuota diperbarui', message: 'Kuota dosen berhasil diperbarui.' });
      await reloadKaprodi();
    } catch (err) {
      if (err instanceof ApiError) {
        addToast({ type: 'error', title: 'Gagal mengubah kuota', message: err.message, code: err.code });
        if (err.status === 409) {
          await reloadKaprodi();
        }
      } else {
        addToast({ type: 'error', title: 'Gagal mengubah kuota', message: 'Terjadi kesalahan pada jaringan.' });
      }
    }
  };

  const handleKaprodiStatusFilterChange = (value: 'semua' | RequestStatus) => {
    setKaprodiStatusFilter(value);
    setKaprodiPage(1);
  };

  const handleKaprodiPageChange = (page: number) => {
    setKaprodiPage(page);
  };

  if (!authReady) {
    return <div className="min-h-screen bg-[#F5F7FA]" />;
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
          onLogout={() => void handleLogout()}
        />
      )}

      {currentUser.role === 'kaprodi' && (
        <KaprodiView
          currentUser={currentUser}
          dosens={kaprodiDosens}
          requests={kaprodiPengajuans}
          meta={kaprodiMeta}
          isLoading={kaprodiLoading}
          error={kaprodiError}
          statusFilter={kaprodiStatusFilter}
          onStatusFilterChange={handleKaprodiStatusFilterChange}
          onPageChange={handleKaprodiPageChange}
          onRetry={() => void reloadKaprodi()}
          onApproveRequest={handleKaprodiApprove}
          onRejectRequest={handleKaprodiReject}
          onCancelApproval={handleKaprodiCancelApproval}
          onUpdateQuota={handleKaprodiUpdateQuota}
          onInspectRequest={(request) => setInspectRequest(request)}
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
