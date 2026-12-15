import { useState } from 'react';
import { AlertCircle, AlertTriangle, Check, ChevronLeft, ChevronRight, LogOut, X } from 'lucide-react';
import type { AuthUser, Dosen, Pengajuan, PaginationMeta, RequestStatus } from '../../types/gradpath';
import { Card } from '../ui/Card';
import { QuotaProgress } from '../ui/QuotaProgress';
import { StatusBadge } from '../ui/StatusBadge';
import { Modal } from '../ui/Modal';
import { EmptyState } from '../ui/EmptyState';
import { TableSkeleton } from '../ui/TableSkeleton';

interface KaprodiViewProps {
  currentUser: AuthUser;
  dosens: Dosen[];
  requests: Pengajuan[];
  meta: PaginationMeta | null;
  isLoading: boolean;
  error: string | null;
  statusFilter: 'semua' | RequestStatus;
  onStatusFilterChange: (value: 'semua' | RequestStatus) => void;
  onPageChange: (page: number) => void;
  onRetry: () => void;
  onApproveRequest: (requestId: number) => Promise<void>;
  onRejectRequest: (requestId: number, alasan: string) => Promise<void>;
  onCancelApproval: (requestId: number, alasan: string) => Promise<void>;
  onUpdateQuota: (dosenId: number, kuota: number) => Promise<void>;
  onInspectRequest: (request: Pengajuan) => void;
  onLogout: () => void;
}

const STATUS_FILTERS: Array<{ value: 'semua' | RequestStatus; label: string }> = [
  { value: 'semua', label: 'Semua' },
  { value: 'diajukan', label: 'Diajukan' },
  { value: 'disetujui', label: 'Disetujui' },
  { value: 'ditolak', label: 'Ditolak' },
  { value: 'dibatalkan', label: 'Dibatalkan' },
];

