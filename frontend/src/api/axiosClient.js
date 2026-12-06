import axios from 'axios';

const axiosClient = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api',
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
});

// Interceptor gắn Bearer token nếu có trong localStorage
axiosClient.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('access_token');
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => Promise.reject(error)
);

const STATUS_MESSAGES = {
  400: 'Yêu cầu không hợp lệ.',
  401: 'Phiên đăng nhập đã hết hạn hoặc bạn chưa đăng nhập.',
  403: 'Bạn không có quyền thực hiện thao tác này.',
  404: 'Không tìm thấy dữ liệu hoặc đường dẫn API.',
  405: 'Phương thức yêu cầu không được hỗ trợ.',
  408: 'Yêu cầu quá thời gian chờ. Vui lòng thử lại.',
  409: 'Dữ liệu bị xung đột hoặc trạng thái đã thay đổi. Vui lòng tải lại.',
  413: 'Dữ liệu tải lên quá lớn.',
  422: 'Thông tin gửi lên chưa hợp lệ. Vui lòng kiểm tra lại.',
  429: 'Bạn thao tác quá nhanh. Vui lòng đợi một lát rồi thử lại.',
  500: 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau.',
  502: 'Máy chủ tạm thời không phản hồi. Vui lòng thử lại sau.',
  503: 'Hệ thống đang bảo trì hoặc quá tải. Vui lòng thử lại sau.',
  504: 'Máy chủ phản hồi quá thời gian chờ. Vui lòng thử lại sau.',
};

function localizeHttpError(error) {
  const serverMessage = error.response?.data?.message;
  if (serverMessage) {
    return serverMessage;
  }

  if (error.code === 'ECONNABORTED') {
    return 'Kết nối tới máy chủ quá thời gian chờ. Vui lòng thử lại.';
  }

  if (!error.response || error.code === 'ERR_NETWORK' || error.message === 'Network Error') {
    return 'Không thể kết nối đến máy chủ. Vui lòng kiểm tra kết nối mạng hoặc thử lại sau.';
  }

  const status = error.response.status;
  if (STATUS_MESSAGES[status]) {
    return STATUS_MESSAGES[status];
  }
  if (status >= 300 && status < 400) {
    return 'Yêu cầu bị chuyển hướng bất thường, không thể tải dữ liệu.';
  }
  if (status >= 400 && status < 500) {
    return `Yêu cầu không hợp lệ (mã lỗi ${status}).`;
  }
  if (status >= 500) {
    return `Máy chủ đang gặp sự cố (mã lỗi ${status}). Vui lòng thử lại sau.`;
  }

  return 'Đã có lỗi xảy ra trong quá trình xử lý.';
}

// Interceptor bắt lỗi và chuẩn hóa
axiosClient.interceptors.response.use(
  (response) => response.data,
  (error) => {
    const message = localizeHttpError(error);

    return Promise.reject({
      status: error.response?.status,
      message,
      errors: error.response?.data?.errors || null,
      raw: error,
    });
  }
);

export default axiosClient;
