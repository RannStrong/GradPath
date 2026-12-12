import { STATUS_LABEL, type RequestStatus } from '../../types/gradpath';

const STATUS_STYLES: Record<RequestStatus, string> = {
  diajukan: 'bg-amber-50 text-amber-800 border-amber-200',
  disetujui: 'bg-emerald-50 text-emerald-800 border-emerald-200',
  ditolak: 'bg-rose-50 text-rose-800 border-rose-200',
  dibatalkan: 'bg-slate-100 text-slate-600 border-slate-200',
};

const STATUS_DOT: Record<RequestStatus, string> = {
  diajukan: 'bg-amber-500',
  disetujui: 'bg-emerald-500',
  ditolak: 'bg-rose-500',
  dibatalkan: 'bg-slate-400',
};

interface StatusBadgeProps {
  status: RequestStatus;
  className?: string;
}

export function StatusBadge({ status, className = '' }: StatusBadgeProps) {
  return (
    <span
      className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium border ${STATUS_STYLES[status]} ${className}`}
    >
      <span className={`w-1.5 h-1.5 rounded-full ${STATUS_DOT[status]}`} aria-hidden="true" />
      {STATUS_LABEL[status]}
    </span>
  );
}
