const API_URL = process.env.NEXT_PUBLIC_API_URL ?? '';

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

export interface Patient {
  id: number;
  first_name: string;
  last_name: string;
  full_name: string;
  phone: string;
  email: string | null;
  birth_date: string | null;
  gender: string | null;
  address: string | null;
  notes: string | null;
}

export interface PatientFormValues {
  first_name: string;
  last_name: string;
  phone: string;
  email: string;
  birth_date: string;
  gender: string;
  address: string;
  notes: string;
}

export type AppointmentStatus = 'scheduled' | 'confirmed' | 'completed' | 'cancelled' | 'no_show';

export interface Appointment {
  id: number;
  starts_at: string;
  ends_at: string;
  status: AppointmentStatus;
  status_label: string;
  reason: string | null;
  notes: string | null;
  patient: { id: number; full_name: string; phone: string } | null;
  practitioner: { id: number; name: string } | null;
}

export interface Practitioner {
  id: number;
  name: string;
  email: string;
  role: string;
}

export interface InvoiceItem {
  id: number;
  description: string;
  quantity: number;
  unit_amount_xof: number;
  line_total_xof: number;
}

export interface InvoicePayment {
  id: number;
  amount_xof: number;
  provider: string;
  channel: string | null;
  status: string;
  paid_at: string | null;
}

export interface Invoice {
  id: number;
  number: string;
  issued_at: string | null;
  due_date: string | null;
  status: string;
  total_amount_xof: number;
  amount_paid_xof: number;
  remaining_xof: number;
  notes: string | null;
  patient: { id: number; full_name: string; phone: string } | null;
  items: InvoiceItem[];
  payments: InvoicePayment[];
}

export interface InitiatePaymentResponse {
  data: {
    id: number;
    amount_xof: number;
    provider: string;
    provider_transaction_id: string | null;
    provider_payment_url: string | null;
    channel: string | null;
    status: string;
    paid_at: string | null;
  };
  widget?: { public_key: string; amount: number; sandbox: boolean; reference: string } | null;
  invoice_status: string;
  remaining_xof: number;
}

export interface DashboardStats {
  patients_total: number;
  appointments_today: number;
  upcoming_appointments: number;
  practitioners_total: number;
  invoices_total: number;
  outstanding_xof: number;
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

const patch = <T>(path: string, body?: unknown) =>
  request<T>(path, { method: 'PATCH', body: body === undefined ? undefined : JSON.stringify(body) });

const del = <T>(path: string) => request<T>(path, { method: 'DELETE' });

function queryString(params: Record<string, string | number | undefined>): string {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') search.set(key, String(value));
  }
  const qs = search.toString();
  return qs ? `?${qs}` : '';
}

export const api = {
  // Auth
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

  // Utilisateurs / praticiens
  users: () => request<{ data: OrgUser[] }>('/v1/users'),
  createUser: (payload: { name: string; email: string; password: string; role: string }) =>
    post<{ data: OrgUser }>('/v1/users', payload),
  updateUser: (id: number, payload: Partial<{ name: string; role: string; is_active: boolean }>) =>
    patch<{ data: OrgUser }>(`/v1/users/${id}`, payload),
  practitioners: () => request<{ data: Practitioner[] }>('/v1/practitioners'),

  // Patients
  patients: (q = '') =>
    request<{ data: Patient[]; meta: { total: number } }>(`/v1/patients${queryString({ q, per_page: 100 })}`),
  createPatient: (payload: PatientFormValues) => post<{ data: Patient }>('/v1/patients', payload),
  updatePatient: (id: number, payload: PatientFormValues) =>
    patch<{ data: Patient }>(`/v1/patients/${id}`, payload),
  deletePatient: (id: number) => del<{ message: string }>(`/v1/patients/${id}`),

  // Rendez-vous
  appointments: (filters: { date?: string; status?: string; practitioner_id?: string } = {}) =>
    request<{ data: Appointment[] }>(`/v1/appointments${queryString(filters)}`),
  createAppointment: (payload: {
    patient_id: number;
    practitioner_id: number;
    starts_at: string;
    ends_at: string;
    reason: string;
  }) => post<{ data: Appointment }>('/v1/appointments', payload),
  updateAppointment: (id: number, payload: Partial<{ status: AppointmentStatus }>) =>
    patch<{ data: Appointment }>(`/v1/appointments/${id}`, payload),
  cancelAppointment: (id: number) => del<{ data: Appointment }>(`/v1/appointments/${id}`),

  // Dashboard
  dashboardStats: () => request<{ data: DashboardStats }>('/v1/dashboard/stats'),

  // Facturation & paiements
  invoices: () => request<{ data: Invoice[] }>('/v1/invoices'),
  createInvoice: (payload: {
    patient_id: number;
    appointment_id?: number | null;
    due_date?: string | null;
    notes?: string | null;
    items: { description: string; quantity: number; unit_amount_xof: number }[];
  }) => post<{ data: Invoice }>('/v1/invoices', payload),
  cancelInvoice: (id: number) => del<{ data: Invoice }>(`/v1/invoices/${id}`),
  initiatePayment: (invoiceId: number, payload: {
    amount_xof: number;
    provider: string;
    channel: string;
    phone_number: string;
    simulate_outcome: string;
  }) => post<InitiatePaymentResponse>(`/v1/invoices/${invoiceId}/payments`, payload),
};

/** URL de téléchargement du reçu PDF (les cookies HttpOnly sont envoyés par le navigateur). */
export function invoicePdfUrl(invoiceId: number): string {
  return `${API_URL}/api/v1/invoices/${invoiceId}/pdf`;
}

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
