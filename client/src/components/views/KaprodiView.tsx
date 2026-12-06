import { useMemo, useState } from 'react';
import { LogOut, Check, X, AlertTriangle, Search } from 'lucide-react';
import type { AuthUser, Dosen, Pengajuan, RequestStatus } from '../../types/gradpath';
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
  isLoading?: boolean;
  onApproveRequest: (requestId: number, note: string) => void;
  onRejectRequest: (requestId: number, note: string) => void;
  onCancelApproval: (requestId: number) => void;
  onInspectRequest: (request: Pengajuan) => void;
  onOpenUiStates?: () => void;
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
  isLoading = false,
  onApproveRequest,
  onRejectRequest,
  onCancelApproval,
  onInspectRequest,
  onOpenUiStates,
  onLogout,
}: KaprodiViewProps) {
  const [statusFilter, setStatusFilter] = useState<'semua' | RequestStatus>('semua');
  const [query, setQuery] = useState('');
  const [approveTarget, setApproveTarget] = useState<Pengajuan | null>(null);
  const [rejectTarget, setRejectTarget] = useState<Pengajuan | null>(null);
  const [cancelTarget, setCancelTarget] = useState<Pengajuan | null>(null);
  const [note, setNote] = useState('');
  const [rejectNote, setRejectNote] = useState('');
  const [rejectError, setRejectError] = useState('');

  const filteredRequests = useMemo(() => {
    const q = query.trim().toLowerCase();
    return requests.filter((r) => {
      const matchesStatus = statusFilter === 'semua' || r.status === statusFilter;
      const matchesQuery =
        !q || r.mahasiswa.nama.toLowerCase().includes(q) || r.dosen.nama.toLowerCase().includes(q) || r.judul.toLowerCase().includes(q);
      return matchesStatus && matchesQuery;
    });
  }, [requests, statusFilter, query]);

  const closeApproveModal = () => { setApproveTarget(null); setNote(''); };
  const closeRejectModal = () => { setRejectTarget(null); setRejectNote(''); setRejectError(''); };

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
            <p className="text-sm text-slate-500 mt-0.5">Monitoring kuota dan pengajuan bimbingan.</p>
          </div>

          <section aria-labelledby="section-kuota-dosen">
            <div className="mb-4">
              <h2 id="section-kuota-dosen" className="text-base sm:text-lg font-semibold text-slate-900 tracking-tight">Kuota Dosen</h2>
              <p className="text-sm text-slate-500 mt-0.5">Ringkasan kuota bimbingan per dosen (data server).</p>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
              {dosens.map((dosen) => {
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
                  </Card>
                );
              })}
            </div>
          </section>

          <section aria-labelledby="section-semua-pengajuan">
            <div className="mb-4">
              <h2 id="section-semua-pengajuan" className="text-base sm:text-lg font-semibold text-slate-900 tracking-tight">Semua Pengajuan</h2>
              <p className="text-sm text-slate-500 mt-0.5">Daftar pengajuan bimbingan seluruh mahasiswa.</p>
            </div>

            <Card padding="none" className="overflow-hidden">
              <div className="p-4 sm:p-5 border-b border-slate-200 bg-white flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div className="flex flex-wrap gap-2">
                  {STATUS_FILTERS.map((filter) => (
                    <button key={filter.value} type="button" onClick={() => setStatusFilter(filter.value)} className={`px-3 py-1.5 text-xs font-medium rounded-[6px] border transition-colors whitespace-nowrap ${statusFilter === filter.value ? 'bg-[#0F2A5C] text-white border-[#0F2A5C]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'}`}>
                      {filter.label}
                    </button>
                  ))}
                </div>
                <div className="relative w-full lg:w-80">
                  <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" />
                  <input type="text" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Cari mahasiswa, dosen, atau judul..." className="w-full pl-9 pr-3.5 py-2 text-sm bg-slate-50 border border-slate-200 rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/15 focus:border-[#2563EB] transition-colors" />
                </div>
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
                    ) : filteredRequests.length === 0 ? (
                      <tr>
                        <td colSpan={6} className="px-6 py-6">
                          <EmptyState icon={Search} title="Tidak ada data" description="Tidak ada pengajuan yang sesuai dengan filter saat ini." className="py-8" />
                        </td>
                      </tr>
                    ) : (
                      filteredRequests.map((req) => {
                        const dosen = dosens.find((d) => d.id === req.dosen.id);
                        const isFull = dosen ? dosen.sisa_kuota <= 0 : false;
                        return (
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
                                    <button type="button" onClick={() => setRejectTarget(req)} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-[6px] hover:bg-red-50 transition-colors whitespace-nowrap"><X className="w-3.5 h-3.5" /> Tolak</button>
                                    <button type="button" onClick={() => setApproveTarget(req)} disabled={isFull} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-white bg-[#0F2A5C] border border-transparent rounded-[6px] hover:bg-[#163774] transition-colors disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap" title={isFull ? 'Kuota dosen tujuan sudah penuh.' : undefined}><Check className="w-3.5 h-3.5" /> Setujui</button>
                                  </>
                                )}
                                {req.status === 'disetujui' && (
                                  <button type="button" onClick={() => setCancelTarget(req)} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-[6px] hover:bg-amber-100 transition-colors whitespace-nowrap"><AlertTriangle className="w-3.5 h-3.5" /> Batalkan Persetujuan</button>
                                )}
                                {(req.status === 'ditolak' || req.status === 'dibatalkan') && <span className="text-xs text-slate-400 italic">Tidak ada aksi</span>}
                              </div>
                            </td>
                          </tr>
                        );
                      })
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

      <Modal isOpen={approveTarget !== null} onClose={closeApproveModal} title="Setujui Pengajuan Bimbingan" subtitle={approveTarget ? `${approveTarget.mahasiswa.nama} - ${approveTarget.dosen.nama}` : undefined} footer={<><button type="button" onClick={closeApproveModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap">Batal</button><button type="button" onClick={() => { if (approveTarget) { onApproveRequest(approveTarget.id, note.trim()); closeApproveModal(); } }} className="px-4 py-2 text-sm font-medium text-white bg-[#0F2A5C] rounded-[8px] hover:bg-[#163774] transition-colors whitespace-nowrap">Konfirmasi Setujui</button></>}>
        <div className="space-y-4">
          <p className="text-sm text-slate-700 leading-relaxed">Anda akan menyetujui pengajuan ini sebagai Kaprodi. Pastikan kuota dosen tujuan masih tersedia.</p>
          <div>
            <label htmlFor="kaprodi-approve-note" className="block text-xs font-semibold text-slate-700 mb-1.5">Catatan (opsional)</label>
            <textarea id="kaprodi-approve-note" rows={3} value={note} onChange={(e) => setNote(e.target.value)} placeholder="Catatan untuk arsip keputusan." className="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-colors resize-y" />
            <p className="mt-1.5 text-[11px] text-slate-500">Catatan ini hanya ditampilkan di UI (belum disimpan ke backend).</p>
          </div>
        </div>
      </Modal>

      <Modal isOpen={rejectTarget !== null} onClose={closeRejectModal} title="Tolak Pengajuan Bimbingan" subtitle={rejectTarget ? `${rejectTarget.mahasiswa.nama} - ${rejectTarget.dosen.nama}` : undefined} footer={<><button type="button" onClick={closeRejectModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap">Batal</button><button type="button" onClick={() => { if (!rejectTarget) return; if (!rejectNote.trim()) { setRejectError('Alasan penolakan wajib diisi.'); return; } onRejectRequest(rejectTarget.id, rejectNote.trim()); closeRejectModal(); }} className="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-[8px] hover:bg-red-700 transition-colors whitespace-nowrap">Tolak Pengajuan</button></>}>
        <div className="space-y-4">
          <p className="text-sm text-slate-700 leading-relaxed">Berikan alasan penolakan agar mahasiswa memahami keputusan ini.</p>
          <div>
            <label htmlFor="kaprodi-reject-note" className="block text-xs font-semibold text-slate-700 mb-1.5">Alasan penolakan <span className="text-red-500">*</span></label>
            <textarea id="kaprodi-reject-note" rows={4} value={rejectNote} onChange={(e) => { setRejectNote(e.target.value); if (rejectError) setRejectError(''); }} placeholder="Contoh: Kuota dosen tujuan sudah penuh." className={`w-full px-3.5 py-2.5 text-sm bg-white border rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 transition-colors resize-y ${rejectError ? 'border-red-300 focus:ring-red-100 focus:border-red-400' : 'border-slate-200 focus:ring-[#2563EB]/20 focus:border-[#2563EB]'}`} />
            {rejectError && <p className="mt-1.5 text-xs text-red-600">{rejectError}</p>}
          </div>
        </div>
      </Modal>

      <Modal isOpen={cancelTarget !== null} onClose={() => setCancelTarget(null)} title="Batalkan Persetujuan Bimbingan" maxWidthClass="max-w-[480px]" footer={<><button type="button" onClick={() => setCancelTarget(null)} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap">Kembali</button><button type="button" onClick={() => { if (cancelTarget) { onCancelApproval(cancelTarget.id); setCancelTarget(null); } }} className="px-4 py-2 text-sm font-medium text-white bg-amber-600 rounded-[8px] hover:bg-amber-700 transition-colors whitespace-nowrap">Ya, Batalkan Persetujuan</button></>}>
        <div className="space-y-3">
          <div className="flex items-start gap-3 p-3 bg-amber-50 border border-amber-200 rounded-[8px]">
            <AlertTriangle className="w-4 h-4 text-amber-700 shrink-0 mt-0.5" />
            <p className="text-xs text-amber-900 leading-relaxed">Tindakan ini akan mengubah status pengajuan menjadi <span className="font-semibold">Dibatalkan</span>. Mahasiswa perlu mengajukan kembali jika ingin melanjutkan proses bimbingan.</p>
          </div>
          <p className="text-sm text-slate-700 leading-relaxed">Apakah Anda yakin ingin membatalkan persetujuan untuk <span className="font-medium text-slate-900">{cancelTarget?.mahasiswa.nama}</span>?</p>
        </div>
      </Modal>
    </div>
  );
}
