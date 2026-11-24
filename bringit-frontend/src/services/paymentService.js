// Modul pembayaran & langganan — UC-07, UC-09, UC-10 (FR-10, FR-17, NFR-13)
import { api } from './apiClient';

export const paymentService = {
  plans: () => api.get('/subscription-plans'),
  mySubscription: () => api.get('/subscriptions/me'),
  /** Membuat transaksi Snap; Server Key tetap di backend. */
  checkoutSubscription: (plan_id) => api.post('/payments/checkout', { type: 'subscription', plan_id }),
  get: (id) => api.get(`/payments/${id}`),
  refresh: (id) => api.get(`/payments/${id}/refresh`),
  reopen: (id) => api.post(`/payments/${id}/reopen`),
  /** Callback sandbox backend; endpoint hanya aktif saat payment_mode=sandbox. */
  simulate: (id, status) => api.post(`/payments/${id}/simulate`, { status }),
  commission: () => api.get('/settings/commission'),
};
