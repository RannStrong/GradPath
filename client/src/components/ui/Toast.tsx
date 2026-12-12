import { CheckCircle2, AlertCircle, AlertTriangle, Info, X } from 'lucide-react';
import { ToastItem, ToastVariant } from '../../types/gradpath';

interface ToastAlertProps {
  toast: ToastItem;
  onDismiss?: (id: string) => void;
  className?: string;
}

const VARIANT_STYLES: Record<
  ToastVariant,
  {
    container: string;
    title: string;
    message: string;
    code: string;
    closeBtn: string;
  }
> = {
  error: {
    container: 'bg-red-50 border-red-300',
    title: 'text-red-950',
    message: 'text-red-800',
    code: 'bg-red-100 text-red-800 border-red-200',
    closeBtn: 'text-red-500 hover:text-red-800 hover:bg-red-100',
  },
  warning: {
    container: 'bg-amber-50 border-amber-300',
    title: 'text-amber-950',
    message: 'text-amber-900',
    code: 'bg-amber-100 text-amber-800 border-amber-200',
    closeBtn: 'text-amber-600 hover:text-amber-900 hover:bg-amber-100',
  },
  info: {
    container: 'bg-white border-blue-200',
    title: 'text-slate-900',
    message: 'text-slate-600',
    code: 'bg-blue-50 text-blue-700 border-blue-200',
    closeBtn: 'text-slate-400 hover:text-slate-700 hover:bg-slate-100',
  },
  success: {
    container: 'bg-white border-emerald-200',
    title: 'text-slate-900',
    message: 'text-slate-600',
    code: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    closeBtn: 'text-slate-400 hover:text-slate-700 hover:bg-slate-100',
  },
};

export function ToastAlert({ toast, onDismiss, className = '' }: ToastAlertProps) {
  const style = VARIANT_STYLES[toast.type];

  const icon =
    toast.type === 'success' ? (
      <CheckCircle2 className="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
    ) : toast.type === 'error' ? (
      <AlertCircle className="w-5 h-5 text-red-600 shrink-0 mt-0.5" />
    ) : toast.type === 'warning' ? (
      <AlertTriangle className="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
    ) : (
      <Info className="w-5 h-5 text-[#2563EB] shrink-0 mt-0.5" />
    );

  return (
    <div
      role={toast.type === 'error' || toast.type === 'warning' ? 'alert' : 'status'}
      className={`rounded-[12px] border shadow-lg p-4 flex items-start gap-3 ${style.container} ${className}`}
    >
      {icon}
      <div className="flex-1 min-w-0">
        {(toast.title || toast.code) && (
          <div className="flex flex-wrap items-center gap-2 mb-0.5">
            {toast.title && (
              <p className={`text-sm font-semibold ${style.title}`}>{toast.title}</p>
            )}
            {toast.code && (
              <span
                className={`px-1.5 py-0.5 rounded-[4px] border text-[11px] font-mono font-semibold tabular-nums whitespace-nowrap ${style.code}`}
              >
                {toast.code}
              </span>
            )}
          </div>
        )}
        <p className={`text-xs leading-relaxed font-medium ${style.message}`}>
          {toast.message}
        </p>
      </div>
      {onDismiss && (
        <button
          type="button"
          onClick={() => onDismiss(toast.id)}
          className={`p-1 rounded-md transition-colors ${style.closeBtn}`}
          aria-label="Tutup notifikasi"
        >
          <X className="w-4 h-4" />
        </button>
      )}
    </div>
  );
}

interface ToastContainerProps {
  toasts: ToastItem[];
  onDismiss: (id: string) => void;
}

export function ToastContainer({ toasts, onDismiss }: ToastContainerProps) {
  if (toasts.length === 0) return null;

  return (
    <div
      className="fixed bottom-5 right-5 z-50 flex flex-col gap-2.5 w-full max-w-sm pointer-events-none px-4 sm:px-0"
      aria-live="polite"
    >
      {toasts.map((toast) => (
        <ToastAlert
          key={toast.id}
          toast={toast}
          onDismiss={onDismiss}
          className="pointer-events-auto"
        />
      ))}
    </div>
  );
}
