import { useEffect, useState } from "react"
import { Link } from "react-router-dom"
import {
  AlertTriangle,
  Award,
  BarChart3,
  CalendarRange,
  ClipboardList,
  Database,
  DollarSign,
  Loader2,
  Lock,
  RefreshCw,
  RotateCcw,
  ShieldAlert,
  Stethoscope,
  TrendingUp,
  XCircle,
} from "lucide-react"
import adminReportApi from "@/api/adminReportApi"
import { useAuth } from "@/context/AuthContext"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"

const STATUS_BADGE_MAP = {
  pending_payment: { variant: "warning", barClass: "bg-amber-400" },
  pending_approval: { variant: "info", barClass: "bg-sky-500" },
  confirmed: { variant: "success", barClass: "bg-emerald-500" },
  checked_in: { variant: "info", barClass: "bg-cyan-600" },
  completed: { variant: "purple", barClass: "bg-purple-600" },
  cancelled: { variant: "danger", barClass: "bg-rose-500" },
  expired: { variant: "secondary", barClass: "bg-slate-400" },
  rejected: { variant: "danger", barClass: "bg-orange-500" },
  no_show: { variant: "warning", barClass: "bg-amber-600" },
}

const CANCEL_REASON_LABELS = {
  patient_request: "Bệnh nhân yêu cầu hủy",
  patient_early_cancel: "Bệnh nhân hủy sớm (>24h)",
  patient_late_cancel: "Bệnh nhân hủy muộn (<24h)",
  doctor_rejected: "Bác sĩ từ chối tiếp nhận",
  doctor_emergency: "Bác sĩ có lịch khẩn cấp",
  admin_override: "Quản trị viên can thiệp hủy",
  system_expired: "Hệ thống tự động hết hạn",
  unspecified: "Chưa ghi rõ lý do",
}

function formatVnd(value) {
  return `${Number(value || 0).toLocaleString("vi-VN")} ₫`
}

function toIsoDate(date) {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, "0")
  const day = String(date.getDate()).padStart(2, "0")
  return `${year}-${month}-${day}`
}

