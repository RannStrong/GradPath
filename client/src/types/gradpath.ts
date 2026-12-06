export type UserRole = 'mahasiswa' | 'dosen' | 'kaprodi';

export type RequestStatus = 'diajukan' | 'disetujui' | 'ditolak' | 'dibatalkan';

export const STATUS_LABEL: Record<RequestStatus, string> = {
  diajukan: 'Diajukan',
  disetujui: 'Disetujui',
  ditolak: 'Ditolak',
  dibatalkan: 'Dibatalkan',
};

export interface AuthUser {
  id: number;
  nama: string;
  email: string;
  role: UserRole;
  dosen_id: number | null;
}

export interface Dosen {
  id: number;
  nama: string;
  nidn: string;
  kuota: number;
  terisi: number;
  sisa_kuota: number;
}

export interface PengajuanMahasiswa {
  id: number;
  nama: string;
}

export interface PengajuanDosen {
  id: number;
  nama: string;
  nidn: string;
}

export interface Pengajuan {
  id: number;
  mahasiswa: PengajuanMahasiswa;
  dosen: PengajuanDosen;
  judul: string;
  deskripsi: string;
  dokumen_path: string | null;
  status: RequestStatus;
  alasan: string | null;
  diputuskan_oleh: number | null;
  diputuskan_pada: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface ApiMeta {
  request_id?: string;
  current_page?: number;
  per_page?: number;
  total?: number;
  last_page?: number;
}

export type ToastVariant = 'success' | 'error' | 'warning' | 'info';

export interface ToastItem {
  id: string;
  type: ToastVariant;
  title?: string;
  message: string;
  code?: string;
}
