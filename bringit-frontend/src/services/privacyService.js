import { api } from './apiClient';

export const privacyService = {
  requests: () => api.get('/privacy/requests'),
  request: (request_type, password) => api.post('/privacy/requests', { request_type, password }),
  exportData: () => api.get('/privacy/export'),
};
