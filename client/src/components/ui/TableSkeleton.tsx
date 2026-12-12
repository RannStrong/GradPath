interface TableSkeletonProps {
  columns?: string[] | number;
  rows?: number;
}

const DEFAULT_COLUMNS = ['Mahasiswa', 'Judul', 'Tanggal', 'Status', 'Aksi'];

function normalizeColumns(columns: string[] | number | undefined): string[] {
  if (Array.isArray(columns)) {
    return columns.length > 0 ? columns : DEFAULT_COLUMNS;
  }
  if (typeof columns === 'number' && Number.isFinite(columns) && columns > 0) {
    const count = Math.floor(columns);
    return Array.from({ length: count }, (_, i) => `Kolom ${i + 1}`);
  }
  return DEFAULT_COLUMNS;
}

export function TableSkeleton({
  columns = DEFAULT_COLUMNS,
  rows = 4,
}: TableSkeletonProps) {
  const cols = normalizeColumns(columns);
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
            {cols.map((col, idx) => (
              <th
                key={`${col}-${idx}`}
                className={`py-3.5 px-4 ${idx === 0 ? 'pl-6' : ''} ${
                  idx === cols.length - 1 ? 'pr-6 text-right' : ''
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
              {cols.map((col, colIdx) => {
                const isFirst = colIdx === 0;
                const isLast = colIdx === cols.length - 1;
                return (
                  <td
                    key={`${rowIdx}-${col}-${colIdx}`}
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
                    ) : colIdx === cols.length - 2 ? (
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