export default function AdminReportsPage() {
  const { user, loading: authLoading } = useAuth()
  const [filters, setFilters] = useState({
    from_date: "",
    to_date: "",
    limit: 5,
  })
  const [revision, setRevision] = useState(0)
  const [reportState, setReportState] = useState({
    key: null,
    data: null,
    error: null,
  })

  const dateRangeError =
    filters.from_date && filters.to_date && filters.from_date > filters.to_date
      ? "Ngày bắt đầu không được lớn hơn ngày kết thúc."
      : null

  const requestKey = JSON.stringify({
    from_date: filters.from_date,
    to_date: filters.to_date,
    limit: filters.limit,
    revision,
    userId: user?.id ?? null,
    role: user?.role ?? null,
  })

  useEffect(() => {
    if (authLoading || user?.role !== "admin" || dateRangeError) {
      return
    }

    let cancelled = false
    adminReportApi
      .fetchAll({
        from_date: filters.from_date,
        to_date: filters.to_date,
        limit: filters.limit,
      })
      .then((data) => {
        if (!cancelled) {
          setReportState({ key: requestKey, data, error: null })
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setReportState((prev) => ({
            key: requestKey,
            data: prev.data,
            error: err?.message || "Không thể tải dữ liệu báo cáo từ API.",
          }))
        }
      })

    return () => {
      cancelled = true
    }
  }, [authLoading, user?.role, dateRangeError, filters.from_date, filters.to_date, filters.limit, requestKey])

  const applyPreset = (daysBack) => {
    if (daysBack === null) {
      setFilters((prev) => ({ ...prev, from_date: "", to_date: "" }))
      return
    }
    const end = new Date()
    const start = new Date()
    start.setDate(end.getDate() - daysBack)
    setFilters((prev) => ({
      ...prev,
      from_date: toIsoDate(start),
      to_date: toIsoDate(end),
    }))
  }

  if (authLoading) {
    return (
      <div className="min-h-screen bg-background flex items-center justify-center p-6">
        <div className="flex items-center gap-3 text-slate-600 text-sm font-medium">
          <Loader2 className="w-5 h-5 animate-spin text-sage-600" />
          <span>Đang kiểm tra phiên đăng nhập Quản trị…</span>
        </div>
      </div>
    )
  }

  if (!user) {
    return (
      <div className="min-h-screen bg-background flex items-center justify-center p-6">
        <Card className="max-w-md w-full border-slate-200">
          <CardHeader>
            <div className="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200 flex items-center justify-center mb-2">
              <Lock className="w-5 h-5 text-amber-600" />
            </div>
            <CardTitle>Yêu cầu đăng nhập Quản trị viên</CardTitle>
            <CardDescription>
              Dữ liệu báo cáo tài chính và vận hành được bảo vệ bởi API Quản trị MedSi. Vui lòng đăng nhập bằng tài khoản có quyền <code>admin</code>.
            </CardDescription>
          </CardHeader>
          <CardContent className="flex gap-3">
            <Button asChild className="w-full">
              <Link to="/login" state={{ returnTo: "/admin/reports" }}>
                Đăng nhập tài khoản Quản trị
              </Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    )
  }

  if (user.role !== "admin") {
    return (
      <div className="min-h-screen bg-background flex items-center justify-center p-6">
        <Card className="max-w-md w-full border-rose-200">
          <CardHeader>
            <div className="w-11 h-11 rounded-xl bg-rose-50 border border-rose-200 flex items-center justify-center mb-2">
              <ShieldAlert className="w-5 h-5 text-rose-600" />
            </div>
            <CardTitle>Không có quyền truy cập (403)</CardTitle>
            <CardDescription>
              Tài khoản hiện tại (<strong>{user.email}</strong> — vai trò <code>{user.role}</code>) không được phép xem báo cáo quản trị hệ thống.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild variant="outline" className="w-full">
              <Link to="/">Quay về trang chủ</Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    )
  }

  const isLoading = !dateRangeError && reportState.key !== requestKey
  const activeError = dateRangeError || (reportState.key === requestKey ? reportState.error : null)
  const reportData = reportState.data

  const netRevenue = reportData?.netRevenue ?? {
    gross_revenue: 0,
    total_paid_count: 0,
    total_refunded: 0,
    total_refund_count: 0,
    net_revenue: 0,
  }
  const bookingStatus = reportData?.bookingStatus ?? {
    total_bookings: 0,
    details: [],
  }
  const cancellationRate = reportData?.cancellationRate ?? {
    total_bookings: 0,
    total_cancelled: 0,
    cancellation_rate: 0,
    by_reason: [],
  }
  const topBooked = reportData?.topBooked ?? {
    top_doctors: [],
    top_specialties: [],
  }

  const maxDoctorCount = Math.max(1, ...topBooked.top_doctors.map((d) => Number(d.booking_count || 0)))
  const maxSpecialtyCount = Math.max(1, ...topBooked.top_specialties.map((s) => Number(s.booking_count || 0)))

  return (
    <div className="min-h-screen bg-background pb-16">
      {/* Admin Header Banner */}
      <div className="bg-sage-900 text-white py-8 px-4 sm:px-6 lg:px-8 shadow-inner">
        <div className="max-w-7xl mx-auto flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
          <div>
            <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded bg-emerald-500/20 text-emerald-300 text-xs font-bold uppercase tracking-wider mb-2">
              <BarChart3 className="w-3.5 h-3.5" />
              <span>Dữ liệu thực từ API • DL-25 / CF-53</span>
            </div>
            <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
              Báo Cáo & Thống Kê Vận Hành
            </h1>
            <p className="text-xs sm:text-sm text-slate-300 mt-1">
              Tổng hợp trực tiếp từ Backend Admin Reports API: 9 trạng thái lịch, Doanh thu ròng, Tỷ lệ hủy và Xếp hạng nổi bật.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            <div className="hidden md:flex bg-white px-3 py-1.5 rounded-lg shadow-xs">
              <img src="/logo.png" alt="MedSi" className="h-8 w-auto object-contain" />
            </div>
            <Button asChild variant="outline" className="bg-white/10 hover:bg-white/20 text-white border-white/20 text-xs font-semibold">
              <Link to="/admin/bookings">
                <ClipboardList className="w-4 h-4 mr-1.5 text-amber-400" />
                <span>Quản Lý Lịch Hẹn</span>
              </Link>
            </Button>
            <Button asChild variant="outline" className="bg-white/10 hover:bg-white/20 text-white border-white/20 text-xs font-semibold">
              <Link to="/admin/catalog">
                <Database className="w-4 h-4 mr-1.5 text-amber-400" />
                <span>Danh Mục & Slots</span>
              </Link>
            </Button>
          </div>
        </div>
      </div>

      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 space-y-6">
        {/* Filter Bar */}
        <Card className="border-slate-200 shadow-sm">
          <CardContent className="p-4 sm:p-5">
            <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 flex-1">
                <div>
                  <label htmlFor="report-from-date" className="text-xs font-semibold text-slate-600 flex items-center gap-1.5 mb-1.5">
                    <CalendarRange className="w-3.5 h-3.5 text-sage-600" />
                    <span>Từ ngày</span>
                  </label>
                  <Input
                    id="report-from-date"
                    type="date"
                    value={filters.from_date}
                    onChange={(e) => setFilters((prev) => ({ ...prev, from_date: e.target.value }))}
                  />
                </div>
                <div>
                  <label htmlFor="report-to-date" className="text-xs font-semibold text-slate-600 flex items-center gap-1.5 mb-1.5">
                    <CalendarRange className="w-3.5 h-3.5 text-sage-600" />
                    <span>Đến ngày</span>
                  </label>
                  <Input
                    id="report-to-date"
                    type="date"
                    value={filters.to_date}
                    onChange={(e) => setFilters((prev) => ({ ...prev, to_date: e.target.value }))}
                  />
                </div>
                <div>
                  <label htmlFor="report-limit" className="text-xs font-semibold text-slate-600 flex items-center gap-1.5 mb-1.5">
                    <Award className="w-3.5 h-3.5 text-sage-600" />
                    <span>Số lượng Top xếp hạng</span>
                  </label>
                  <select
                    id="report-limit"
                    value={filters.limit}
                    onChange={(e) => setFilters((prev) => ({ ...prev, limit: Number(e.target.value) }))}
                    className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-500"
                  >
                    <option value={5}>Top 5</option>
                    <option value={10}>Top 10</option>
                    <option value={20}>Top 20</option>
                  </select>
                </div>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                <Button type="button" variant="outline" size="sm" onClick={() => applyPreset(null)}>
                  Tất cả
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => applyPreset(0)}>
                  Hôm nay
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => applyPreset(7)}>
                  7 ngày
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => applyPreset(30)}>
                  30 ngày
                </Button>
                <Button
                  type="button"
                  size="sm"
                  disabled={isLoading}
                  onClick={() => setRevision((r) => r + 1)}
                  className="bg-sage-700 hover:bg-sage-800 text-white"
                >
                  <RefreshCw className={`w-3.5 h-3.5 mr-1.5 ${isLoading ? "animate-spin" : ""}`} />
                  <span>Làm mới</span>
                </Button>
              </div>
            </div>
          </CardContent>
        </Card>

        {activeError && (
          <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-rose-800 text-sm">
            <div className="flex items-center gap-2.5">
              <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
              <span>{activeError}</span>
            </div>
            {!dateRangeError && (
              <Button type="button" variant="outline" size="sm" onClick={() => setRevision((r) => r + 1)}>
                Thử lại
              </Button>
            )}
          </div>
        )}

        {/* Section 1: Net Revenue & Overview KPIs */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Tổng Thu Thành Công</span>
              <DollarSign className="w-4 h-4 text-emerald-600" />
            </div>
            <div className="text-2xl font-extrabold text-slate-900 mt-2" data-testid="metric-gross-revenue">
              {formatVnd(netRevenue.gross_revenue)}
            </div>
            <span className="text-xs text-slate-500 mt-1 block">
              {netRevenue.total_paid_count} giao dịch đã thanh toán
            </span>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-rose-200 bg-rose-50/30 shadow-sm">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-bold text-rose-700 uppercase tracking-wider">Tổng Hoàn Thành Công</span>
              <RotateCcw className="w-4 h-4 text-rose-600" />
            </div>
            <div className="text-2xl font-extrabold text-rose-700 mt-2" data-testid="metric-total-refunded">
              {formatVnd(netRevenue.total_refunded)}
            </div>
            <span className="text-xs text-rose-600 mt-1 block">
              {netRevenue.total_refund_count} lệnh hoàn đã giải ngân
            </span>
          </div>

          <div className="bg-sage-900 text-white p-5 rounded-2xl shadow-sm">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-bold text-sage-200 uppercase tracking-wider">Doanh Thu Ròng (Net)</span>
              <TrendingUp className="w-4 h-4 text-amber-400" />
            </div>
            <div className="text-2xl font-extrabold text-white mt-2" data-testid="metric-net-revenue">
              {formatVnd(netRevenue.net_revenue)}
            </div>
            <span className="text-xs text-sage-200 mt-1 block">
              Công thức DL-25: Tổng thu − Tổng hoàn
            </span>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-amber-200 bg-amber-50/30 shadow-sm">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-bold text-amber-800 uppercase tracking-wider">Tổng Lịch & Tỷ Lệ Hủy</span>
              <XCircle className="w-4 h-4 text-amber-600" />
            </div>
            <div className="text-2xl font-extrabold text-slate-900 mt-2" data-testid="metric-cancellation-rate">
              {cancellationRate.cancellation_rate}%
            </div>
            <span className="text-xs text-slate-600 mt-1 block">
              {cancellationRate.total_cancelled} hủy / {bookingStatus.total_bookings} tổng lịch hẹn
            </span>
          </div>
        </div>

        {/* Section 2 & Section 3 */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Báo cáo 1: Phân bổ 9 trạng thái lịch hẹn */}
          <Card className="lg:col-span-2 border-slate-200">
            <CardHeader className="pb-4">
              <div className="flex items-center justify-between gap-2">
                <div>
                  <CardTitle className="text-lg">Báo cáo 1: Phân Bổ 9 Trạng Thái Lịch Hẹn</CardTitle>
                  <CardDescription>
                    Thống kê toàn bộ 9 trạng thái chuẩn theo vòng đời State Machine (RPT-ADM-01)
                  </CardDescription>
                </div>
                <Badge variant="info">Tổng: {bookingStatus.total_bookings} lịch</Badge>
              </div>
            </CardHeader>
            <CardContent className="space-y-3.5">
              {bookingStatus.details.length === 0 ? (
                <p className="text-sm text-slate-500 py-6 text-center">
                  {isLoading ? "Đang tải dữ liệu phân bổ trạng thái…" : "Chưa có dữ liệu lịch hẹn."}
                </p>
              ) : (
                bookingStatus.details.map((item) => {
                  const style = STATUS_BADGE_MAP[item.status] || { variant: "secondary", barClass: "bg-slate-400" }
                  const barWidth = Math.max(item.percentage > 0 ? 4 : 0, Math.min(100, Number(item.percentage || 0)))
                  return (
                    <div key={item.status} className="space-y-1.5">
                      <div className="flex items-center justify-between gap-2 text-sm">
                        <div className="flex items-center gap-2 min-w-0">
                          <Badge variant={style.variant} className="shrink-0">
                            {item.status}
                          </Badge>
                          <span className="font-medium text-slate-800 truncate">{item.label}</span>
                        </div>
                        <div className="text-right shrink-0 text-xs sm:text-sm font-semibold text-slate-700">
                          {item.count} <span className="text-slate-400 font-normal">({item.percentage}%)</span>
                        </div>
                      </div>
                      <div className="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                        <div
                          className={`h-full rounded-full transition-all duration-300 ${style.barClass}`}
                          style={{ width: `${barWidth}%` }}
                        />
                      </div>
                    </div>
                  )
                })
              )}
            </CardContent>
          </Card>

          {/* Báo cáo 3: Tỷ lệ hủy theo nguyên nhân */}
          <Card className="border-slate-200">
            <CardHeader className="pb-4">
              <div className="flex items-center justify-between gap-2">
                <div>
                  <CardTitle className="text-lg">Báo cáo 3: Lý Do Hủy Lịch</CardTitle>
                  <CardDescription>
                    Phân tích nguyên nhân theo mã <code>cancel_reason_code</code> (RPT-ADM-03)
                  </CardDescription>
                </div>
                <Badge variant={cancellationRate.total_cancelled > 0 ? "danger" : "secondary"}>
                  {cancellationRate.total_cancelled} ca hủy
                </Badge>
              </div>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="rounded-xl bg-slate-50 border border-slate-200 p-3.5 flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-600 uppercase tracking-wider">Tỷ lệ hủy chung</span>
                <span className="text-lg font-extrabold text-rose-600">{cancellationRate.cancellation_rate}%</span>
              </div>

              {cancellationRate.by_reason.length === 0 ? (
                <div className="py-8 text-center text-sm text-slate-500">
                  Không có lịch hủy trong khoảng thời gian đã chọn.
                </div>
              ) : (
                <div className="space-y-3">
                  {cancellationRate.by_reason.map((item) => (
                    <div key={item.reason_code} className="rounded-xl border border-slate-200 p-3 space-y-1.5">
                      <div className="flex items-start justify-between gap-2">
                        <div>
                          <div className="text-sm font-semibold text-slate-800">
                            {CANCEL_REASON_LABELS[item.reason_code] || item.reason_code}
                          </div>
                          <code className="text-[11px] text-slate-400">{item.reason_code}</code>
                        </div>
                        <div className="text-right shrink-0">
                          <span className="text-sm font-bold text-slate-900">{item.count} lượt</span>
                          <span className="block text-xs text-rose-600 font-semibold">
                            {item.percentage_of_cancelled}%
                          </span>
                        </div>
                      </div>
                      <div className="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                        <div
                          className="h-full rounded-full bg-rose-500"
                          style={{ width: `${Math.min(100, Number(item.percentage_of_cancelled || 0))}%` }}
                        />
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </CardContent>
          </Card>
        </div>

        {/* Section 4: Top Doctors & Top Specialties */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <Card className="border-slate-200">
            <CardHeader className="pb-4">
              <div className="flex items-center gap-2">
                <Stethoscope className="w-5 h-5 text-sage-600" />
                <div>
                  <CardTitle className="text-lg">Báo cáo 4A: Top Bác Sĩ Được Đặt Nhiều Nhất</CardTitle>
                  <CardDescription>Xếp hạng theo tổng lượt đặt lịch phát sinh (RPT-ADM-04)</CardDescription>
                </div>
              </div>
            </CardHeader>
            <CardContent>
              {topBooked.top_doctors.length === 0 ? (
                <p className="text-sm text-slate-500 py-6 text-center">Chưa có dữ liệu đặt khám bác sĩ.</p>
              ) : (
                <div className="space-y-3">
                  {topBooked.top_doctors.map((doc, idx) => {
                    const widthPct = Math.round((Number(doc.booking_count || 0) / maxDoctorCount) * 100)
                    return (
                      <div key={doc.doctor_id} className="rounded-xl border border-slate-200 p-3.5 space-y-2">
                        <div className="flex items-center justify-between gap-3">
                          <div className="flex items-center gap-3 min-w-0">
                            <span className="w-7 h-7 rounded-full bg-sage-100 text-sage-800 text-xs font-extrabold flex items-center justify-center shrink-0">
                              #{idx + 1}
                            </span>
                            <div className="min-w-0">
                              <div className="text-sm font-bold text-slate-900 truncate">{doc.doctor_name}</div>
                              <div className="text-xs text-slate-500 truncate">
                                {[doc.title, doc.specialty_name].filter(Boolean).join(" • ") || "Chưa cập nhật chuyên khoa"}
                              </div>
                            </div>
                          </div>
                          <Badge variant="info" className="shrink-0">
                            {doc.booking_count} lượt đặt
                          </Badge>
                        </div>
                        <div className="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                          <div className="h-full rounded-full bg-sage-600" style={{ width: `${widthPct}%` }} />
                        </div>
                      </div>
                    )
                  })}
                </div>
              )}
            </CardContent>
          </Card>

          <Card className="border-slate-200">
            <CardHeader className="pb-4">
              <div className="flex items-center gap-2">
                <Award className="w-5 h-5 text-amber-600" />
                <div>
                  <CardTitle className="text-lg">Báo cáo 4B: Top Chuyên Khoa Phổ Biến</CardTitle>
                  <CardDescription>Xếp hạng chuyên khoa theo tổng lượt đặt qua ca khám (RPT-ADM-04)</CardDescription>
                </div>
              </div>
            </CardHeader>
            <CardContent>
              {topBooked.top_specialties.length === 0 ? (
                <p className="text-sm text-slate-500 py-6 text-center">Chưa có dữ liệu chuyên khoa được đặt.</p>
              ) : (
                <div className="space-y-3">
                  {topBooked.top_specialties.map((spec, idx) => {
                    const widthPct = Math.round((Number(spec.booking_count || 0) / maxSpecialtyCount) * 100)
                    return (
                      <div key={spec.specialty_id} className="rounded-xl border border-slate-200 p-3.5 space-y-2">
                        <div className="flex items-center justify-between gap-3">
                          <div className="flex items-center gap-3 min-w-0">
                            <span className="w-7 h-7 rounded-full bg-amber-100 text-amber-800 text-xs font-extrabold flex items-center justify-center shrink-0">
                              #{idx + 1}
                            </span>
                            <div className="min-w-0">
                              <div className="text-sm font-bold text-slate-900 truncate">{spec.specialty_name}</div>
                              <code className="text-[11px] text-slate-400">{spec.specialty_code}</code>
                            </div>
                          </div>
                          <Badge variant="warning" className="shrink-0">
                            {spec.booking_count} lượt đặt
                          </Badge>
                        </div>
                        <div className="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                          <div className="h-full rounded-full bg-amber-500" style={{ width: `${widthPct}%` }} />
                        </div>
                      </div>
                    )
                  })}
                </div>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </div>
  )
}
