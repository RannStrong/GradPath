import type { Pengajuan } from '../../types/gradpath';
import { Modal } from '../ui/Modal';
import { StatusBadge } from '../ui/StatusBadge';

interface RequestDetailModalProps {
  request: Pengajuan | null;
  onClose: () => void;
}

function formatDate(value: string | null): string {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleString('id-ID', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function RequestDetailModal({ request, onClose }: RequestDetailModalProps) {
  return (
    <Modal
      isOpen={Boolean(request)}
      onClose={onClose}
      title="Detail Pengajuan Bimbingan"
      subtitle={request ? `ID Pengajuan: #${request.id}` : undefined}
      maxWidthClass="max-w-xl"
      footer={
        <button
          type="button"
          onClick={onClose}
          className="px-4 py-2 text-sm font-medium text-white bg-[#0F2A5C] rounded-[8px] hover:bg-[#163774] transition-colors whitespace-nowrap"
        >
          Tutup
        </button>
      }
    >
      {request && (
        <div className="space-y-5">
          <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <StatusBadge status={request.status} />
            <span className="text-xs text-slate-500 font-mono tabular-nums">
              Diajukan {formatDate(request.created_at)} · Diperbarui {formatDate(request.updated_at)}
            </span>
          </div>

          <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4">
            <div className="sm:col-span-2">
              <dt className="text-[11px] font-semibold uppercase tracking-[0.05em] text-slate-400 mb-1">Mahasiswa</dt>
              <dd className="text-sm text-slate-900">{request.mahasiswa.nama}</dd>
            </div>
            <div className="sm:col-span-2">
              <dt className="text-[11px] font-semibold uppercase tracking-[0.05em] text-slate-400 mb-1">Dosen Pembimbing</dt>
              <dd className="text-sm text-slate-900">{request.dosen.nama}</dd>
            </div>
            <div className="sm:col-span-2">
              <dt className="text-[11px] font-semibold uppercase tracking-[0.05em] text-slate-400 mb-1">Judul Skripsi</dt>
              <dd className="text-sm text-slate-900 leading-relaxed">{request.judul}</dd>
            </div>
            <div className="sm:col-span-2">
              <dt className="text-[11px] font-semibold uppercase tracking-[0.05em] text-slate-400 mb-1">Deskripsi</dt>
              <dd className="text-sm text-slate-700 leading-relaxed">{request.deskripsi}</dd>
            </div>
            {request.alasan && (
              <div className="sm:col-span-2 pt-4 border-t border-slate-100">
                <dt className="text-[11px] font-semibold uppercase tracking-[0.05em] text-slate-400 mb-1">Alasan</dt>
                <dd className="text-sm text-slate-700 leading-relaxed bg-slate-50 border border-slate-100 rounded-[8px] p-3">
                  {request.alasan}
                </dd>
              </div>
            )}
          </dl>
        </div>
      )}
    </Modal>
  );
}
