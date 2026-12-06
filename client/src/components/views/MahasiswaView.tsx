import { useMemo, useState } from 'react';
import { LogOut, Calendar, UserCheck, AlertCircle } from 'lucide-react';
import type { AuthUser, Dosen, Pengajuan } from '../../types/gradpath';
import { Card } from '../ui/Card';
import { QuotaProgress } from '../ui/QuotaProgress';
import { StatusBadge } from '../ui/StatusBadge';
import { Modal } from '../ui/Modal';
import { EmptyState } from '../ui/EmptyState';

interface MahasiswaViewProps {
  currentUser: AuthUser;
  dosens: Dosen[];
  pengajuans: Pengajuan[];
  onSubmitRequest: (payload: { dosenId: number; judul: string; deskripsi: string }) => void;
  onCancelRequest: (requestId: number) => void;
  onOpenUiStates?: () => void;
  onLogout: () => void;
}

function formatDate(value: string | null): string {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

export function MahasiswaView({
  currentUser,
  dosens,
  pengajuans,
  onSubmitRequest,
  onCancelRequest,
  onOpenUiStates,
  onLogout,
}: MahasiswaViewProps) {
  const [modalDosen, setModalDosen] = useState<Dosen | null>(null);
  const [judul, setJudul] = useState('');
  const [deskripsi, setDeskripsi] = useState('');
  const [formError, setFormError] = useState('');
  const [cancelTarget, setCancelTarget] = useState<Pengajuan | null>(null);

  const myPengajuans = useMemo(
    () => pengajuans.filter((p) => p.mahasiswa.id === currentUser.id),
    [pengajuans, currentUser.id],
  );

  const activeRequest = useMemo(() => {
    const approved = myPengajuans.find((p) => p.status === 'disetujui');
    if (approved) return approved;
    const pending = myPengajuans.find((p) => p.status === 'diajukan');
    if (pending) return pending;
    return myPengajuans[0] || null;
  }, [myPengajuans]);

  const hasActiveRequest = useMemo(
    () => myPengajuans.some((p) => p.status === 'diajukan' || p.status === 'disetujui'),
    [myPengajuans],
  );

  const hasApprovedSupervisor = useMemo(
    () => myPengajuans.some((p) => p.status === 'disetujui'),
    [myPengajuans],
  );

  const openApplyModal = (dosen: Dosen) => {
    setModalDosen(dosen);
    setJudul('');
    setDeskripsi('');
    setFormError('');
  };

  const closeApplyModal = () => {
    setModalDosen(null);
    setJudul('');
    setDeskripsi('');
    setFormError('');
  };

  const handleSubmit = () => {
    if (!modalDosen) return;
    if (!judul.trim() || !deskripsi.trim()) {
      setFormError('Judul dan deskripsi wajib diisi.');
      return;
    }
    onSubmitRequest({ dosenId: modalDosen.id, judul: judul.trim(), deskripsi: deskripsi.trim() });
    closeApplyModal();
  };

  const confirmCancel = () => {
    if (!cancelTarget) return;
    onCancelRequest(cancelTarget.id);
    setCancelTarget(null);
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
              <p className="text-sm font-medium text-slate-900 truncate max-w-[220px]">{currentUser.nama}</p>
              <p className="text-xs text-slate-500 mt-0.5">Mahasiswa</p>
            </div>
            <div className="h-8 w-px bg-slate-200 hidden sm:block" aria-hidden="true"></div>
            <button
              type="button"
              onClick={onLogout}
              className="inline-flex items-center gap-2 px-2.5 sm:px-3 py-2 text-sm font-medium text-slate-600 hover:text-slate-900 hover:bg-slate-50 rounded-[8px] transition-colors"
            >
              <LogOut className="w-4 h-4" />
              <span className="hidden sm:inline">Keluar</span>
            </button>
          </div>
        </div>
      </header>

      <main className="flex-1 py-8 px-4 sm:px-6 lg:px-8">
        <div className="max-w-[1200px] mx-auto space-y-10">
          <section aria-labelledby="section-pengajuan-saya" className="space-y-4">
            <div>
              <h1 id="section-pengajuan-saya" className="text-lg sm:text-xl font-bold text-slate-900 tracking-tight">Pengajuan Saya</h1>
              <p className="text-sm text-slate-500 mt-0.5">Pantau status pengajuan bimbingan skripsi Anda saat ini.</p>
            </div>

            {activeRequest ? (
              <Card padding="none" className="overflow-hidden">
                <div className="p-5 sm:p-6">
                  <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-2.5 mb-3">
                        <p className="text-base font-semibold text-slate-900">{activeRequest.dosen.nama}</p>
                        <StatusBadge status={activeRequest.status} />
                      </div>
                      <p className="text-sm font-medium text-slate-800 leading-snug mb-1.5">{activeRequest.judul}</p>
                      <p className="text-sm text-slate-600 line-clamp-2 max-w-3xl">{activeRequest.deskripsi}</p>
                    </div>
                    {activeRequest.status === 'diajukan' && (
                      <button
                        type="button"
                        onClick={() => setCancelTarget(activeRequest)}
                        className="shrink-0 px-4 py-2 text-sm font-medium text-red-600 bg-white border border-red-200 rounded-[8px] hover:bg-red-50 transition-colors self-start whitespace-nowrap"
                      >
                        Batalkan Pengajuan
                      </button>
                    )}
                  </div>
                </div>
                <div className="px-5 sm:px-6 py-3 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-slate-500">
                  <span className="inline-flex items-center gap-1.5">
                    <Calendar className="w-3.5 h-3.5 text-slate-400" />
                    Diajukan: <span className="font-medium text-slate-700 tabular-nums">{formatDate(activeRequest.created_at)}</span>
                  </span>
                  {activeRequest.diputuskan_pada && (
                    <span className="inline-flex items-center gap-1.5">
                      <Calendar className="w-3.5 h-3.5 text-slate-400" />
                      Diperbarui: <span className="font-medium text-slate-700 tabular-nums">{formatDate(activeRequest.diputuskan_pada)}</span>
                    </span>
                  )}
                </div>
                {activeRequest.alasan && (activeRequest.status === 'ditolak' || activeRequest.status === 'dibatalkan') && (
                  <div className="px-5 sm:px-6 py-4 bg-rose-50/60 border-t border-rose-100">
                    <p className="text-xs font-semibold text-rose-800 mb-1">Alasan</p>
                    <p className="text-sm text-rose-900/90 leading-relaxed">{activeRequest.alasan}</p>
                  </div>
                )}
              </Card>
            ) : (
              <Card className="py-2">
                <EmptyState
                  icon={UserCheck}
                  title="Belum ada pengajuan"
                  description="Anda belum mengajukan dosen pembimbing. Pilih salah satu dosen yang tersedia di bawah ini."
                />
              </Card>
            )}
          </section>

          <section aria-labelledby="section-daftar-dosen" className="space-y-4">
            <div>
              <h2 id="section-daftar-dosen" className="text-base sm:text-lg font-semibold text-slate-900 tracking-tight">Daftar Dosen Pembimbing</h2>
              <p className="text-sm text-slate-500 mt-0.5">Pilih dosen pembimbing yang sesuai dengan topik skripsi Anda.</p>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
              {dosens.map((dosen) => {
                const isFull = dosen.sisa_kuota <= 0;
                const isDisabled = isFull || hasActiveRequest;

                let buttonLabel = 'Ajukan Bimbingan';
                if (hasApprovedSupervisor) buttonLabel = 'Anda sudah memiliki pembimbing';
                else if (activeRequest?.status === 'diajukan') buttonLabel = 'Menunggu persetujuan pengajuan';
                else if (isFull) buttonLabel = 'Kuota penuh';

                return (
                  <Card key={dosen.id} className="flex flex-col h-full">
                    <div className="flex-1">
                      <div className="flex items-start justify-between gap-3 mb-3">
                        <div className="min-w-0">
                          <h3 className="text-sm font-semibold text-slate-900 leading-snug">{dosen.nama}</h3>
                          <p className="text-xs text-slate-500 mt-0.5">NIDN {dosen.nidn}</p>
                        </div>
                        {isFull ? (
                          <span className="shrink-0 inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-600 border border-slate-200 whitespace-nowrap">Kuota Penuh</span>
                        ) : (
                          <span className="shrink-0 inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">Tersedia</span>
                        )}
                      </div>
                      <QuotaProgress filled={dosen.terisi} quota={dosen.kuota} className="mb-4" />
                    </div>

                    <div className="mt-5 pt-4 border-t border-slate-100">
                      <button
                        type="button"
                        disabled={isDisabled}
                        onClick={() => openApplyModal(dosen)}
                        className={`w-full py-2.5 px-4 text-sm font-medium rounded-[8px] transition-colors whitespace-nowrap ${
                          isDisabled
                            ? 'bg-slate-100 text-slate-400 cursor-not-allowed border border-slate-200'
                            : 'bg-white text-[#0F2A5C] border border-[#0F2A5C]/30 hover:bg-[#EFF6FF] hover:border-[#0F2A5C]/50'
                        }`}
                        title={hasActiveRequest && !isFull ? buttonLabel : undefined}
                      >
                        {buttonLabel}
                      </button>
                      {isFull && (
                        <p className="mt-2 text-[11px] text-slate-500 text-center leading-relaxed">Dosen ini sedang tidak menerima pengajuan baru.</p>
                      )}
                      {hasActiveRequest && !isFull && (
                        <p className="mt-2 text-[11px] text-slate-500 text-center leading-relaxed">
                          {hasApprovedSupervisor ? 'Anda tidak dapat mengajukan bimbingan baru.' : 'Anda masih memiliki pengajuan yang sedang diproses.'}
                        </p>
                      )}
                    </div>
                  </Card>
                );
              })}
            </div>
          </section>

          <div className="pt-2 pb-4 flex justify-center">
            {onOpenUiStates && (
              <button
                type="button"
                onClick={onOpenUiStates}
                className="text-xs font-medium text-slate-400 hover:text-slate-700 underline underline-offset-4 decoration-slate-300 hover:decoration-slate-500 transition-colors"
              >
                Pratinjau Komponen & Status UI
              </button>
            )}
          </div>
        </div>
      </main>

      <Modal
        isOpen={modalDosen !== null}
        onClose={closeApplyModal}
        title="Ajukan Bimbingan"
        subtitle={modalDosen ? `${modalDosen.nama} · Kuota ${modalDosen.terisi} / ${modalDosen.kuota} terisi` : undefined}
        footer={
          <>
            <button type="button" onClick={closeApplyModal} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap">Batal</button>
            <button type="button" onClick={handleSubmit} className="px-4 py-2 text-sm font-medium text-white bg-[#0F2A5C] rounded-[8px] hover:bg-[#163774] transition-colors whitespace-nowrap">Kirim Pengajuan</button>
          </>
        }
      >
        <div className="space-y-4">
          {formError && (
            <div role="alert" className="flex items-start gap-2.5 p-3 rounded-[8px] bg-red-50 border border-red-200 text-xs text-red-700">
              <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{formError}</span>
            </div>
          )}
          <div>
            <label htmlFor="judul" className="block text-xs font-semibold text-slate-700 mb-1.5">Judul Skripsi <span className="text-red-500">*</span></label>
            <input id="judul" type="text" value={judul} onChange={(e) => setJudul(e.target.value)} placeholder="Masukkan judul skripsi yang diajukan" className="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-colors" />
          </div>
          <div>
            <label htmlFor="deskripsi" className="block text-xs font-semibold text-slate-700 mb-1.5">Deskripsi / Ringkasan <span className="text-red-500">*</span></label>
            <textarea id="deskripsi" rows={5} value={deskripsi} onChange={(e) => setDeskripsi(e.target.value)} placeholder="Jelaskan secara singkat topik, latar belakang, dan tujuan penelitian Anda." className="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-[8px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 focus:border-[#2563EB] transition-colors resize-y min-h-[120px]" />
          </div>
          <p className="text-[11px] text-slate-500 leading-relaxed">Pengajuan yang dikirim akan berstatus <span className="font-medium text-slate-700">Diajukan</span> dan menunggu persetujuan dosen pembimbing.</p>
        </div>
      </Modal>

      <Modal
        isOpen={cancelTarget !== null}
        onClose={() => setCancelTarget(null)}
        title="Batalkan Pengajuan"
        subtitle="Status pengajuan akan berubah menjadi Dibatalkan."
        maxWidthClass="max-w-[440px]"
        footer={
          <>
            <button type="button" onClick={() => setCancelTarget(null)} className="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-[8px] hover:bg-slate-50 transition-colors whitespace-nowrap">Kembali</button>
            <button type="button" onClick={confirmCancel} className="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-[8px] hover:bg-red-700 transition-colors whitespace-nowrap">Ya, Batalkan</button>
          </>
        }
      >
        <p className="text-sm text-slate-700 leading-relaxed">
          Apakah Anda yakin ingin membatalkan pengajuan ke{' '}
          <span className="font-medium text-slate-900">{cancelTarget?.dosen.nama}</span>?
        </p>
      </Modal>
    </div>
  );
}
