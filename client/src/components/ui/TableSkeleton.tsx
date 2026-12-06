interface TableSkeletonProps {
  columns?: string[];
  rows?: number;
}

const DEFAULT_COLUMNS = ['Mahasiswa', 'Judul', 'Tanggal', 'Status', 'Aksi'];

export function TableSkeleton({
  columns = DEFAULT_COLUMNS,
  rows = 4,
}: TableSkeletonProps) {
  return (
    <div
      className="overflow-x-auto"
      role="status"
      aria-label="Memuat data tabel"
      aria-busy="true"
    >
      <table className="w-full text-left border-collapse">
        <thead>
          <tr className="border-b border-slate-200 bg-slate-50/70 text-xs font-semibold text-slate-500">
            {columns.map((col, idx) => (
              <th
                key={col}
                className={`py-3.5 px-4 ${idx === 0 ? 'pl-6' : ''} ${
                  idx === columns.length - 1 ? 'pr-6 text-right' : ''
                }`}
              >
                {col}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {Array.from({ length: rows }).map((_, rowIdx) => (
            <tr key={rowIdx} className="animate-pulse">
              {columns.map((col, colIdx) => {
                const isFirst = colIdx === 0;
                const isLast = colIdx === columns.length - 1;
                return (
                  <td
                    key={`${rowIdx}-${col}`}
                    className={`py-4 px-4 ${isFirst ? 'pl-6' : ''} ${
                      isLast ? 'pr-6' : ''
                    }`}
                  >
                    {isFirst ? (
                      <div className="space-y-2">
                        <div className="h-3.5 w-32 bg-slate-200 rounded" />
                        <div className="h-3 w-20 bg-slate-100 rounded" />
                      </div>
                    ) : isLast ? (
                      <div className="flex justify-end gap-2">
                        <div className="h-7 w-16 bg-slate-200 rounded-[6px]" />
                        <div className="h-7 w-14 bg-slate-100 rounded-[6px]" />
                      </div>
                    ) : colIdx === 1 ? (
                      <div className="space-y-2">
                        <div className="h-3.5 w-64 max-w-full bg-slate-200 rounded" />
                        <div className="h-3 w-40 bg-slate-100 rounded" />
                      </div>
                    ) : colIdx === columns.length - 2 ? (
                      <div className="h-6 w-20 bg-slate-200 rounded-[6px]" />
                    ) : (
                      <div className="h-3.5 w-24 bg-slate-200 rounded" />
                    )}
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
      <span className="sr-only">Memuat data...</span>
    </div>
  );
}
