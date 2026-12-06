import { useEffect, useMemo, useState } from "react"
import { Link } from "react-router-dom"
import {
  AlertTriangle,
  CheckCircle2,
  ClipboardList,
  CreditCard,
  Eye,
  PlayCircle,
  RefreshCw,
  Search,
  UserCheck,
  UserX,
  XCircle,
} from "lucide-react"
import adminApi from "@/api/adminApi"
import AdminGuard from "@/components/admin/AdminGuard"
import AdminHeader from "@/components/admin/AdminHeader"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import {
  ACTOR_ROLE_LABELS,
  BOOKING_STATUS_META,
  BOOKING_TYPE_LABELS,
  CANCEL_REASON_LABELS,
  PAYMENT_STATUS_META,
  REFUND_STATUS_META,
  TICKET_STATUS_META,
  formatDateTimeVN,
  formatDateVN,
  formatVnd,
} from "@/lib/adminFormatters"

const ALL_STATUSES = [
  "pending_payment",
  "pending_approval",
  "confirmed",
  "checked_in",
  "completed",
  "cancelled",
  "expired",
  "rejected",
  "no_show",
]

function getPatientName(booking) {
  return (
    booking?.patient_snapshot?.full_name ||
    booking?.patient_profile?.full_name ||
    booking?.user?.name ||
    "Chưa có tên"
  )
}

function getPatientPhone(booking) {
  return (
    booking?.patient_snapshot?.phone ||
    booking?.patient_profile?.phone ||
    booking?.user?.phone ||
    "—"
  )
}

function getProviderLabel(booking) {
  if (booking?.doctor?.name) return booking.doctor.name
  if (booking?.hospital?.name) return booking.hospital.name
  return booking?.booking_type === "hospital" ? "Bệnh viện" : "Bác sĩ"
}

