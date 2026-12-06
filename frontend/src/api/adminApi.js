import axiosClient from './axiosClient';

function cleanParams(params = {}) {
  const clean = {};
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      clean[key] = value;
    }
  });
  return clean;
}

/**
 * adminApi — API client thống nhất cho toàn bộ Phân hệ Quản trị (/api/admin/*).
 * axiosClient response interceptor đã giải nén sẵn response.data ({ success, message, data }).
 */
const adminApi = {
  // -----------------------------------------------------------------------
  // Bookings & Dashboard
  // -----------------------------------------------------------------------
  getBookings(params = {}) {
    return axiosClient.get('/admin/bookings', { params: cleanParams(params) });
  },

  getBooking(id) {
    return axiosClient.get(`/admin/bookings/${id}`);
  },

  manualCheckIn(bookingId, reason) {
    return axiosClient.post(`/admin/bookings/${bookingId}/check-in`, { reason });
  },

  manualComplete(bookingId, reason) {
    return axiosClient.post(`/admin/bookings/${bookingId}/complete`, { reason });
  },

  cancelBooking(bookingId, reason) {
    return axiosClient.post(`/admin/bookings/${bookingId}/cancel`, { reason });
  },

  getDashboard() {
    return axiosClient.get('/admin/dashboard');
  },

  // -----------------------------------------------------------------------
  // Demo Sandbox (S4-33)
  // -----------------------------------------------------------------------
  demoSimulatePayment(bookingId, notes = '') {
    return axiosClient.post(`/admin/demo/bookings/${bookingId}/simulate-payment`, {
      notes: notes || undefined,
    });
  },

  demoOverrideDecision(bookingId, decision, reason = '') {
    return axiosClient.post(`/admin/demo/bookings/${bookingId}/override-decision`, {
      decision,
      reason: reason || undefined,
    });
  },

  // -----------------------------------------------------------------------
  // Refund Console (S4-34)
  // -----------------------------------------------------------------------
  getRefunds(status) {
    return axiosClient.get('/admin/refunds', {
      params: cleanParams({ status }),
    });
  },

  decideRefund(id, decision, reason = '') {
    return axiosClient.post(`/admin/refunds/${id}/decide`, {
      decision,
      reason: reason || undefined,
    });
  },

  processRefundSimulation(id) {
    return axiosClient.post(`/admin/refunds/${id}/process-simulation`);
  },

  // -----------------------------------------------------------------------
  // No-Show Console (S4-36 / E12)
  // -----------------------------------------------------------------------
  getEligibleNoShows() {
    return axiosClient.get('/admin/no-shows/eligible');
  },

  confirmNoShow(bookingId, reason = '') {
    return axiosClient.post(`/admin/no-shows/bookings/${bookingId}/confirm`, {
      reason: reason || undefined,
    });
  },

  resolveNoShowComplaint(bookingId, resolution, notes) {
    return axiosClient.post(`/admin/no-shows/bookings/${bookingId}/complaint`, {
      resolution,
      notes,
    });
  },

  // -----------------------------------------------------------------------
  // Master Catalog CRUD (S4-30, S4-31)
  // -----------------------------------------------------------------------
  getSpecialties() {
    return axiosClient.get('/admin/specialties');
  },

  createSpecialty(data) {
    return axiosClient.post('/admin/specialties', data);
  },

  updateSpecialty(id, data) {
    return axiosClient.put(`/admin/specialties/${id}`, data);
  },

  deleteSpecialty(id) {
    return axiosClient.delete(`/admin/specialties/${id}`);
  },

  getDoctors(specialtyId) {
    return axiosClient.get('/admin/doctors', {
      params: cleanParams({ specialty_id: specialtyId }),
    });
  },

  createDoctor(data) {
    return axiosClient.post('/admin/doctors', data);
  },

  updateDoctor(id, data) {
    return axiosClient.put(`/admin/doctors/${id}`, data);
  },

  deleteDoctor(id) {
    return axiosClient.delete(`/admin/doctors/${id}`);
  },

  getHospitals(city) {
    return axiosClient.get('/admin/hospitals', {
      params: cleanParams({ city }),
    });
  },

  createHospital(data) {
    return axiosClient.post('/admin/hospitals', data);
  },

  updateHospital(id, data) {
    return axiosClient.put(`/admin/hospitals/${id}`, data);
  },

  deleteHospital(id) {
    return axiosClient.delete(`/admin/hospitals/${id}`);
  },

  getExamTypes(hospitalId) {
    return axiosClient.get('/admin/exam-types', {
      params: cleanParams({ hospital_id: hospitalId }),
    });
  },

  createExamType(data) {
    return axiosClient.post('/admin/exam-types', data);
  },

  updateExamType(id, data) {
    return axiosClient.put(`/admin/exam-types/${id}`, data);
  },

  deleteExamType(id) {
    return axiosClient.delete(`/admin/exam-types/${id}`);
  },

  getSlots(params = {}) {
    return axiosClient.get('/admin/slots', {
      params: cleanParams(params),
    });
  },

  createSlot(data) {
    return axiosClient.post('/admin/slots', data);
  },

  toggleBlockSlot(id) {
    return axiosClient.patch(`/admin/slots/${id}/toggle-block`);
  },

  deleteSlot(id) {
    return axiosClient.delete(`/admin/slots/${id}`);
  },

  // -----------------------------------------------------------------------
  // Staff Reception Accounts (theo bệnh viện)
  // -----------------------------------------------------------------------
  getStaffAccounts() {
    return axiosClient.get('/admin/staff');
  },

  createStaffAccount(data) {
    return axiosClient.post('/admin/staff/account', data);
  },
};

export default adminApi;
