interface QuotaProgressProps {
  filled: number;
  quota: number;
  showLabel?: boolean;
  showAvailabilityText?: boolean;
  size?: 'sm' | 'md';
  className?: string;
}

export function QuotaProgress({
  filled,
  quota,
  showLabel = true,
  showAvailabilityText = false,
  size = 'md',
  className = '',
}: QuotaProgressProps) {
  const safeQuota = Math.max(quota, 1);
  const percentage = Math.min(100, Math.round((filled / safeQuota) * 100));
  const isFull = filled >= quota;
  const isNearFull = !isFull && filled >= quota - 1;

  const barColor = isFull
    ? 'bg-red-600'
    : isNearFull
      ? 'bg-amber-500'
      : 'bg-[#2563EB]';

  const statusText = isFull
    ? 'Kuota Penuh'
    : isNearFull
      ? `Sisa ${quota - filled} slot`
      : `Tersedia ${quota - filled} slot`;

  const statusTextColor = isFull
    ? 'text-red-700'
    : isNearFull
      ? 'text-amber-700'
      : 'text-slate-500';

  return (
    <div className={`w-full ${className}`}>
      {(showLabel || showAvailabilityText) && (
        <div className="flex items-baseline justify-between gap-2 mb-1.5">
          {showLabel && (
            <span className="text-sm font-semibold text-slate-900 font-mono tabular-nums whitespace-nowrap">
              {filled} / {quota}
              <span className="font-sans font-normal text-xs text-slate-500 ml-1.5">
                terisi / kuota
              </span>
            </span>
          )}
          {showAvailabilityText && (
            <span className={`text-xs font-medium whitespace-nowrap ${statusTextColor}`}>
              {statusText}
            </span>
          )}
        </div>
      )}
      <div
        className={`w-full bg-slate-100 rounded-full overflow-hidden ${size === 'sm' ? 'h-1.5' : 'h-2'}`}
        role="progressbar"
        aria-valuenow={filled}
        aria-valuemin={0}
        aria-valuemax={quota}
        aria-label={`Kuota terisi ${filled} dari ${quota}`}
      >
        <div
          className={`h-full rounded-full transition-all duration-200 ${barColor}`}
          style={{ width: `${percentage}%` }}
        />
      </div>
    </div>
  );
}