function AdminBookingsContent() {
  const [activeTab, setActiveTab] = useState("all") // all | noshow
  const [searchTerm, setSearchTerm] = useState("")
  const [statusFilter, setStatusFilter] = useState("all")
  const [revision, setRevision] = useState(0)
  const [dataState, setDataState] = useState({
    key: null,
    bookings: [],
    eligibleNoShows: [],
    error: null,
  })

  const [busyId, setBusyId] = useState(null)
  const [feedback, setFeedback] = useState(null)
  const [detailBooking, setDetailBooking] = useState(null)

  // Modal state for reject override, no-show confirm, or E12 complaint resolution
  const [rejectModal, setRejectModal] = useState(null)
  const [rejectReason, setRejectReason] = useState("")

  const [noShowModal, setNoShowModal] = useState(null)
  const [noShowReason, setNoShowReason] = useState("Bệnh nhân không đến đúng giờ và chưa quét QR check-in")

  const [complaintModal, setComplaintModal] = useState(null)
  const [complaintResolution, setComplaintResolution] = useState("accept")
  const [complaintNotes, setComplaintNotes] = useState("")

  const requestKey = `bookings:${revision}`

  useEffect(() => {
    let cancelled = false
    Promise.all([adminApi.getBookings(), adminApi.getEligibleNoShows()])
      .then(([bookingsRes, eligibleRes]) => {
        if (!cancelled) {
          setDataState({
            key: requestKey,
            bookings: Array.isArray(bookingsRes?.data) ? bookingsRes.data : [],
            eligibleNoShows: Array.isArray(eligibleRes?.data) ? eligibleRes.data : [],
            error: null,
          })
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setDataState((prev) => ({
            key: requestKey,
            bookings: prev.bookings,
            eligibleNoShows: prev.eligibleNoShows,
            error: err?.message || "Không thể tải danh sách lịch hẹn từ API.",
          }))
        }
      })
    return () => {
      cancelled = true
    }
  }, [requestKey])

  const bookings = dataState.bookings
  const eligibleNoShows = dataState.eligibleNoShows
  const isLoading = dataState.key !== requestKey
  const loadError = dataState.key === requestKey ? dataState.error : null

  const metrics = useMemo(() => {
    const countBy = (st) => bookings.filter((b) => b.status === st).length
    return {
      total: bookings.length,
      pendingPayment: countBy("pending_payment"),
      pendingApproval: countBy("pending_approval"),
      confirmed: countBy("confirmed") + countBy("checked_in"),
      completed: countBy("completed"),
      noShow: countBy("no_show"),
    }
  }, [bookings])

  const filteredBookings = useMemo(() => {
    const q = searchTerm.trim().toLowerCase()
    return bookings.filter((b) => {
      if (statusFilter !== "all" && b.status !== statusFilter) return false
      if (!q) return true
      return [
        b.code,
        getPatientName(b),
        getPatientPhone(b),
        getProviderLabel(b),
        b.ticket?.ticket_code,
      ]
        .filter(Boolean)
        .some((v) => String(v).toLowerCase().includes(q))
    })
  }, [bookings, searchTerm, statusFilter])

  const noShowBookings = useMemo(
    () => bookings.filter((b) => b.status === "no_show"),
    [bookings]
  )

  const handleOverrideAction = async (booking, actionType) => {
    const promptLabels = {
      check_in: `Nhập lý do ghi nhận tiếp nhận thủ công cho lịch hẹn #${booking.code}:`,
      complete: `Nhập lý do xác nhận hoàn thành khám cho lịch hẹn #${booking.code}:`,
      cancel: `Nhập lý do hủy lịch hẹn #${booking.code}:`,
    }
    const reason = window.prompt(promptLabels[actionType] || "Nhập lý do thực hiện thao tác:")?.trim()
    if (!reason) return

    setBusyId(booking.id)
    setFeedback(null)
    try {
      let res
      if (actionType === "check_in") {
        res = await adminApi.manualCheckIn(booking.id, reason)
      } else if (actionType === "complete") {
        res = await adminApi.manualComplete(booking.id, reason)
      } else {
        res = await adminApi.cancelBooking(booking.id, reason)
      }
      setFeedback({
        type: "success",
        text: res?.message || `Đã cập nhật lịch #${booking.code}.`,
      })
      setRevision((r) => r + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Không thể thực hiện thao tác." })
    } finally {
      setBusyId(null)
    }
  }

  const handleConfirmPayment = async (booking) => {
    setBusyId(booking.id)
    setFeedback(null)
    try {
      const res = await adminApi.demoSimulatePayment(booking.id, "Quản trị viên xác nhận thanh toán trực tiếp")
      setFeedback({
        type: "success",
        text: res?.message || `Đã xác nhận thanh toán cho lịch #${booking.code}.`,
      })
      setRevision((r) => r + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Xác nhận thanh toán thất bại." })
    } finally {
      setBusyId(null)
    }
  }

  const handleApproveBooking = async (booking) => {
    setBusyId(booking.id)
    setFeedback(null)
    try {
      const res = await adminApi.demoOverrideDecision(
        booking.id,
        "approve",
        "Quản trị viên duyệt lịch khám"
      )
      setFeedback({
        type: "success",
        text: res?.message || `Đã duyệt lịch #${booking.code} sang trạng thái Đã xác nhận.`,
      })
      setRevision((r) => r + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Không thể duyệt lịch khám." })
    } finally {
      setBusyId(null)
    }
  }

  const submitRejectBooking = async (e) => {
    e.preventDefault()
    if (!rejectModal) return
    setBusyId(rejectModal.id)
    setFeedback(null)
    try {
      const res = await adminApi.demoOverrideDecision(
        rejectModal.id,
        "reject",
        rejectReason.trim() || "Quản trị viên từ chối lịch khám"
      )
      setFeedback({
        type: "success",
        text: res?.message || `Đã từ chối lịch #${rejectModal.code}.`,
      })
      setRejectModal(null)
      setRejectReason("")
      setRevision((r) => r + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Không thể từ chối lịch khám." })
    } finally {
      setBusyId(null)
    }
  }

  const submitConfirmNoShow = async (e) => {
    e.preventDefault()
    if (!noShowModal) return
    setBusyId(noShowModal.id)
    setFeedback(null)
    try {
      const res = await adminApi.confirmNoShow(noShowModal.id, noShowReason.trim())
      setFeedback({
        type: "success",
        text: res?.message || `Đã xác nhận ghi nhận vắng mặt cho lịch #${noShowModal.code}.`,
      })
      setNoShowModal(null)
      setRevision((r) => r + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Không thể xác nhận ghi vắng." })
    } finally {
      setBusyId(null)
    }
  }

  const openComplaintModal = (booking) => {
    setComplaintModal(booking)
    setComplaintResolution("accept")
    setComplaintNotes("Bệnh nhân có lý do bất khả kháng hợp lệ")
  }

  const submitComplaint = async (e) => {
    e.preventDefault()
    if (!complaintModal) return
    setBusyId(complaintModal.id)
    setFeedback(null)
    try {
      const res = await adminApi.resolveNoShowComplaint(
        complaintModal.id,
        complaintResolution,
        complaintNotes.trim()
      )
      const createdRefund = res?.data?.refund
      const refundStatusLabel = REFUND_STATUS_META[createdRefund?.status]?.label || "Chờ xử lý"
      setFeedback({
        type: "success",
        text: createdRefund
          ? `Đã chấp nhận khiếu nại #${complaintModal.code} và tạo yêu cầu hoàn ${formatVnd(createdRefund.amount)} (trạng thái: ${refundStatusLabel}).`
          : `Đã từ chối khiếu nại lịch #${complaintModal.code}.`,
        linkToRefunds: Boolean(createdRefund),
      })
      setComplaintModal(null)
      setRevision((r) => r + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Không thể xử lý khiếu nại." })
    } finally {
      setBusyId(null)
    }
  }

  return (
    <div className="min-h-screen bg-background pb-16">
      <AdminHeader
        badge="Quản Trị Lịch Hẹn"
        badgeIcon={ClipboardList}
        title="Quản Lý Lịch Hẹn & Xử Lý Vắng Mặt"
        subtitle="Theo dõi toàn bộ 9 trạng thái lịch khám, điều phối duyệt/thanh toán và xử lý trường hợp vắng mặt."
      />

      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 space-y-6">
        {/* KPI Cards */}
        <div className="grid grid-cols-2 lg:grid-cols-6 gap-3">
          <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <span className="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Tổng Lịch Hẹn</span>
            <div className="text-2xl font-bold text-slate-900 mt-1">{metrics.total}</div>
          </div>
          <div className="bg-white p-4 rounded-2xl border border-amber-200 bg-amber-50/30 shadow-sm">
            <span className="text-[11px] font-bold text-amber-700 uppercase tracking-wider block">Chờ Thanh Toán</span>
            <div className="text-2xl font-bold text-amber-600 mt-1">{metrics.pendingPayment}</div>
          </div>
          <div className="bg-white p-4 rounded-2xl border border-sky-200 bg-sky-50/30 shadow-sm">
            <span className="text-[11px] font-bold text-sky-700 uppercase tracking-wider block">Chờ BS Duyệt</span>
            <div className="text-2xl font-bold text-sky-600 mt-1">{metrics.pendingApproval}</div>
          </div>
          <div className="bg-white p-4 rounded-2xl border border-emerald-200 bg-emerald-50/30 shadow-sm">
            <span className="text-[11px] font-bold text-emerald-700 uppercase tracking-wider block">Đã Xác Nhận</span>
            <div className="text-2xl font-bold text-emerald-600 mt-1">{metrics.confirmed}</div>
          </div>
          <div className="bg-white p-4 rounded-2xl border border-purple-200 bg-purple-50/30 shadow-sm">
            <span className="text-[11px] font-bold text-purple-700 uppercase tracking-wider block">Hoàn Thành</span>
            <div className="text-2xl font-bold text-purple-600 mt-1">{metrics.completed}</div>
          </div>
          <div className="bg-white p-4 rounded-2xl border border-rose-200 bg-rose-50/30 shadow-sm">
            <span className="text-[11px] font-bold text-rose-700 uppercase tracking-wider block">Đủ ĐK / Vắng Mặt</span>
            <div className="text-2xl font-bold text-rose-600 mt-1">
              {eligibleNoShows.length} / {metrics.noShow}
            </div>
          </div>
        </div>

        {/* Feedback / Error Banner */}
        {(feedback || loadError) && (
          <div
            role="alert"
            className={`rounded-xl border px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-sm ${
              feedback?.type === "success"
                ? "border-emerald-200 bg-emerald-50 text-emerald-800"
                : "border-rose-200 bg-rose-50 text-rose-800"
            }`}
          >
            <div className="flex items-center gap-2.5">
              {feedback?.type === "success" ? (
                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              ) : (
                <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
              )}
              <span>{feedback?.text || loadError}</span>
            </div>
            <div className="flex items-center gap-3 shrink-0">
              {feedback?.linkToRefunds && (
                <Link to="/admin/refunds" className="text-xs font-bold underline">
                  Sang Duyệt Hoàn Tiền →
                </Link>
              )}
              {feedback && (
                <button type="button" onClick={() => setFeedback(null)} className="text-xs font-semibold underline">
                  Đóng
                </button>
              )}
            </div>
          </div>
        )}

        <Link to="/admin/operations" className="inline-block text-sm font-semibold text-sage-800 underline">Điều hành và tài khoản bác sĩ</Link>

        {/* Top Tabs */}
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setActiveTab("all")}
              className={`px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition-all ${
                activeTab === "all"
                  ? "bg-slate-900 text-white shadow-xs"
                  : "bg-white text-slate-600 hover:bg-slate-100 border border-slate-200"
              }`}
            >
              <PlayCircle className="w-4 h-4 text-amber-400" />
              <span>Tất Cả Lịch Hẹn ({bookings.length})</span>
            </button>
            <button
              type="button"
              onClick={() => setActiveTab("noshow")}
              className={`px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition-all ${
                activeTab === "noshow"
                  ? "bg-slate-900 text-white shadow-xs"
                  : "bg-white text-slate-600 hover:bg-slate-100 border border-slate-200"
              }`}
            >
              <UserX className="w-4 h-4 text-rose-400" />
              <span>Không Đến Khám & Khiếu Nại ({eligibleNoShows.length} chờ xác nhận)</span>
            </button>
          </div>

          <Button
            type="button"
            size="sm"
            variant="outline"
            disabled={isLoading}
            onClick={() => setRevision((r) => r + 1)}
          >
            <RefreshCw className={`w-3.5 h-3.5 mr-1.5 ${isLoading ? "animate-spin" : ""}`} />
            <span>Làm mới</span>
          </Button>
        </div>

        {/* TAB 1: ALL BOOKINGS */}
        {activeTab === "all" && (
          <div className="space-y-4">
            <Card className="border-slate-200 shadow-sm">
              <CardContent className="p-4 flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
                <div className="relative flex-1 max-w-md">
                  <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                  <Input
                    value={searchTerm}
                    onChange={(e) => setSearchTerm(e.target.value)}
                    placeholder="Tìm mã lịch hẹn, tên bệnh nhân, SĐT, bác sĩ/bệnh viện, mã phiếu…"
                    className="pl-9"
                  />
                </div>
                <select
                  value={statusFilter}
                  onChange={(e) => setStatusFilter(e.target.value)}
                  className="h-10 rounded-md border border-slate-200 bg-white px-3 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-sage-500"
                >
                  <option value="all">Tất cả 9 trạng thái ({bookings.length})</option>
                  {ALL_STATUSES.map((st) => (
                    <option key={st} value={st}>
                      {BOOKING_STATUS_META[st]?.label || st} ({bookings.filter((b) => b.status === st).length})
                    </option>
                  ))}
                </select>
              </CardContent>
            </Card>

            <Card className="border-slate-200 shadow-sm overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full text-left border-collapse">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      <th className="py-3.5 px-4">Mã Lịch / Vé</th>
                      <th className="py-3.5 px-4">Bệnh Nhân</th>
                      <th className="py-3.5 px-4">Nơi Khám & Khung Giờ</th>
                      <th className="py-3.5 px-4">Thanh Toán</th>
                      <th className="py-3.5 px-4">Trạng Thái</th>
                      <th className="py-3.5 px-4 text-right">Thao Tác</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 text-sm">
                    {filteredBookings.length === 0 ? (
                      <tr>
                        <td colSpan={6} className="py-10 text-center text-slate-500">
                          {isLoading ? "Đang tải danh sách lịch hẹn…" : "Không tìm thấy lịch hẹn nào."}
                        </td>
                      </tr>
                    ) : (
                      filteredBookings.map((b) => {
                        const meta = BOOKING_STATUS_META[b.status] || { label: b.status, variant: "secondary" }
                        const isBusy = busyId === b.id
                        return (
                          <tr key={b.id} className="hover:bg-slate-50/70 align-top">
                            <td className="py-4 px-4 space-y-1">
                              <div className="font-mono font-bold text-slate-900">{b.code}</div>
                              <div className="text-[11px] uppercase font-semibold text-slate-500">
                                {b.booking_type === "hospital" ? "Đặt bệnh viện" : "Đặt bác sĩ"}
                              </div>
                              {b.ticket?.ticket_code && (
                                <div className="text-xs font-mono text-sage-700">
                                  Vé: {b.ticket.ticket_code} ({TICKET_STATUS_META[b.ticket.status]?.label || b.ticket.status})
                                </div>
                              )}
                            </td>

                            <td className="py-4 px-4 space-y-0.5">
                              <div className="font-semibold text-slate-900">{getPatientName(b)}</div>
                              <div className="text-xs text-slate-500">{getPatientPhone(b)}</div>
                            </td>

                            <td className="py-4 px-4 space-y-0.5">
                              <div className="font-semibold text-slate-800">{getProviderLabel(b)}</div>
                              <div className="text-xs text-slate-500">
                                {b.doctor?.specialty?.name || b.exam_type?.name || "Chuyên khoa"}
                              </div>
                              {b.slot && (
                                <div className="text-xs text-slate-600">
                                  {formatDateVN(b.slot.work_date)} • {String(b.slot.start_time).slice(0, 5)}–
                                  {String(b.slot.end_time).slice(0, 5)}
                                </div>
                              )}
                            </td>

                            <td className="py-4 px-4 space-y-0.5 text-xs">
                              <div className="font-bold text-slate-900">
                                {b.payment ? formatVnd(b.payment.total_amount) : "—"}
                              </div>
                              <div className="text-slate-500">
                                {PAYMENT_STATUS_META[b.payment?.status]?.label || "Chưa tạo"}
                              </div>
                            </td>

                            <td className="py-4 px-4">
                              <Badge variant={meta.variant}>{meta.label}</Badge>
                            </td>

                            <td className="py-4 px-4 text-right">
                              <div className="flex flex-wrap justify-end gap-1.5">
                                {b.status === "pending_payment" && b.payment?.method !== "store_pay" && (
                                  <Button
                                    type="button"
                                    size="sm"
                                    disabled={isBusy}
                                    onClick={() => handleConfirmPayment(b)}
                                    className="bg-amber-600 hover:bg-amber-700 text-white text-xs"
                                  >
                                    <CreditCard className="w-3.5 h-3.5 mr-1" />
                                    <span>Xác nhận thanh toán</span>
                                  </Button>
                                )}
                                {b.status === "confirmed" && (
                                  <>
                                    <Button
                                      type="button"
                                      size="sm"
                                      disabled={isBusy}
                                      onClick={() => handleOverrideAction(b, "check_in")}
                                      className="bg-sky-600 hover:bg-sky-700 text-white text-xs"
                                    >
                                      <CheckCircle2 className="w-3.5 h-3.5 mr-1" />
                                      <span>Tiếp nhận</span>
                                    </Button>
                                    <Button
                                      type="button"
                                      size="sm"
                                      variant="outline"
                                      disabled={isBusy}
                                      onClick={() => handleOverrideAction(b, "cancel")}
                                      className="border-rose-300 text-rose-700 hover:bg-rose-50 text-xs"
                                    >
                                      <XCircle className="w-3.5 h-3.5 mr-1" />
                                      <span>Hủy</span>
                                    </Button>
                                  </>
                                )}
                                {b.status === "checked_in" && (
                                  <Button
                                    type="button"
                                    size="sm"
                                    disabled={isBusy}
                                    onClick={() => handleOverrideAction(b, "complete")}
                                    className="bg-purple-600 hover:bg-purple-700 text-white text-xs"
                                  >
                                    <CheckCircle2 className="w-3.5 h-3.5 mr-1" />
                                    <span>Đã khám</span>
                                  </Button>
                                )}
                                {b.status === "pending_approval" && (
                                  <>
                                    <Button
                                      type="button"
                                      size="sm"
                                      disabled={isBusy}
                                      onClick={() => handleApproveBooking(b)}
                                      className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs"
                                    >
                                      <UserCheck className="w-3.5 h-3.5 mr-1" />
                                      <span>Duyệt lịch</span>
                                    </Button>
                                    <Button
                                      type="button"
                                      size="sm"
                                      variant="outline"
                                      disabled={isBusy}
                                      onClick={() => setRejectModal(b)}
                                      className="border-rose-300 text-rose-700 hover:bg-rose-50 text-xs"
                                    >
                                      <XCircle className="w-3.5 h-3.5 mr-1" />
                                      <span>Từ chối</span>
                                    </Button>
                                  </>
                                )}
                                {b.status === "no_show" && (
                                  <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={isBusy}
                                    onClick={() => openComplaintModal(b)}
                                    className="border-amber-300 text-amber-800 hover:bg-amber-50 text-xs"
                                  >
                                    <span>Xử lý khiếu nại</span>
                                  </Button>
                                )}
                                <Button
                                  type="button"
                                  size="sm"
                                  variant="outline"
                                  onClick={() => setDetailBooking(b)}
                                  className="text-xs"
                                >
                                  <Eye className="w-3.5 h-3.5 mr-1" />
                                  <span>Chi tiết</span>
                                </Button>
                              </div>
                            </td>
                          </tr>
                        )
                      })
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
          </div>
        )}

        {/* TAB 2: NO-SHOW CONSOLE */}
        {activeTab === "noshow" && (
          <div className="space-y-6">
            {/* Section A: Eligible for No-show */}
            <Card className="border-slate-200 shadow-sm">
              <CardHeader>
                <div className="flex items-center justify-between gap-2">
                  <div>
                    <CardTitle className="text-lg">1. Lịch Hẹn Đủ Điều Kiện Ghi Vắng</CardTitle>
                    <CardDescription>
                      Lịch bác sĩ đã qua giờ bắt đầu &gt;15 phút hoặc lịch bệnh viện đã qua giờ kết thúc &gt;120 phút nhưng chưa quét mã QR tiếp nhận.
                    </CardDescription>
                  </div>
                  <Badge variant={eligibleNoShows.length > 0 ? "warning" : "secondary"}>
                    {eligibleNoShows.length} lịch đủ điều kiện
                  </Badge>
                </div>
              </CardHeader>
              <CardContent>
                {eligibleNoShows.length === 0 ? (
                  <p className="text-sm text-slate-500 py-6 text-center">
                    Hiện không có lịch hẹn nào quá hạn check-in đủ điều kiện đánh dấu vắng mặt.
                  </p>
                ) : (
                  <div className="overflow-x-auto">
                    <table className="w-full text-left border-collapse text-sm">
                      <thead>
                        <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                          <th className="py-3 px-4">Mã Lịch / Vé</th>
                          <th className="py-3 px-4">Bệnh Nhân</th>
                          <th className="py-3 px-4">Cơ Sở / Bác Sĩ</th>
                          <th className="py-3 px-4">Khung Giờ Quá Hạn</th>
                          <th className="py-3 px-4 text-right">Xác Nhận Ghi Vắng</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-100">
                        {eligibleNoShows.map((b) => (
                          <tr key={b.id}>
                            <td className="py-3.5 px-4">
                              <div className="font-mono font-bold">{b.code}</div>
                              <div className="text-xs text-slate-500">{b.ticket?.ticket_code || "Chưa có vé"}</div>
                            </td>
                            <td className="py-3.5 px-4">
                              <div className="font-semibold">{getPatientName(b)}</div>
                              <div className="text-xs text-slate-500">{getPatientPhone(b)}</div>
                            </td>
                            <td className="py-3.5 px-4">{getProviderLabel(b)}</td>
                            <td className="py-3.5 px-4">
                              {b.slot
                                ? `${formatDateVN(b.slot.work_date)} (${String(b.slot.start_time).slice(0, 5)}–${String(b.slot.end_time).slice(0, 5)})`
                                : "—"}
                            </td>
                            <td className="py-3.5 px-4 text-right">
                              <Button
                                type="button"
                                size="sm"
                                disabled={busyId === b.id}
                                onClick={() => setNoShowModal(b)}
                                className="bg-rose-600 hover:bg-rose-700 text-white text-xs"
                              >
                                <UserX className="w-3.5 h-3.5 mr-1" />
                                <span>Xác nhận ghi vắng (0đ)</span>
                              </Button>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </CardContent>
            </Card>

            {/* Section B: Existing no_show bookings for complaint */}
            <Card className="border-slate-200 shadow-sm">
              <CardHeader>
                <div className="flex items-center justify-between gap-2">
                  <div>
                    <CardTitle className="text-lg">2. Tiếp Nhận & Xử Lý Khiếu Nại Vắng Mặt</CardTitle>
                    <CardDescription>
                      Chấp nhận khiếu nại sẽ tạo yêu cầu hoàn 100% phí khám ở trạng thái Đã duyệt để giải ngân bên mục Hoàn tiền.
                    </CardDescription>
                  </div>
                  <Badge variant="secondary">{noShowBookings.length} lịch vắng mặt</Badge>
                </div>
              </CardHeader>
              <CardContent>
                {noShowBookings.length === 0 ? (
                  <p className="text-sm text-slate-500 py-6 text-center">
                    Chưa có lịch nào đang ở trạng thái Vắng mặt.
                  </p>
                ) : (
                  <div className="overflow-x-auto">
                    <table className="w-full text-left border-collapse text-sm">
                      <thead>
                        <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                          <th className="py-3 px-4">Mã Lịch / Vé</th>
                          <th className="py-3 px-4">Bệnh Nhân</th>
                          <th className="py-3 px-4">Cơ Sở / Bác Sĩ</th>
                          <th className="py-3 px-4">Phí Khám Gốc</th>
                          <th className="py-3 px-4 text-right">Xử Lý Khiếu Nại</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-100">
                        {noShowBookings.map((b) => (
                          <tr key={b.id}>
                            <td className="py-3.5 px-4">
                              <div className="font-mono font-bold">{b.code}</div>
                              <div className="text-xs text-slate-500">
                                Vé: {b.ticket?.ticket_code || "—"} ({TICKET_STATUS_META[b.ticket?.status]?.label || "Hết hạn"})
                              </div>
                            </td>
                            <td className="py-3.5 px-4">{getPatientName(b)}</td>
                            <td className="py-3.5 px-4">{getProviderLabel(b)}</td>
                            <td className="py-3.5 px-4 font-bold">
                              {b.payment ? formatVnd(b.payment.exam_fee) : "—"}
                            </td>
                            <td className="py-3.5 px-4 text-right">
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={busyId === b.id}
                                onClick={() => openComplaintModal(b)}
                                className="border-amber-300 text-amber-800 hover:bg-amber-50 text-xs"
                              >
                                Giải quyết khiếu nại
                              </Button>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </CardContent>
            </Card>
          </div>
        )}
      </div>

      {/* Booking Detail Modal */}
      {detailBooking && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 space-y-4 shadow-xl">
            <div className="flex items-center justify-between">
              <h2 className="text-lg font-bold text-slate-900">Chi Tiết Lịch Hẹn #{detailBooking.code}</h2>
              <Badge variant={BOOKING_STATUS_META[detailBooking.status]?.variant || "secondary"}>
                {BOOKING_STATUS_META[detailBooking.status]?.label || detailBooking.status}
              </Badge>
            </div>
            <div className="text-sm space-y-2 text-slate-700">
              <div><strong>Bệnh nhân:</strong> {getPatientName(detailBooking)} ({getPatientPhone(detailBooking)})</div>
              <div><strong>Loại lịch:</strong> {BOOKING_TYPE_LABELS[detailBooking.booking_type] || "Đặt khám"}</div>
              <div><strong>Nơi khám:</strong> {getProviderLabel(detailBooking)}</div>
              <div>
                <strong>Ca khám:</strong>{" "}
                {detailBooking.slot
                  ? `${formatDateVN(detailBooking.slot.work_date)} (${String(detailBooking.slot.start_time).slice(0, 5)}–${String(detailBooking.slot.end_time).slice(0, 5)})`
                  : "—"}
              </div>
              <div>
                <strong>Mã phiếu:</strong>{" "}
                {detailBooking.ticket?.ticket_code
                  ? `${detailBooking.ticket.ticket_code} (${TICKET_STATUS_META[detailBooking.ticket.status]?.label || detailBooking.ticket.status})`
                  : "Chưa phát hành"}
              </div>
              <div>
                <strong>Thanh toán:</strong>{" "}
                {detailBooking.payment
                  ? `${formatVnd(detailBooking.payment.total_amount)} (Đã thu: ${formatVnd(detailBooking.payment.received_amount)} / Đã hoàn: ${formatVnd(detailBooking.payment.refunded_amount)} — ${PAYMENT_STATUS_META[detailBooking.payment.status]?.label || detailBooking.payment.status})`
                  : "Chưa có giao dịch"}
              </div>
              <div><strong>Ngày tạo:</strong> {formatDateTimeVN(detailBooking.created_at)}</div>
              {detailBooking.symptoms && <div><strong>Triệu chứng:</strong> {detailBooking.symptoms}</div>}
              {(detailBooking.status === "cancelled" || detailBooking.cancel_reason || detailBooking.cancelled_at) && (
                <div className="mt-3 rounded-xl border border-rose-200 bg-rose-50/70 p-3 space-y-1 text-rose-950">
                  <div className="text-xs font-bold uppercase tracking-wider text-rose-700">Thông tin hủy lịch</div>
                  <div>
                    <strong>Người thực hiện hủy:</strong>{" "}
                    {detailBooking.cancelled_by_user
                      ? `${ACTOR_ROLE_LABELS[detailBooking.cancelled_by_user.role] || "Hệ thống"}${detailBooking.cancelled_by_user.name ? ` (${detailBooking.cancelled_by_user.name})` : ""}`
                      : "Hệ thống"}
                  </div>
                  {detailBooking.cancel_reason_code && (
                    <div>
                      <strong>Nhóm nguyên nhân:</strong>{" "}
                      {CANCEL_REASON_LABELS[detailBooking.cancel_reason_code] || "Khác"}
                    </div>
                  )}
                  <div><strong>Lý do hủy:</strong> {detailBooking.cancel_reason || "Không có ghi chú"}</div>
                  {detailBooking.cancelled_at && (
                    <div><strong>Thời điểm hủy:</strong> {formatDateTimeVN(detailBooking.cancelled_at)}</div>
                  )}
                </div>
              )}
              {(detailBooking.status === "rejected" || detailBooking.reject_reason) && (
                <div className="mt-3 rounded-xl border border-orange-200 bg-orange-50/70 p-3 space-y-1 text-orange-950">
                  <div className="text-xs font-bold uppercase tracking-wider text-orange-700">Thông tin từ chối</div>
                  <div><strong>Lý do từ chối:</strong> {detailBooking.reject_reason || "Không có ghi chú"}</div>
                  {detailBooking.decided_at && (
                    <div><strong>Thời điểm xử lý:</strong> {formatDateTimeVN(detailBooking.decided_at)}</div>
                  )}
                </div>
              )}
            </div>
            <div className="flex justify-end">
              <Button type="button" onClick={() => setDetailBooking(null)}>Đóng</Button>
            </div>
          </div>
        </div>
      )}

      {/* Reject Modal */}
      {rejectModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">Từ Chối Lịch Hẹn #{rejectModal.code}</h2>
            <form onSubmit={submitRejectBooking} className="space-y-4">
              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1.5">Lý do từ chối</label>
                <textarea
                  rows={3}
                  required
                  value={rejectReason}
                  onChange={(e) => setRejectReason(e.target.value)}
                  placeholder="Ví dụ: Bác sĩ bận lịch phẫu thuật đột xuất…"
                  className="w-full rounded-lg border border-slate-200 p-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-sage-500"
                />
              </div>
              <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={() => setRejectModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busyId === rejectModal.id} className="bg-rose-600 hover:bg-rose-700 text-white">
                  Xác nhận từ chối
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* No-Show Confirm Modal */}
      {noShowModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">Xác Nhận Ghi Vắng #{noShowModal.code}</h2>
            <p className="text-sm text-slate-600">
              Hệ thống sẽ chuyển lịch sang trạng thái <strong>Vắng mặt</strong>, hủy phiếu khám sang <strong>Hết hạn</strong> và áp dụng hoàn <strong>0 ₫</strong>.
            </p>
            <form onSubmit={submitConfirmNoShow} className="space-y-4">
              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1.5">Lý do xác nhận vắng mặt (bắt buộc)</label>
                <textarea
                  rows={2}
                  required
                  value={noShowReason}
                  onChange={(e) => setNoShowReason(e.target.value)}
                  className="w-full rounded-lg border border-slate-200 p-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-sage-500"
                />
              </div>
              <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={() => setNoShowModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busyId === noShowModal.id} className="bg-rose-600 hover:bg-rose-700 text-white">
                  Xác nhận ghi vắng
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Complaint Resolution Modal */}
      {complaintModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">Xử Lý Khiếu Nại Vắng Mặt #{complaintModal.code}</h2>
            <form onSubmit={submitComplaint} className="space-y-4">
              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1.5">Quyết định của quản trị viên</label>
                <select
                  value={complaintResolution}
                  onChange={(e) => setComplaintResolution(e.target.value)}
                  className="w-full h-10 rounded-md border border-slate-200 bg-white px-3 text-sm"
                >
                  <option value="accept">Chấp nhận (Tạo lệnh hoàn 100% phí khám)</option>
                  <option value="reject">Từ chối khiếu nại (Giữ nguyên 0đ)</option>
                </select>
              </div>
              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1.5">Biên bản / Lý do xử lý (bắt buộc)</label>
                <textarea
                  rows={3}
                  required
                  value={complaintNotes}
                  onChange={(e) => setComplaintNotes(e.target.value)}
                  className="w-full rounded-lg border border-slate-200 p-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-sage-500"
                />
              </div>
              <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={() => setComplaintModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busyId === complaintModal.id} className="bg-sage-700 hover:bg-sage-800 text-white">
                  Lưu kết quả xử lý
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}

export default function AdminBookingsPage() {
  return (
    <AdminGuard returnTo="/admin/bookings">
      <AdminBookingsContent />
    </AdminGuard>
  )
}
