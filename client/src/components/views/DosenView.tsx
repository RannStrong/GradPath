import { useMemo, useState } from 'react';
import { AlertCircle, Calendar, Check, LogOut, Users, X } from 'lucide-react';
import type { AuthUser, Dosen, Pengajuan } from '../../types/gradpath';
import { Card } from '../ui/Card';
import { QuotaProgress } from '../ui/QuotaProgress';
import { StatusBadge } from '../ui/StatusBadge';
import { Modal } from '../ui/Modal';
import { EmptyState } from '../ui/EmptyState';
import { TableSkeleton } from '../ui/TableSkeleton';

interface DosenViewProps {
  currentUser: AuthUser;
  dosen: Dosen | null;
  requests: Pengajuan[];
  isLoading: boolean;
  error: string | null;
  onRetry: () => void;
  onApproveRequest: (requestId: number) => Promise<void>;
  onRejectRequest: (requestId: number, alasan: string) => Promise<void>;
  onInspectRequest: (request: Pengajuan) => void;
  onOpenUiStates?: () => void;
  onLogout: () => void;
}

function formatDate(value: string | null): string {
  if (!value) return '-';
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return value;
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

export function DosenView({
  currentUser,
  dosen,
  requests,
  isLoading,
  error,
  onRetry,
  onApproveRequest,
  onRejectRequest,
  onInspectRequest,
  onOpenUiStates,
  onLogout,
}: DosenViewProps) {
  const [approveTarget, setApproveTarget] = useState<Pengajuan | null>(null);
  const [rejectTarget, setRejectTarget] = useState<Pengajuan | null>(null);
  const [rejectNote, setRejectNote] = useState('');
  const [rejectError, setRejectError] = useState('');
  const [submitting, setSubmitting] = useState<'approve' | 'reject' | null>(null);

  const incomingRequests = useMemo(() => requests.filter((r) => r.status === 'diajukan'), [requests]);
  const approvedStudents = useMemo(() => requests.filter((r) => r.status === 'disetujui'), [requests]);
  const isQuotaFull = dosen ? dosen.sisa_kuota <= 0 : false;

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
              <p className="text-xs text-slate-500 mt-0.5">Dosen Pembimbing</p>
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
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Dashboard Dosen Pembimbing</h1>
            <p className="text-sm text-slate-500 mt-0.5">{currentUser.nama}</p>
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

          <Card>
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
              <div>
                <p className="text-base sm:text-lg font-bold text-slate-900 font-mono tabular-nums">
                  <span className="font-sans">Kuota bimbingan: </span>
                  {dosen?.terisi ?? 0} / {dosen?.kuota ?? 0}
                </p>
                <p className="text-xs text-slate-500 mt-1">
                  Sisa kuota: <span className="font-medium text-slate-700 tabular-nums">{dosen?.sisa_kuota ?? 0}</span>
                </p>
              </div>
              <div className="shrink-0">
                {isQuotaFull ? (
                  <span className="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-red-50 text-red-700 border border-red-200">Kuota Penuh</span>
                ) : (
                  <span className="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">Tersedia</span>
                )}
              </div>
            </div>
            <QuotaProgress filled={dosen?.terisi ?? 0} quota={dosen?.kuota ?? 0} className="max-w-md" />
          </Card>

          <section aria-labelledby="section-pengajuan-masuk">
            <div className="mb-4">
              <h2 id="section-pengajuan-masuk" className="text-base sm:text-lg font-semibold text-slate-900 tracking-tight">Pengajuan Masuk</h2>
              <p className="text-sm text-slate-500 mt-0.5">Daftar mahasiswa yang mengajukan bimbingan dan menunggu keputusan Anda.</p>
            </div>

            <Card padding="none" className="overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm min-w-[700px]">
                  <thead className="bg-slate-50/80 border-b border-slate-200 text-slate-600">
                    <tr>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Mahasiswa</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Judul Skripsi</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider whitespace-nowrap">Tanggal</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Status</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider text-right">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 bg-white">
                    {isLoading ? (
                      <TableSkeleton rows={3} columns={5} />
                    ) : incomingRequests.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-6 py-6">
                          <EmptyState icon={Users} title="Belum ada pengajuan masuk" description="Saat ini tidak ada mahasiswa yang mengajukan bimbingan." className="py-8" />
                        </td>
                      </tr>
                    ) : (
                      incomingRequests.map((req) => (
                        <tr key={req.id} className="hover:bg-slate-50/60 transition-colors">
                          <td className="px-6 py-4 align-top">
                            <p className="font-medium text-slate-900">{req.mahasiswa.nama}</p>
                          </td>
                          <td className="px-6 py-4 align-top">
                            <p className="text-slate-800 leading-snug line-clamp-2 max-w-[320px]">{req.judul}</p>
                            <button type="button" onClick={() => onInspectRequest(req)} className="mt-1.5 text-xs font-medium text-[#0F2A5C] hover:underline underline-offset-2">Lihat detail</button>
                          </td>
                          <td className="px-6 py-4 align-top whitespace-nowrap text-slate-600 tabular-nums">{formatDate(req.created_at)}</td>
                          <td className="px-6 py-4 align-top"><StatusBadge status={req.status} /></td>
                          <td className="px-6 py-4 align-top">
                            <div className="flex items-center justify-end gap-2">
                              <button type="button" disabled={submitting !== null} onClick={() => { setRejectTarget(req); setRejectNote(''); setRejectError(''); }} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-[6px] hover:bg-red-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
                                <X className="w-3.5 h-3.5" /> Tolak
                              </button>
                              <button type="button" disabled={submitting !== null} onClick={() => setApproveTarget(req)} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-white bg-[#0F2A5C] border border-transparent rounded-[6px] hover:bg-[#163774] transition-colors disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap">
                                <Check className="w-3.5 h-3.5" /> Setujui
                              </button>
                            </div>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
          </section>

          <section aria-labelledby="section-mahasiswa-bimbingan">
            <div className="mb-4">
              <h2 id="section-mahasiswa-bimbingan" className="text-base sm:text-lg font-semibold text-slate-900 tracking-tight">Mahasiswa Bimbingan Saya</h2>
              <p className="text-sm text-slate-500 mt-0.5">Mahasiswa yang telah disetujui dan tercatat sebagai bimbingan aktif.</p>
            </div>

            <Card padding="none" className="overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm min-w-[560px]">
                  <thead className="bg-slate-50/80 border-b border-slate-200 text-slate-600">
                    <tr>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Mahasiswa</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider">Judul Skripsi</th>
                      <th className="px-6 py-3.5 font-semibold text-xs uppercase tracking-wider whitespace-nowrap">Tanggal Disetujui</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 bg-white">
                    {isLoading ? (
                      <TableSkeleton rows={3} columns={3} />
                    ) : approvedStudents.length === 0 ? (
                      <tr>
                        <td colSpan={3} className="px-6 py-6">
                          <EmptyState icon={Users} title="Belum ada mahasiswa bimbingan" description="Mahasiswa yang Anda setujui akan muncul di daftar ini." className="py-8" />
                        </td>
                      </tr>
                    ) : (
                      approvedStudents.map((s) => (
                        <tr key={s.id} className="hover:bg-slate-50/60 transition-colors">
                          <td className="px-6 py-4 align-top"><p className="font-medium text-slate-900">{s.mahasiswa.nama}</p></td>
                          <td className="px-6 py-4 align-top"><p className="text-slate-800 leading-snug line-clamp-2 max-w-[420px]">{s.judul}</p></td>
                          <td className="px-6 py-4 align-top whitespace-nowrap text-slate-600">
                            <span className="inline-flex items-center gap-1.5"><Calendar className="w-3.5 h-3.5 text-slate-400" />{formatDate(s.diputuskan_pada || s.updated_at)}</span>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
          </section>

          <div className="pt-2 pb-4 flex justify-center">
            {onOpenUiStates && (
              <button type="button" onClick={onOpenUiStates} className="text-xs font-medium text-slate-400 hover:text-slate-700 underline underline-offset-4 decoration-slate-300 hover:decoration-slate-500 transition-colors">Pratinjau Komponen & Status UI</button>
            )}
          </div>
        </div>
      </main>

      <Modal
        isOpen={approveTarget !== null}
        onClose={closeApproveModal}
        title="Setujui Pengajuan Bimbingan"
        subtitle={approveTarget ? approveTarget.mahasiswa.nama : undefined}
        footer={
          <>
            <button type="button" disabled={submitting !== null} onClick={closeApproveModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">Batal</button>
            <button type="button" disabled={submitting !== null} onClick={() => void confirmApprove()} className="px-4 py-2 text-sm font-medium text-white bg-[#0F2A5C] rounded-[8px] hover:bg-[#163774] transition-colors whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
              {submitting === 'approve' ? 'Memproses...' : 'Konfirmasi Setujui'}
            </button>
          </>
        }
      >
        <p className="text-sm text-slate-700 leading-relaxed">Anda akan menyetujui pengajuan bimbingan ini. Mahasiswa akan tercatat sebagai bimbingan aktif.</p>
      </Modal>

      <Modal
        isOpen={rejectTarget !== null}
        onClose={closeRejectModal}
        title="Tolak Pengajuan Bimbingan"
        subtitle={rejectTarget ? rejectTarget.mahasiswa.nama : undefined}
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
          <p className="text-sm text-slate-700 leading-relaxed">Berikan alasan penolakan agar mahasiswa dapat memahami keputusan ini.</p>
          <div>
            <label htmlFor="reject-note" className="block text-xs font-semibold text-slate-700 mb-1.5">Alasan penolakan <span className="text-red-500">*</span></label>
            <textarea id="reject-note" rows={4} value={rejectNote} onChange={(e) => { setRejectNote(e.target.value); if (rejectError) setRejectError(''); }} placeholder="Contoh: Topik belum sesuai dengan fokus penelitian saya." className={`w-full px-3.5 py-2.5 text-sm bg-white border rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 transition-colors resize-y ${rejectError ? 'border-red-300 focus:ring-red-100 focus:border-red-400' : 'border-slate-200 focus:ring-[#2563EB]/20 focus:border-[#2563EB]'}`} />
            {rejectError && <p className="mt-1.5 text-xs text-red-600">{rejectError}</p>}
          </div>
        </div>
      </Modal>
    </div>
  );
}
