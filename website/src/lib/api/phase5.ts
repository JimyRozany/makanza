import type { ApiPaginatedResponse, ApiSuccessResponse } from '@/types/api';
import { ApiClientError, apiClient, getXsrfToken } from './client';

export type Money = { amount: string; currency: string };
export type Role = 'tenant' | 'landlord';

export interface BookingItem {
  id: number;
  status: string;
  listing: { id: number; slug: string; title: string } | null;
  student?: { id: number; name: string; university?: string | null; email?: string | null; phone?: string | null } | null;
  message: string | null;
  desired_move_in: string | null;
  expires_at: string | null;
  response_note: string | null;
  rental_id?: number | null;
  created_at: string;
}
export interface RentalItem {
  id: number;
  status: string;
  listing: { id: number; slug: string; title: string } | null;
  student?: { id: number; name: string } | null;
  owner?: { id: number; name: string } | null;
  start_date: string;
  end_date: string;
  price: Money;
  rental_period: string;
}
export interface PaymentItem {
  id: number;
  rental_id: number;
  kind: string;
  period: { start: string; end: string; due_date: string };
  amount: Money;
  status: string;
  method: string | null;
  collected_via_platform: boolean;
}
export interface FavoriteItem {
  id: number;
  listing_id: number;
  available: boolean;
  listing: { slug: string; title: string } | null;
}
export interface NotificationItem {
  id: string;
  type: string | null;
  title: string | null;
  body: string | null;
  read_at: string | null;
  created_at: string;
}
export type NotificationPage = ApiPaginatedResponse<NotificationItem> & {
  meta: { unread_count: number };
};

const post = <T>(url: string, body?: unknown) =>
  apiClient<ApiSuccessResponse<T>>(url, { method: 'POST', body: body ? JSON.stringify(body) : undefined });

export const listBookings = (role: Role) =>
  apiClient<ApiPaginatedResponse<BookingItem>>(`/${role}/bookings`);
export const createBooking = (listingId: number, message?: string) =>
  post<BookingItem>('/tenant/bookings', { listing_id: listingId, message: message || undefined });
export const cancelTenantBooking = (id: number) => post<BookingItem>(`/tenant/bookings/${id}/cancel`, {});
export const landlordBookingAction = (id: number, action: 'accept' | 'reject' | 'cancel', note?: string) =>
  post<BookingItem>(`/landlord/bookings/${id}/${action}`, note ? { note } : {});
export const completeBooking = (id: number, start_date: string, end_date: string) =>
  post<RentalItem>(`/landlord/bookings/${id}/complete`, { start_date, end_date });

export const listRentals = (role: Role) => apiClient<ApiPaginatedResponse<RentalItem>>(`/${role}/rentals`);
export const listPayments = (role: Role) =>
  apiClient<ApiPaginatedResponse<PaymentItem>>(`/${role}/rent-payments`);
export const reportPaid = (id: number, method: string) =>
  post<PaymentItem>(`/tenant/rent-payments/${id}/report-paid`, { method });
export const confirmPayment = (id: number) => post<PaymentItem>(`/landlord/rent-payments/${id}/confirm`, {});

export const listFavorites = () => apiClient<ApiPaginatedResponse<FavoriteItem>>('/tenant/favorites');
export const addFavorite = (listingId: number) => post<FavoriteItem>('/tenant/favorites', { listing_id: listingId });
export const removeFavorite = (listingId: number) =>
  apiClient<unknown>(`/tenant/favorites/${listingId}`, { method: 'DELETE' });

export const listNotifications = () => apiClient<NotificationPage>('/notifications');
export const markNotificationRead = (id: string) => post<unknown>(`/notifications/${id}/read`, {});
export const markAllNotificationsRead = () => post<unknown>('/notifications/read-all', {});

export const getDashboard = (role: Role) =>
  apiClient<ApiSuccessResponse<Record<string, unknown>>>(`/${role}/dashboard`);

export interface AppointmentItem {
  id: number;
  status: string;
  listing: { id: number; slug: string; title: string } | null;
  booking_id: number | null;
  tenant: { id: number; name: string } | null;
  proposed_by: number;
  starts_at: string;
  ends_at: string;
  note: string | null;
}
export interface ContractItem {
  id: number;
  rental_id: number;
  original_name: string;
  size_bytes: number;
  version: number;
  status: string;
  review_note: string | null;
  created_at: string;
}
export interface RefundItem {
  id: number;
  rent_payment_id: number;
  amount: Money;
  reason: string;
  status: string;
  decision_note: string | null;
}

export const listAppointments = (role: Role) =>
  apiClient<ApiPaginatedResponse<AppointmentItem>>(`/${role}/appointments`);
export const proposeAppointment = (
  role: Role,
  body: { listing_id: number; starts_at: string; ends_at: string; booking_id?: number; tenant_id?: number; note?: string },
) => post<AppointmentItem>(`/${role}/appointments`, body);
export const appointmentAction = (role: Role, id: number, action: 'confirm' | 'cancel' | 'complete' | 'no-show') =>
  post<AppointmentItem>(`/${role}/appointments/${id}/${action}`, {});

export const listContracts = (role: Role, rentalId: number) =>
  apiClient<ApiPaginatedResponse<ContractItem> | { data: ContractItem[] }>(`/${role}/rentals/${rentalId}/contracts`);

const apiBase = () => process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000/api/v1';

export async function uploadContract(role: Role, rentalId: number, file: File): Promise<void> {
  const body = new FormData();
  body.append('file', file);
  const xsrf = getXsrfToken();
  const res = await fetch(`${apiBase()}/${role}/rentals/${rentalId}/contracts`, {
    method: 'POST',
    body,
    credentials: 'include',
    headers: { Accept: 'application/json', ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}) },
  });
  if (!res.ok) {
    const err = await res.json().catch(() => ({ message: res.statusText, code: 'server_error', request_id: '' }));
    throw new ApiClientError(err, res.status);
  }
}

/** Streams the private file through the authenticated API; no storage URL is ever exposed. */
export async function downloadContract(role: Role, contract: ContractItem): Promise<void> {
  const res = await fetch(`${apiBase()}/${role}/contracts/${contract.id}/download`, { credentials: 'include' });
  if (!res.ok) throw new ApiClientError({ message: res.statusText, code: 'download_failed', request_id: '' }, res.status);
  const url = URL.createObjectURL(await res.blob());
  const a = document.createElement('a');
  a.href = url;
  a.download = contract.original_name;
  a.click();
  URL.revokeObjectURL(url);
}

export const listRefunds = () => apiClient<ApiPaginatedResponse<RefundItem>>('/tenant/refunds');
export const requestRefund = (paymentId: number, amount: string, reason: string) =>
  post<RefundItem>(`/tenant/rent-payments/${paymentId}/refunds`, { amount, reason });

export interface CommissionItem {
  id: number;
  rental_id: number;
  payer_type: string;
  amount: Money;
  status: string;
  due_date: string | null;
}

export const adminList = <T>(resource: string) => apiClient<ApiPaginatedResponse<T>>(`/admin/${resource}`);
export const adminAction = (resource: string, id: number, action: string, body: Record<string, unknown> = {}) =>
  post<unknown>(`/admin/${resource}/${id}/${action}`, body);