function formatDate(value: string | null): string {
  if (!value) return '-';
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return value;
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

export function KaprodiView({
  currentUser,
  dosens,
  requests,
  meta,
  isLoading,
  error,
  statusFilter,
  onStatusFilterChange,
  onPageChange,
  onRetry,
  onApproveRequest,
  onRejectRequest,
  onCancelApproval,
  onUpdateQuota,
  onInspectRequest,
  onLogout,
}: KaprodiViewProps) {
  const [approveTarget, setApproveTarget] = useState<Pengajuan | null>(null);
  const [rejectTarget, setRejectTarget] = useState<Pengajuan | null>(null);
  const [cancelTarget, setCancelTarget] = useState<Pengajuan | null>(null);
  const [quotaTarget, setQuotaTarget] = useState<Dosen | null>(null);
  const [quotaValue, setQuotaValue] = useState('');
  const [quotaError, setQuotaError] = useState('');
  const [rejectNote, setRejectNote] = useState('');
  const [rejectError, setRejectError] = useState('');
  const [cancelNote, setCancelNote] = useState('');
  const [cancelError, setCancelError] = useState('');
  const [submitting, setSubmitting] = useState<'approve' | 'reject' | 'cancel' | 'quota' | null>(null);

  const closeApproveModal = () => {
    if (submitting) return;
    setApproveTarget(null);
  };

  const closeRejectModal = () => {
    if (submitting) return;
    setRejectTarget(null);
    setRejectNote('');
    setRejectError('');
  };

  const closeCancelModal = () => {
    if (submitting) return;
    setCancelTarget(null);
    setCancelNote('');
    setCancelError('');
  };

  const openQuotaModal = (dosen: Dosen) => {
    setQuotaTarget(dosen);
    setQuotaValue(String(dosen.kuota));
    setQuotaError('');
  };

  const closeQuotaModal = () => {
    if (submitting) return;
    setQuotaTarget(null);
    setQuotaValue('');
    setQuotaError('');
  };

  const confirmUpdateQuota = async () => {
    if (!quotaTarget || submitting) return;
    const parsed = Number(quotaValue);
    if (!Number.isInteger(parsed) || parsed < 1) {
      setQuotaError('Kuota harus berupa angka bulat minimal 1.');
      return;
    }
    setSubmitting('quota');
    try {
      await onUpdateQuota(quotaTarget.id, parsed);
      setQuotaTarget(null);
      setQuotaValue('');
      setQuotaError('');
    } finally {
      setSubmitting(null);
    }
  };

  const confirmApprove = async () => {
    if (!approveTarget || submitting) return;
    setSubmitting('approve');
    try {
      await onApproveRequest(approveTarget.id);
      setApproveTarget(null);
    } finally {
      setSubmitting(null);
    }
  };

  const confirmReject = async () => {
    if (!rejectTarget || submitting) return;
    if (!rejectNote.trim()) {
      setRejectError('Alasan penolakan wajib diisi.');
      return;
    }
    setSubmitting('reject');
    try {
      await onRejectRequest(rejectTarget.id, rejectNote.trim());
      setRejectTarget(null);
      setRejectNote('');
      setRejectError('');
    } finally {
      setSubmitting(null);
    }
  };

  const confirmCancel = async () => {
    if (!cancelTarget || submitting) return;
    if (!cancelNote.trim()) {
      setCancelError('Alasan pembatalan wajib diisi.');
      return;
    }
    setSubmitting('cancel');
    try {
      await onCancelApproval(cancelTarget.id, cancelNote.trim());
      setCancelTarget(null);
      setCancelNote('');
      setCancelError('');
    } finally {
      setSubmitting(null);
    }
  };

  const canPrev = (meta?.current_page ?? 1) > 1;
  const canNext = (meta?.current_page ?? 1) < (meta?.last_page ?? 1);

  return (
    <div className="min-h-screen bg-[#F5F7FA] flex flex-col font-sans text-slate-900">
      <header className="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div className="max-w-[1200px] mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
          <div className="flex items-center min-w-0">
            <img src="/assets/aistudio/gradpath-icon-logo.png" alt="Logo GradPath" className="h-9 w-auto object-contain shrink-0" />
          </div>
          <div className="flex items-center gap-3 sm:gap-4 shrink-0">
            <div className="text-right hidden sm:block">
              <p className="text-sm font-medium text-slate-900 truncate max-w-[260px]">{currentUser.nama}</p>
              <p className="text-xs text-slate-500 mt-0.5">Kaprodi</p>
            </div>
            <div className="h-8 w-px bg-slate-200 hidden sm:block" aria-hidden="true"></div>
            <button type="button" onClick={onLogout} className="inline-flex items-center gap-2 px-2.5 sm:px-3 py-2 text-sm font-medium text-slate-600 hover:text-slate-900 hover:bg-slate-50 rounded-[8px] transition-colors">
              <LogOut className="w-4 h-4" />
              <span className="hidden sm:inline">Keluar</span>
            </button>
          </div>
        </div>
      </header>

      <main className="flex-1 py-8 px-4 sm:px-6 lg:px-8">
        <div className="max-w-[1200px] mx-auto space-y-8">
          <div>
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Dashboard Kaprodi</h1>
            <p className="text-sm text-slate-500 mt-0.5">Pantau kuota dosen dan kelola pengajuan bimbingan mahasiswa.</p>
          </div>

          {error && (
            <div role="alert" className="flex items-start justify-between gap-3 p-4 rounded-[8px] bg-red-50 border border-red-200 text-sm text-red-700">
              <div className="flex items-start gap-2.5">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                <span>{error}</span>
              </div>
              <button type="button" onClick={onRetry} className="shrink-0 text-sm font-medium text-red-700 underline underline-offset-2">Coba lagi</button>
            </div>
          )}

          <section aria-labelledby="section-kuota-dosen">
            <div className="mb-4">
              <h2 id="section-kuota-dosen" className="text-base sm:text-lg font-semibold text-slate-900 tracking-tight">Kuota Dosen</h2>
              <p className="text-sm text-slate-500 mt-0.5">Ringkasan kuota bimbingan per dosen (data server).</p>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
              {isLoading && dosens.length === 0 ? (
                Array.from({ length: 3 }).map((_, i) => (
                  <Card key={i} className="h-full animate-pulse">
                    <div className="h-4 w-40 bg-slate-200 rounded mb-3" />
                    <div className="h-3 w-28 bg-slate-100 rounded mb-4" />
                    <div className="h-2 w-full bg-slate-100 rounded" />
                  </Card>
                ))
              ) : dosens.length === 0 ? (
                <Card className="md:col-span-2 xl:col-span-3">
                  <p className="text-sm text-slate-500">Belum ada data dosen.</p>
                </Card>
              ) : (
                dosens.map((dosen) => {
                  const isFull = dosen.sisa_kuota <= 0;
                  return (
                    <Card key={dosen.id} className="h-full">
                      <div className="flex items-start justify-between gap-3 mb-4">
                        <div className="min-w-0">
                          <h3 className="text-sm font-semibold text-slate-900 leading-snug">{dosen.nama}</h3>
                          <p className="text-xs text-slate-500 mt-1 leading-relaxed">NIDN <span className="font-mono tabular-nums">{dosen.nidn}</span></p>
                        </div>
                        {isFull ? (
                          <span className="shrink-0 inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-red-50 text-red-700 border border-red-200 whitespace-nowrap">Penuh</span>
                        ) : (
                          <span className="shrink-0 inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">Tersedia</span>
                        )}
                      </div>
                      <QuotaProgress filled={dosen.terisi} quota={dosen.kuota} />
                      <div className="mt-4 pt-3 border-t border-slate-100 flex justify-end">
                        <button
                          type="button"
                          disabled={submitting !== null}
                          onClick={() => openQuotaModal(dosen)}
                          className="inline-flex items-center px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-[6px] hover:bg-slate-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                          Ubah kuota
                        </button>
                      </div>
                    </Card>
                  );
                })
              )}
            </div>
          </section>

          <section aria-labelledby="section-semua-pengajuan">
            <div className="mb-4">
              <h2 id="section-semua-pengajuan" className="text-base sm:text-lg font-semibold text-slate-900 tracking-tight">Semua Pengajuan</h2>
              <p className="text-sm text-slate-500 mt-0.5">Daftar pengajuan bimbingan seluruh mahasiswa.</p>
            </div>

            <Card padding="none" className="overflow-hidden">
              <div className="p-4 sm:p-5 border-b border-slate-200 bg-white flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div className="flex flex-wrap gap-2">
                  {STATUS_FILTERS.map((filter) => (
                    <button
                      key={filter.value}
                      type="button"
                      onClick={() => onStatusFilterChange(filter.value)}
                      className={`px-3 py-1.5 text-xs font-medium rounded-[6px] border transition-colors whitespace-nowrap ${statusFilter === filter.value ? 'bg-[#0F2A5C] text-white border-[#0F2A5C]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'}`}
                    >
                      {filter.label}
                    </button>
                  ))}
                </div>
                {meta && (
                  <p className="text-xs text-slate-500 tabular-nums whitespace-nowrap">
                    Total: {meta.total}
                  </p>
                )}
              </div>

              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm min-w-[980px]">
                  <thead className="bg-slate-50/80 border-b border-slate-200 text-slate-600">
                    <tr>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Mahasiswa</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Dosen Tujuan</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Judul Skripsi</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider whitespace-nowrap">Tanggal</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Status</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider text-right">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 bg-white">
                    {isLoading ? (
                      <TableSkeleton rows={5} columns={6} />
                    ) : requests.length === 0 ? (
                      <tr>
                        <td colSpan={6} className="px-6 py-6">
                          <EmptyState icon={AlertCircle} title="Tidak ada data" description="Tidak ada pengajuan untuk filter ini." className="py-8" />
                        </td>
                      </tr>
                    ) : (
                      requests.map((req) => (
                        <tr key={req.id} className="hover:bg-slate-50/60 transition-colors">
                          <td className="px-6 py-4 align-top"><p className="font-medium text-slate-900">{req.mahasiswa.nama}</p></td>
                          <td className="px-6 py-4 align-top text-slate-700">{req.dosen.nama}</td>
                          <td className="px-6 py-4 align-top">
                            <p className="text-slate-800 leading-snug line-clamp-2 max-w-[280px]">{req.judul}</p>
                            <button type="button" onClick={() => onInspectRequest(req)} className="mt-1.5 text-xs font-medium text-[#0F2A5C] hover:underline underline-offset-2">Lihat detail</button>
                          </td>
                          <td className="px-6 py-4 align-top whitespace-nowrap text-slate-600 tabular-nums">{formatDate(req.created_at)}</td>
                          <td className="px-6 py-4 align-top"><StatusBadge status={req.status} /></td>
                          <td className="px-6 py-4 align-top">
                            <div className="flex items-center justify-end gap-2">
                              {req.status === 'diajukan' && (
                                <>
                                  <button
                                    type="button"
                                    disabled={submitting !== null}
                                    onClick={() => { setRejectTarget(req); setRejectNote(''); setRejectError(''); }}
                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-[6px] hover:bg-red-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
                                  >
                                    <X className="w-3.5 h-3.5" /> Tolak
                                  </button>
                                  <button
                                    type="button"
                                    disabled={submitting !== null}
                                    onClick={() => setApproveTarget(req)}
                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-white bg-[#0F2A5C] border border-transparent rounded-[6px] hover:bg-[#163774] transition-colors disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap"
                                  >
                                    <Check className="w-3.5 h-3.5" /> Setujui
                                  </button>
                                </>
                              )}
                              {req.status === 'disetujui' && (
                                <button
                                  type="button"
                                  disabled={submitting !== null}
                                  onClick={() => { setCancelTarget(req); setCancelNote(''); setCancelError(''); }}
                                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-[6px] hover:bg-amber-100 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                  <AlertTriangle className="w-3.5 h-3.5" /> Batalkan Persetujuan
                                </button>
                              )}
                              {(req.status === 'ditolak' || req.status === 'dibatalkan') && <span className="text-xs text-slate-400 italic">Tidak ada aksi</span>}
                            </div>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>

              {meta && meta.last_page > 1 && (
                <div className="px-6 py-4 border-t border-slate-200 bg-white flex items-center justify-between gap-3">
                  <p className="text-xs text-slate-500 tabular-nums">
                    Halaman {meta.current_page} dari {meta.last_page}
                  </p>
                  <div className="flex items-center gap-2">
                    <button
                      type="button"
                      disabled={!canPrev || isLoading}
                      onClick={() => onPageChange((meta?.current_page ?? 1) - 1)}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-[6px] hover:bg-slate-50 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                      <ChevronLeft className="w-3.5 h-3.5" /> Sebelumnya
                    </button>
                    <button
                      type="button"
                      disabled={!canNext || isLoading}
                      onClick={() => onPageChange((meta?.current_page ?? 1) + 1)}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-[6px] hover:bg-slate-50 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                      Berikutnya <ChevronRight className="w-3.5 h-3.5" />
                    </button>
                  </div>
                </div>
              )}
            </Card>
          </section>
        </div>
      </main>

      <Modal
        isOpen={approveTarget !== null}
        onClose={closeApproveModal}
        title="Setujui Pengajuan Bimbingan"
        subtitle={approveTarget ? `${approveTarget.mahasiswa.nama} - ${approveTarget.dosen.nama}` : undefined}
        footer={
          <>
            <button type="button" disabled={submitting !== null} onClick={closeApproveModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">Batal</button>
            <button type="button" disabled={submitting !== null} onClick={() => void confirmApprove()} className="px-4 py-2 text-sm font-medium text-white bg-[#0F2A5C] rounded-[8px] hover:bg-[#163774] transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
              {submitting === 'approve' ? 'Memproses...' : 'Konfirmasi Setujui'}
            </button>
          </>
        }
      >
        <p className="text-sm text-slate-700 leading-relaxed">Anda akan menyetujui pengajuan ini sebagai Kaprodi. Keputusan kuota divalidasi oleh server.</p>
      </Modal>

      <Modal
        isOpen={rejectTarget !== null}
        onClose={closeRejectModal}
        title="Tolak Pengajuan Bimbingan"
        subtitle={rejectTarget ? `${rejectTarget.mahasiswa.nama} - ${rejectTarget.dosen.nama}` : undefined}
        footer={
          <>
            <button type="button" disabled={submitting !== null} onClick={closeRejectModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">Batal</button>
            <button type="button" disabled={submitting !== null} onClick={() => void confirmReject()} className="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-[8px] hover:bg-red-700 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
              {submitting === 'reject' ? 'Memproses...' : 'Tolak Pengajuan'}
            </button>
          </>
        }
      >
        <div className="space-y-4">
          <p className="text-sm text-slate-700 leading-relaxed">Berikan alasan penolakan agar mahasiswa memahami keputusan ini.</p>
          <div>
            <label htmlFor="kaprodi-reject-note" className="block text-xs font-semibold text-slate-700 mb-1.5">Alasan penolakan <span className="text-red-500">*</span></label>
            <textarea
              id="kaprodi-reject-note"
              rows={4}
              value={rejectNote}
              onChange={(e) => { setRejectNote(e.target.value); if (rejectError) setRejectError(''); }}
              placeholder="Contoh: Topik belum sesuai dengan fokus penelitian dosen tujuan."
              className={`w-full px-3.5 py-2.5 text-sm bg-white border rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 transition-colors resize-y ${rejectError ? 'border-red-300 focus:ring-red-100 focus:border-red-400' : 'border-slate-200 focus:ring-[#2563EB]/20 focus:border-[#2563EB]'}`}
            />
            {rejectError && <p className="mt-1.5 text-xs text-red-600">{rejectError}</p>}
          </div>
        </div>
      </Modal>

      <Modal
        isOpen={cancelTarget !== null}
        onClose={closeCancelModal}
        title="Batalkan Persetujuan Bimbingan"
        subtitle={cancelTarget ? `${cancelTarget.mahasiswa.nama} - ${cancelTarget.dosen.nama}` : undefined}
        maxWidthClass="max-w-[520px]"
        footer={
          <>
            <button type="button" disabled={submitting !== null} onClick={closeCancelModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">Kembali</button>
            <button type="button" disabled={submitting !== null} onClick={() => void confirmCancel()} className="px-4 py-2 text-sm font-medium text-white bg-amber-600 rounded-[8px] hover:bg-amber-700 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
              {submitting === 'cancel' ? 'Memproses...' : 'Ya, Batalkan Persetujuan'}
            </button>
          </>
        }
      >
        <div className="space-y-4">
          <div className="flex items-start gap-3 p-3 bg-amber-50 border border-amber-200 rounded-[8px]">
            <AlertTriangle className="w-4 h-4 text-amber-700 shrink-0 mt-0.5" />
            <p className="text-xs text-amber-900 leading-relaxed">Pembimbing akan dinonaktifkan dan kuota dosen berkurang 1.</p>
          </div>
          <p className="text-sm text-slate-700 leading-relaxed">Tindakan ini akan mengubah status pengajuan menjadi <span className="font-semibold">Dibatalkan</span>. Mahasiswa perlu mengajukan kembali jika ingin melanjutkan proses bimbingan.</p>
          <div>
            <label htmlFor="kaprodi-cancel-note" className="block text-xs font-semibold text-slate-700 mb-1.5">Alasan pembatalan <span className="text-red-500">*</span></label>
            <textarea
              id="kaprodi-cancel-note"
              rows={4}
              value={cancelNote}
              onChange={(e) => { setCancelNote(e.target.value); if (cancelError) setCancelError(''); }}
              placeholder="Contoh: Pembatalan atas permintaan evaluasi ulang penempatan pembimbing."
              className={`w-full px-3.5 py-2.5 text-sm bg-white border rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 transition-colors resize-y ${cancelError ? 'border-red-300 focus:ring-red-100 focus:border-red-400' : 'border-slate-200 focus:ring-[#2563EB]/20 focus:border-[#2563EB]'}`}
            />
            {cancelError && <p className="mt-1.5 text-xs text-red-600">{cancelError}</p>}
          </div>
        </div>
      </Modal>

      <Modal
        isOpen={quotaTarget !== null}
        onClose={closeQuotaModal}
        title="Ubah Kuota Dosen"
        subtitle={quotaTarget ? `${quotaTarget.nama} — Terisi saat ini: ${quotaTarget.terisi}` : undefined}
        footer={
          <>
            <button type="button" disabled={submitting !== null} onClick={closeQuotaModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">Batal</button>
            <button type="button" disabled={submitting !== null} onClick={() => void confirmUpdateQuota()} className="px-4 py-2 text-sm font-medium text-white bg-[#0F2A5C] rounded-[8px] hover:bg-[#163774] transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
              {submitting === 'quota' ? 'Menyimpan...' : 'Simpan Kuota'}
            </button>
          </>
        }
      >
        <div className="space-y-4">
          <p className="text-sm text-slate-700 leading-relaxed">Kuota baru tidak boleh lebih kecil dari jumlah mahasiswa yang sudah terisi.</p>
          <div>
            <label htmlFor="kaprodi-quota-value" className="block text-xs font-semibold text-slate-700 mb-1.5">Kuota <span className="text-red-500">*</span></label>
            <input
              id="kaprodi-quota-value"
              type="number"
              min={1}
              value={quotaValue}
              onChange={(e) => { setQuotaValue(e.target.value); if (quotaError) setQuotaError(''); }}
              className={`w-full px-3.5 py-2.5 text-sm bg-white border rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 transition-colors ${quotaError ? 'border-red-300 focus:ring-red-100 focus:border-red-400' : 'border-slate-200 focus:ring-[#2563EB]/20 focus:border-[#2563EB]'}`}
            />
            {quotaError && <p className="mt-1.5 text-xs text-red-600">{quotaError}</p>}
          </div>
        </div>
      </Modal>
    </div>
  );
}
