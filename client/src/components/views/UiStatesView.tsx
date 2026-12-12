import { useState } from 'react';
import { ArrowLeft, Bell } from 'lucide-react';
import { ToastItem } from '../../types/gradpath';
import { Card, CardHeader } from '../ui/Card';
import { ToastAlert } from '../ui/Toast';
import { TableSkeleton } from '../ui/TableSkeleton';
import { EmptyState } from '../ui/EmptyState';

interface UiStatesViewProps {
  onTriggerToast: (toast: Omit<ToastItem, 'id'>) => void;
  onBack: () => void;
}

const PRESET_TOASTS: Array<{
  label: string;
  toast: ToastItem;
}> = [
  {
    label: 'Tampilkan Toast 409 KUOTA_PENUH',
    toast: {
      id: 'preview-quota-full',
      type: 'error',
      title: 'Persetujuan Gagal',
      code: '409 KUOTA_PENUH',
      message: 'Kuota dosen sudah penuh. Pengajuan tidak dapat disetujui.',
    },
  },
  {
    label: 'Tampilkan Toast 409 SUDAH_DIPUTUSKAN',
    toast: {
      id: 'preview-already-decided',
      type: 'warning',
      title: 'Status Sudah Berubah',
      code: '409 SUDAH_DIPUTUSKAN',
      message: 'Pengajuan ini sudah diputuskan oleh pihak lain.',
    },
  },
  {
    label: 'Tampilkan Toast Konflik Sementara',
    toast: {
      id: 'preview-temp-conflict',
      type: 'warning',
      title: 'Konflik Sementara',
      message: 'Terjadi konflik sementara, silakan coba lagi.',
    },
  },
];

export function UiStatesView({ onTriggerToast, onBack }: UiStatesViewProps) {
  const [tableState, setTableState] = useState<'loading' | 'empty'>('loading');

  return (
    <div className="min-h-screen bg-[#F5F7FA] text-slate-900 flex flex-col">
      {/* Top Bar */}
      <header className="h-16 bg-white border-b border-slate-200/80 sticky top-0 z-30">
        <div className="max-w-[1200px] mx-auto h-full px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
          <div className="flex items-center gap-4">
            <img
              src="/assets/aistudio/gradpath-primary-logo.png"
              alt="GradPath"
              className="h-8 sm:h-9 w-auto object-contain"
            />
          </div>

          <button
            type="button"
            onClick={onBack}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-[8px] transition-colors whitespace-nowrap"
          >
            <ArrowLeft className="w-3.5 h-3.5" />
            <span>Kembali ke Aplikasi</span>
          </button>
        </div>
      </header>

      <main className="flex-1 py-8 px-4 sm:px-6 lg:px-8">
        <div className="max-w-[1200px] mx-auto space-y-8">
          <div>
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
              Komponen & Status UI GradPath
            </h1>
            <p className="text-sm text-slate-500 mt-1">
              Komponen dapat digunakan ulang untuk notifikasi galat konflik, kerangka muat tabel,
              dan keadaan kosong.
            </p>
          </div>

          {/* 1, 2, 3: REUSABLE TOAST ALERTS */}
          <Card>
            <CardHeader
              title="1-3. Komponen Notifikasi Toast"
              description="Klik tombol uji untuk menampilkan toast mengambang atau lihat tampilan komponen secara langsung di bawah ini."
            />

            <div className="mt-5 grid grid-cols-1 lg:grid-cols-3 gap-4">
              {PRESET_TOASTS.map(({ label, toast }) => (
                <div key={toast.id} className="flex flex-col justify-between gap-3">
                  <ToastAlert
                    toast={toast}
                    onDismiss={() => {}}
                    className="shadow-sm flex-1"
                  />
                  <button
                    type="button"
                    onClick={() =>
                      onTriggerToast({
                        type: toast.type,
                        title: toast.title,
                        code: toast.code,
                        message: toast.message,
                      })
                    }
                    className="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-[#0F2A5C] bg-[#EFF6FF] hover:bg-[#DBEAFE] rounded-[8px] transition-colors whitespace-nowrap"
                  >
                    <Bell className="w-3.5 h-3.5" />
                    <span>{label}</span>
                  </button>
                </div>
              ))}
            </div>
          </Card>

          {/* 4: TABLE LOADING SKELETON */}
          <section className="space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h2 className="text-lg font-bold text-slate-900 tracking-tight">
                  4. Loading Skeleton Tabel
                </h2>
                <p className="text-sm text-slate-500 mt-0.5">
                  Ditampilkan saat data pengajuan sedang diambil dari server.
                </p>
              </div>

              <div className="inline-flex items-center gap-1 p-1 bg-white border border-slate-200 rounded-[8px] self-start sm:self-auto">
                <button
                  type="button"
                  onClick={() => setTableState('loading')}
                  className={`px-3 py-1.5 text-xs font-medium rounded-[6px] transition-colors ${
                    tableState === 'loading'
                      ? 'bg-[#0F2A5C] text-white'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  Loading Skeleton
                </button>
                <button
                  type="button"
                  onClick={() => setTableState('empty')}
                  className={`px-3 py-1.5 text-xs font-medium rounded-[6px] transition-colors ${
                    tableState === 'empty'
                      ? 'bg-[#0F2A5C] text-white'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  Empty State
                </button>
              </div>
            </div>

            <Card padding="none" className="overflow-hidden">
              {tableState === 'loading' ? (
                <TableSkeleton
                  columns={['Mahasiswa', 'Dosen tujuan', 'Judul', 'Status', 'Aksi']}
                  rows={4}
                />
              ) : (
                <EmptyState title="Belum ada pengajuan" />
              )}
            </Card>
          </section>

          {/* 5: DEDICATED EMPTY STATE */}
          <section className="space-y-3">
            <div>
              <h2 className="text-lg font-bold text-slate-900 tracking-tight">
                5. Empty State (&ldquo;Belum ada pengajuan&rdquo;)
              </h2>
              <p className="text-sm text-slate-500 mt-0.5">
                Ditampilkan ketika belum ada data pengajuan atau hasil filter kosong.
              </p>
            </div>

            <Card padding="none">
              <EmptyState title="Belum ada pengajuan" />
            </Card>
          </section>
        </div>
      </main>
    </div>
  );
}
