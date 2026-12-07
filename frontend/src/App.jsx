import { BrowserRouter, Routes, Route, Navigate, Outlet, useSearchParams, useLocation } from "react-router-dom"
import { AuthProvider, useAuth } from "@/context/AuthContext"
import PageLayout from "@/components/layout/PageLayout"
import ScrollToTop from "@/components/layout/ScrollToTop"

// Core screens according to project specifications
import DoctorAppointments from "@/pages/DoctorAppointments"
import ProviderDirectory from "@/pages/ProviderDirectory"
import HomePage from "@/pages/HomePage"
import SearchResultsPage from "@/pages/SearchResultsPage"
import DoctorDetailPage from "@/pages/DoctorDetailPage"
import BookingConfirmPage from "@/pages/BookingConfirmPage"
import PaymentPage from "@/pages/PaymentPage"
import LoginPage from "@/pages/LoginPage"
import RegisterPage from "@/pages/RegisterPage"
import PasswordRecoveryPage from '@/pages/PasswordRecoveryPage'
import MyBookingsPage from "@/pages/MyBookingsPage"
import BookingHistoryPage from "@/pages/BookingHistoryPage"
import HospitalBookingPage from "@/pages/HospitalBookingPage"
import TicketPage from "@/pages/TicketPage"
import CheckInPage from "@/pages/CheckInPage"
import AdminBookingsPage from "@/pages/Admin/AdminBookingsPage"
import AdminCatalogPage from "@/pages/Admin/AdminCatalogPage"
import AdminRefundsPage from "@/pages/Admin/AdminRefundsPage"
import AdminReportsPage from "@/pages/Admin/AdminReportsPage"
import NotFoundPage from "@/pages/NotFoundPage"

import FirstPasswordPage from '@/pages/FirstPasswordPage'
import AdminOperationsPage from '@/pages/Admin/AdminOperationsPage'

function AccountBoundary() {
  const { user, loading } = useAuth()
  const location = useLocation()
  if (loading) return <p role="status">Đang xác thực…</p>
  if (user?.status === 'pending' && location.pathname !== '/change-password') return <Navigate to="/change-password" replace />
  return <PageLayout />
}

function PaymentAlias() {
  const location = useLocation()
  return <Navigate to={'/payment' + location.search + location.hash} replace />
}

function MyBookingsRoute() {
  const [params] = useSearchParams()
  return ['profiles', 'account'].includes(params.get('tab')) ? <MyBookingsPage /> : <BookingHistoryPage />
}

function DoctorBookingEntry() {
  const [params] = useSearchParams()
  const id = params.get('id')
  return <Navigate replace to={id && /^\d+$/.test(id) ? '/doctors/' + id : '/doctors?type=doctor'} />
}

function AdminRoute() {
  const { user, loading } = useAuth()
  if (loading) return <p role="status">Đang kiểm tra đăng nhập…</p>
  if (!user) return <Navigate to="/login" replace />
  if (user.role !== 'admin') return <p role="alert">Trang này chỉ dành cho quản trị viên.</p>
  return <Outlet />
}

function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <ScrollToTop />
        <Routes>
          <Route element={<PageLayout />}>
            <Route path="/forgot-password" element={<PasswordRecoveryPage key="forgot" />} />
            <Route path="/reset-password" element={<PasswordRecoveryPage key="reset" reset />} />
          </Route>
          {/* All main screens use PageLayout (Navbar + Outlet + Footer) */}
          <Route element={<AccountBoundary />}>
            {/* 1. Trang chủ */}
            <Route path="/" element={<HomePage />} />
            <Route path="/dat-kham/bac-si" element={<ProviderDirectory/>}/>
            <Route path="/dat-kham/benh-vien" element={<ProviderDirectory hospital/>}/>
            <Route path="/dat-lich/bac-si" element={<DoctorBookingEntry/>}/>
            <Route path="/dat-lich/benh-vien" element={<HospitalBookingPage/>}/>

            {/* 2. Danh sách bác sĩ, bệnh viện */}
            <Route path="/doctors" element={<SearchResultsPage />} />

            {/* 3. Chi tiết bác sĩ, bệnh viện + chọn slot */}
            <Route path="/doctors/:id" element={<DoctorDetailPage />} />

            {/* 3.1. Xác nhận đặt lịch */}
            <Route path="/booking/confirm" element={<BookingConfirmPage />} />

            {/* 3.2. Thanh toán đặt khám */}
            <Route path="/bookings/:bookingId/refunds" element={<PaymentPage />} />
            <Route path="/payment" element={<PaymentPage />} />
            <Route path="/payments" element={<PaymentAlias />} />

            {/* 4. Đăng nhập / Đăng ký */}
            <Route path="/login" element={<LoginPage />} />
            <Route path="/register" element={<RegisterPage />} />
            <Route path="/change-password" element={<FirstPasswordPage />} />

            {/* 5. Lịch sử đặt lịch của tôi */}
            <Route path="/my-bookings" element={<MyBookingsRoute />} />
            <Route path="/hospital-booking" element={<HospitalBookingPage />} />
            <Route path="/hospitals/:hospitalId/book" element={<HospitalBookingPage />} />
            <Route path="/bookings/:bookingId/ticket" element={<TicketPage />} />
            <Route path="/doctor/appointments" element={<DoctorAppointments />} />
            <Route path="/check-in" element={<CheckInPage />} />

            {/* 6. Trang quản trị Admin */}
            <Route element={<AdminRoute />}>
              <Route path="/admin" element={<Navigate to="/admin/bookings" replace />} />
              <Route path="/admin/bookings" element={<AdminBookingsPage />} />
              <Route path="/admin/refunds" element={<AdminRefundsPage />} />
              <Route path="/admin/catalog" element={<AdminCatalogPage />} />
              <Route path="/admin/reports" element={<AdminReportsPage />} />
              <Route path="/admin/operations" element={<AdminOperationsPage />} />
            </Route>

            {/* Fallback 404 */}
            <Route path="*" element={<NotFoundPage />} />
          </Route>
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  )
}

export default App
