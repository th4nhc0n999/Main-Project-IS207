import axiosClient from './axiosClient';

function buildParams(params = {}) {
  const clean = {};
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      clean[key] = value;
    }
  });
  return clean;
}

/**
 * adminReportApi — API client cho 4 báo cáo quản trị vận hành (/api/admin/reports/*).
 * axiosClient interceptor trả về response.data ({ success, message, data }).
 */
const adminReportApi = {
  /**
   * Báo cáo 1: Phân bổ 9 trạng thái lịch hẹn.
   */
  getBookingStatus({ from_date, to_date } = {}) {
    return axiosClient.get('/admin/reports/booking-status', {
      params: buildParams({ from_date, to_date }),
    });
  },

  /**
   * Báo cáo 2: Doanh thu ròng (DL-25 / CF-53) = Tổng thu - Tổng hoàn.
   */
  getNetRevenue({ from_date, to_date } = {}) {
    return axiosClient.get('/admin/reports/net-revenue', {
      params: buildParams({ from_date, to_date }),
    });
  },

  /**
   * Báo cáo 3: Tỷ lệ hủy theo nguyên nhân.
   */
  getCancellationRate({ from_date, to_date } = {}) {
    return axiosClient.get('/admin/reports/cancellation-rate', {
      params: buildParams({ from_date, to_date }),
    });
  },

  /**
   * Báo cáo 4: Top Bác sĩ & Chuyên khoa được đặt nhiều nhất.
   */
  getTopBooked({ from_date, to_date, limit = 5 } = {}) {
    return axiosClient.get('/admin/reports/top-booked', {
      params: buildParams({ from_date, to_date, limit }),
    });
  },

  /**
   * Tải đồng thời cả 4 báo cáo quản trị từ API.
   */
  async fetchAll({ from_date, to_date, limit = 5 } = {}) {
    const [statusRes, revenueRes, cancelRes, topRes] = await Promise.all([
      this.getBookingStatus({ from_date, to_date }),
      this.getNetRevenue({ from_date, to_date }),
      this.getCancellationRate({ from_date, to_date }),
      this.getTopBooked({ from_date, to_date, limit }),
    ]);

    return {
      bookingStatus: statusRes?.data ?? null,
      netRevenue: revenueRes?.data ?? null,
      cancellationRate: cancelRes?.data ?? null,
      topBooked: topRes?.data ?? null,
    };
  },
};

export default adminReportApi;
