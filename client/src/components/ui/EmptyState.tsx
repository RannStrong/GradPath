import React from 'react';
import { Inbox } from 'lucide-react';

interface EmptyStateProps {
  title?: string;
  description?: string;
  action?: React.ReactNode;
  className?: string;
}

export function EmptyState({
  title = 'Belum ada pengajuan',
  description = 'Pengajuan bimbingan skripsi yang masuk atau dikirim akan tampil di sini.',
  action,
  className = '',
}: EmptyStateProps) {
  return (
    <div className={`py-12 px-6 text-center ${className}`}>
      <div className="inline-flex items-center justify-center w-11 h-11 rounded-[10px] bg-slate-100 text-slate-400 mb-3">
        <Inbox className="w-5 h-5" />
      </div>
      <p className="text-sm font-semibold text-slate-800">{title}</p>
      {description && (
        <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto leading-relaxed">
          {description}
        </p>
      )}
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}
