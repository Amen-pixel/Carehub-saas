const API_URL = process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000';

export interface Organization {
  id: number;
  name: string;
  slug: string;
  type: string;
  city: string | null;
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: string;
  role_label: string;
  organization_id: number | null;
}

export interface MeResponse {
  user: AuthUser;
  organization: Organization | null;
  permissions: string[];
}

export interface OrgUser extends AuthUser {
  is_active: boolean;
}

export class ApiError extends Error {
  status: number;
  constructor(message: string, status: number) {
    super(message);
    this.status = status;
  }
}

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
  const response = await fetch(`${API_URL}/api${path}`, {
    ...init,
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...(init.headers ?? {}),
    },
  });

  const data = (await response.json().catch(() => null)) as
    | (T & { message?: string })
    | null;

  if (!response.ok) {
    throw new ApiError(data?.message ?? `Erreur ${response.status}`, response.status);
  }
  return data as T;
}

const post = <T>(path: string, body?: unknown) =>
  request<T>(path, { method: 'POST', body: body === undefined ? undefined : JSON.stringify(body) });

export const api = {
  login: (email: string, password: string, organizationSlug?: string) =>
    post<MeResponse>('/v1/auth/login', {
      email,
      password,
      ...(organizationSlug ? { organization_slug: organizationSlug } : {}),
    }),
  register: (payload: {
    organization_name: string;
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
  }) => post<MeResponse>('/v1/auth/register', payload),
  refresh: () => post<MeResponse>('/v1/auth/refresh'),
  logout: () => post<{ message: string }>('/v1/auth/logout'),
  me: () => request<MeResponse>('/v1/auth/me'),
  users: () => request<{ data: OrgUser[] }>('/v1/users'),
};

/** Charge la session ; si l'access token a expiré, tente un refresh (rotation) puis réessaie. */
export async function loadSession(): Promise<MeResponse> {
  try {
    return await api.me();
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      await api.refresh();
      return api.me();
    }
    throw error;
  }
}
