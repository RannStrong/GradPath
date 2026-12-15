import type {
  ApiMeta,
  AuthUser,
  Dosen,
  PaginationMeta,
  Pengajuan,
} from '../types/gradpath';

export class ApiError extends Error {
  status: number;
  code: string;
  errors?: Record<string, string[]>;
  requestId?: string;

  constructor(
    status: number,
    code: string,
    message: string,
    errors?: Record<string, string[]>,
    requestId?: string,
  ) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.errors = errors;
    this.requestId = requestId;
  }
}

const TOKEN_KEY = 'gradpath_token';

export function getToken(): string | null {
  return sessionStorage.getItem(TOKEN_KEY);
}

export function setToken(token: string): void {
  sessionStorage.setItem(TOKEN_KEY, token);
}

export function clearToken(): void {
  sessionStorage.removeItem(TOKEN_KEY);
}

let unauthorizedHandler: (() => void) | null = null;

export function setUnauthorizedHandler(handler: (() => void) | null): void {
  unauthorizedHandler = handler;
}

interface ApiEnvelope<T> {
  data: T;
  meta?: ApiMeta & Partial<PaginationMeta>;
}

interface ApiErrorPayload {
  message?: string;
  code?: string;
  errors?: Record<string, string[]>;
  request_id?: string;
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const token = getToken();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    ...((options.headers as Record<string, string> | undefined) ?? {}),
  };

  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }

  const response = await fetch(path, { ...options, headers });

  if (response.status === 204) {
    return undefined as T;
  }

  const payload = (await response.json().catch(() => null)) as
    | ApiEnvelope<T>
    | ApiErrorPayload
    | null;

  if (!response.ok) {
    const err = (payload ?? {}) as ApiErrorPayload;
    const apiError = new ApiError(
      response.status,
      typeof err.code === 'string' ? err.code : `HTTP_${response.status}`,
      typeof err.message === 'string' ? err.message : 'Terjadi kesalahan pada server.',
      err.errors,
      err.request_id,
    );

    if (response.status === 401) {
      const hadToken = Boolean(token);
      clearToken();
      if (hadToken) {
        unauthorizedHandler?.();
      }
    }

    throw apiError;
  }

  return payload as T;
}

export interface LoginData {
  token: string;
  token_type: string;
  user: AuthUser;
}

export interface PaginatedData<T> {
  data: T[];
  meta: PaginationMeta;
}

export const gradpathApi = {
  async login(email: string, password: string): Promise<LoginData> {
    const res = await request<ApiEnvelope<LoginData>>('/api/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    });
    return res.data;
  },

  async logout(): Promise<void> {
    try {
      await request<void>('/api/logout', { method: 'POST' });
    } finally {
      clearToken();
    }
  },

  async me(): Promise<AuthUser> {
    const res = await request<ApiEnvelope<AuthUser>>('/api/me');
    return res.data;
  },

  async listDosens(params?: { tersedia?: boolean; page?: number }): Promise<PaginatedData<Dosen>> {
    const search = new URLSearchParams();
    if (params?.tersedia) search.set('tersedia', '1');
    if (params?.page) search.set('page', String(params.page));
    const qs = search.toString();
    const res = await request<{ data: Dosen[]; meta: PaginationMeta }>(`/api/dosens${qs ? `?${qs}` : ''}`);
    return { data: res.data, meta: res.meta };
  },

  async getDosen(id: number): Promise<Dosen> {
    const res = await request<ApiEnvelope<Dosen>>(`/api/dosens/${id}`);
    return res.data;
  },

  async updateDosenKuota(id: number, kuota: number): Promise<Dosen> {
    const res = await request<ApiEnvelope<Dosen>>(`/api/dosens/${id}/kuota`, {
      method: 'PATCH',
      body: JSON.stringify({ kuota }),
    });
    return res.data;
  },

  async listPengajuans(params?: { status?: string; q?: string; page?: number }): Promise<PaginatedData<Pengajuan>> {
    const search = new URLSearchParams();
    if (params?.status) search.set('status', params.status);
    if (params?.q) search.set('q', params.q);
    if (params?.page) search.set('page', String(params.page));
    const qs = search.toString();
    const res = await request<{ data: Pengajuan[]; meta: PaginationMeta }>(`/api/pengajuans${qs ? `?${qs}` : ''}`);
    return { data: res.data, meta: res.meta };
  },

  async getPengajuan(id: number): Promise<Pengajuan> {
    const res = await request<ApiEnvelope<Pengajuan>>(`/api/pengajuans/${id}`);
    return res.data;
  },

  async createPengajuan(payload: { dosen_id: number; judul: string; deskripsi: string }): Promise<Pengajuan> {
    const res = await request<ApiEnvelope<Pengajuan>>('/api/pengajuans', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
    return res.data;
  },

  async setujuiPengajuan(id: number): Promise<Pengajuan> {
    const res = await request<ApiEnvelope<Pengajuan>>(`/api/pengajuans/${id}/setujui`, { method: 'POST' });
    return res.data;
  },

  async tolakPengajuan(id: number, alasan: string): Promise<Pengajuan> {
    const res = await request<ApiEnvelope<Pengajuan>>(`/api/pengajuans/${id}/tolak`, {
      method: 'POST',
      body: JSON.stringify({ alasan }),
    });
    return res.data;
  },

  async batalkanPengajuan(id: number): Promise<Pengajuan> {
    const res = await request<ApiEnvelope<Pengajuan>>(`/api/pengajuans/${id}/batalkan`, { method: 'POST' });
    return res.data;
  },

  async batalkanPersetujuan(id: number, alasan: string): Promise<Pengajuan> {
    const res = await request<ApiEnvelope<Pengajuan>>(`/api/pengajuans/${id}/batalkan-persetujuan`, {
      method: 'POST',
      body: JSON.stringify({ alasan }),
    });
    return res.data;
  },
};
