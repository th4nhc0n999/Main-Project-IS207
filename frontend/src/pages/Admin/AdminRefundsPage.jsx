import { useEffect, useMemo, useState } from "react"
import {
  AlertTriangle,
  Banknote,
  CheckCircle2,
  Clock,
  RefreshCw,
  RotateCcw,
  Search,
  XCircle,
} from "lucide-react"
import adminApi from "@/api/adminApi"
import AdminGuard from "@/components/admin/AdminGuard"
import AdminHeader from "@/components/admin/AdminHeader"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import {
  BOOKING_STATUS_META,
  PAYMENT_STATUS_META,
  POLICY_CASE_LABELS,
  REFUND_STATUS_META,
  formatDateTimeVN,
  formatVnd,
} from "@/lib/adminFormatters"

const STATUS_FILTERS = [
  { key: "all", label: "Tất cả" },
  { key: "requested", label: "Chờ duyệt" },
  { key: "approved", label: "Chờ giải ngân" },
  { key: "processing", label: "Đang xử lý" },
  { key: "succeeded", label: "Đã giải ngân" },
  { key: "rejected", label: "Đã từ chối" },
  { key: "failed", label: "Thất bại" },
]

function RefundConsoleContent() {
  const [statusFilter, setStatusFilter] = useState("all")
  const [searchTerm, setSearchTerm] = useState("")
  const [revision, setRevision] = useState(0)
  const [listState, setListState] = useState({ key: null, items: [], error: null })
  const [busyId, setBusyId] = useState(null)
  const [feedback, setFeedback] = useState(null)
  const [decisionModal, setDecisionModal] = useState(null)
  const [decisionReason, setDecisionReason] = useState("")

  const requestKey = `refunds:${revision}`

  useEffect(() => {
    let cancelled = false
    adminApi
      .getRefunds()
      .then((res) => {
        if (!cancelled) {
          setListState({
            key: requestKey,
            items: Array.isArray(res?.data) ? res.data : [],
            error: null,
          })
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setListState((prev) => ({
            key: requestKey,
            items: prev.items,
            error: err?.message || "Không thể tải danh sách hoàn tiền từ API.",
          }))
        }
      })
    return () => {
      cancelled = true
    }
  }, [requestKey])

  const refunds = listState.items
  const isLoading = listState.key !== requestKey
  const loadError = listState.key === requestKey ? listState.error : null

  const metrics = useMemo(() => {
    const requestedCount = refunds.filter((r) => r.status === "requested" || r.status === "failed").length
    const readyCount = refunds.filter((r) => r.status === "approved" || r.status === "processing").length
    const succeededItems = refunds.filter((r) => r.status === "succeeded")
    const succeededTotal = succeededItems.reduce((sum, r) => sum + Number(r.amount || 0), 0)
    return {
      total: refunds.length,
      requestedCount,
      readyCount,
      succeededCount: succeededItems.length,
      succeededTotal,
    }
  }, [refunds])

  const filteredRefunds = useMemo(() => {
    const q = searchTerm.trim().toLowerCase()
    return refunds.filter((r) => {
      const matchStatus = statusFilter === "all" || r.status === statusFilter
      if (!matchStatus) return false
      if (!q) return true
      return [r.refund_ref, r.booking?.code, r.policy_case, r.reason]
        .filter(Boolean)
        .some((val) => String(val).toLowerCase().includes(q))
    })
  }, [refunds, statusFilter, searchTerm])

  const openDecisionModal = (refund, decision) => {
    setDecisionModal({ refund, decision })
    const policyLabel = POLICY_CASE_LABELS[refund.policy_case]
    setDecisionReason(
      decision === "approve"
        ? policyLabel
          ? `Duyệt hoàn tiền: ${policyLabel}`
          : "Duyệt hoàn tiền theo chính sách hệ thống"
        : ""
    )
  }

  const submitDecision = async (e) => {
    e.preventDefault()
    if (!decisionModal) return
    const { refund, decision } = decisionModal
    setBusyId(refund.id)
    setFeedback(null)
    try {
      const res = await adminApi.decideRefund(refund.id, decision, decisionReason.trim())
      setFeedback({ type: "success", text: res?.message || "Cập nhật quyết định hoàn tiền thành công." })
      setDecisionModal(null)
      setRevision((rev) => rev + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Không thể xử lý yêu cầu hoàn tiền." })
    } finally {
      setBusyId(null)
    }
  }

  const handleProcessSimulation = async (refund) => {
    setBusyId(refund.id)
    setFeedback(null)
    try {
      const res = await adminApi.processRefundSimulation(refund.id)
      setFeedback({ type: "success", text: res?.message || `Đã giải ngân hoàn tiền #${refund.refund_ref}.` })
      setRevision((rev) => rev + 1)
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Không thể xử lý giải ngân hoàn tiền." })
    } finally {
      setBusyId(null)
    }
  }

  return (
    <div className="min-h-screen bg-background pb-16">
      <AdminHeader
        badge="Quản Trị Tài Chính"
        badgeIcon={RotateCcw}
        title="Quản Lý & Duyệt Hoàn Tiền"
        subtitle="Tiếp nhận yêu cầu hoàn tiền từ hệ thống, xét duyệt theo chính sách và xác nhận giải ngân."
      />

      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 space-y-6">
        {/* KPI Cards */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
            <span className="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Tổng Yêu Cầu Hoàn</span>
            <div className="text-2xl font-extrabold text-slate-900 mt-1.5">{metrics.total}</div>
            <span className="text-xs text-slate-500 mt-1 block">Tổng số yêu cầu hoàn tiền trong hệ thống</span>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-amber-200 bg-amber-50/30 shadow-sm">
            <span className="text-[11px] font-bold text-amber-800 uppercase tracking-wider block">Chờ Quản Trị Duyệt</span>
            <div className="text-2xl font-extrabold text-amber-700 mt-1.5">{metrics.requestedCount}</div>
            <span className="text-xs text-amber-700 mt-1 block">Yêu cầu mới và lệnh cần duyệt lại</span>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-sky-200 bg-sky-50/30 shadow-sm">
            <span className="text-[11px] font-bold text-sky-800 uppercase tracking-wider block">Chờ Giải Ngân</span>
            <div className="text-2xl font-extrabold text-sky-700 mt-1.5">{metrics.readyCount}</div>
            <span className="text-xs text-sky-700 mt-1 block">Đã duyệt hồ sơ, sẵn sàng chuyển tiền</span>
          </div>

          <div className="bg-sage-900 text-white p-5 rounded-2xl shadow-sm">
            <span className="text-[11px] font-bold text-sage-200 uppercase tracking-wider block">Đã Giải Ngân Thành Công</span>
            <div className="text-2xl font-extrabold text-white mt-1.5">{formatVnd(metrics.succeededTotal)}</div>
            <span className="text-xs text-sage-200 mt-1 block">{metrics.succeededCount} lệnh đã hoàn tiền</span>
          </div>
        </div>

        <div className="rounded-xl border border-sky-200 bg-sky-50/70 px-4 py-2.5 text-xs sm:text-sm text-sky-900">
          <strong>Quy trình hoàn tiền gồm 2 bước:</strong> (1) Quản trị viên duyệt yêu cầu để xác nhận đủ điều kiện hoàn → (2) Xác nhận đã chuyển tiền sau khi hoàn tất giải ngân (lúc này hệ thống mới trừ vào doanh thu ròng).
        </div>

        {/* Feedback / Error Alert */}
        {(feedback || loadError) && (
          <div
            role="alert"
            className={`rounded-xl border px-4 py-3 flex items-center justify-between gap-3 text-sm ${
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
            {feedback && (
              <button
                type="button"
                onClick={() => setFeedback(null)}
                className="text-xs font-semibold underline shrink-0"
              >
                Đóng
              </button>
            )}
          </div>
        )}

        {/* Filter & Search */}
        <Card className="border-slate-200 shadow-sm">
          <CardContent className="p-4 sm:p-5 space-y-4">
            <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
              <div className="relative flex-1 max-w-md">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                <Input
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  placeholder="Tìm mã hoàn tiền, mã lịch hẹn, lý do…"
                  className="pl-9"
                />
              </div>
              <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={isLoading}
                onClick={() => setRevision((rev) => rev + 1)}
              >
                <RefreshCw className={`w-3.5 h-3.5 mr-1.5 ${isLoading ? "animate-spin" : ""}`} />
                <span>Làm mới dữ liệu</span>
              </Button>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              {STATUS_FILTERS.map((item) => {
                const count =
                  item.key === "all"
                    ? refunds.length
                    : refunds.filter((r) => r.status === item.key).length
                const active = statusFilter === item.key
                return (
                  <button
                    key={item.key}
                    type="button"
                    onClick={() => setStatusFilter(item.key)}
                    className={`px-3 py-1.5 rounded-xl text-xs font-bold transition-all ${
                      active
                        ? "bg-slate-900 text-white shadow-xs"
                        : "bg-slate-100 text-slate-600 hover:bg-slate-200"
                    }`}
                  >
                    {item.label} ({count})
                  </button>
                )
              })}
            </div>
          </CardContent>
        </Card>

        {/* Refund Table */}
        <Card className="border-slate-200 shadow-sm overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                  <th className="py-3.5 px-4">Mã Hoàn / Lịch Hẹn</th>
                  <th className="py-3.5 px-4">Chính Sách & Lý Do</th>
                  <th className="py-3.5 px-4">Chi Tiết Tiền Hoàn</th>
                  <th className="py-3.5 px-4">Thanh Toán Gốc</th>
                  <th className="py-3.5 px-4">Trạng Thái</th>
                  <th className="py-3.5 px-4 text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-sm">
                {filteredRefunds.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="py-10 text-center text-slate-500">
                      {isLoading ? "Đang tải danh sách hoàn tiền…" : "Không có yêu cầu hoàn tiền nào phù hợp."}
                    </td>
                  </tr>
                ) : (
                  filteredRefunds.map((refund) => {
                    const statusMeta = REFUND_STATUS_META[refund.status] || {
                      label: refund.status,
                      variant: "secondary",
                    }
                    const bookingStatusMeta = BOOKING_STATUS_META[refund.booking?.status] || {
                      label: refund.booking?.status || "—",
                      variant: "secondary",
                    }
                    const canApprove = refund.status === "requested" || refund.status === "failed"
                    const canReject = refund.status === "requested"
                    const canDisburse = refund.status === "approved" || refund.status === "processing"
                    const isBusy = busyId === refund.id

                    return (
                      <tr key={refund.id} className="hover:bg-slate-50/70 align-top">
                        <td className="py-4 px-4 space-y-1">
                          <div className="font-mono font-bold text-slate-900">
                            {refund.refund_ref || `#REF-${refund.id}`}
                          </div>
                          <div className="text-xs text-slate-600">
                            Lịch: <span className="font-mono font-semibold">{refund.booking?.code || `#${refund.booking_id}`}</span>
                          </div>
                          {refund.booking?.status && (
                            <Badge variant={bookingStatusMeta.variant} className="text-[10px]">
                              {bookingStatusMeta.label}
                            </Badge>
                          )}
                          <div className="text-[11px] text-slate-400">
                            Tạo lúc: {formatDateTimeVN(refund.requested_at || refund.created_at)}
                          </div>
                        </td>

                        <td className="py-4 px-4 max-w-xs space-y-1">
                          <div className="font-semibold text-slate-800">
                            {POLICY_CASE_LABELS[refund.policy_case] || "Theo chính sách hệ thống"}
                          </div>
                          <div className="text-xs text-slate-600">{refund.reason || "Không có ghi chú"}</div>
                        </td>

                        <td className="py-4 px-4 space-y-1">
                          <div className="text-base font-extrabold text-rose-700">{formatVnd(refund.amount)}</div>
                          <div className="text-xs text-slate-600">
                            Phí khám: <span className="font-semibold">{formatVnd(refund.exam_fee_refunded)}</span>
                          </div>
                          <div className="text-xs text-slate-600">
                            Phí tiện ích: <span className="font-semibold">{formatVnd(refund.service_fee_refunded)}</span>
                          </div>
                        </td>

                        <td className="py-4 px-4 space-y-1 text-xs">
                          <div>
                            Đã thu:{" "}
                            <span className="font-bold text-slate-800">
                              {formatVnd(refund.payment?.received_amount)}
                            </span>
                          </div>
                          <div>
                            Đã hoàn:{" "}
                            <span className="font-semibold text-slate-700">
                              {formatVnd(refund.payment?.refunded_amount)}
                            </span>
                          </div>
                          <div>
                            Trạng thái giao dịch:{" "}
                            <span className="font-semibold text-slate-700">
                              {PAYMENT_STATUS_META[refund.payment?.status]?.label || "—"}
                            </span>
                          </div>
                        </td>

                        <td className="py-4 px-4 space-y-1">
                          <Badge variant={statusMeta.variant}>{statusMeta.label}</Badge>
                          {refund.processed_at && (
                            <div className="text-[11px] text-slate-400">
                              Giải ngân: {formatDateTimeVN(refund.processed_at)}
                            </div>
                          )}
                        </td>

                        <td className="py-4 px-4 text-right">
                          <div className="flex flex-col items-end gap-2">
                            {canApprove && (
                              <Button
                                type="button"
                                size="sm"
                                disabled={isBusy}
                                onClick={() => openDecisionModal(refund, "approve")}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs"
                              >
                                <CheckCircle2 className="w-3.5 h-3.5 mr-1" />
                                <span>Duyệt yêu cầu</span>
                              </Button>
                            )}
                            {canReject && (
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={isBusy}
                                onClick={() => openDecisionModal(refund, "reject")}
                                className="border-rose-300 text-rose-700 hover:bg-rose-50 text-xs"
                              >
                                <XCircle className="w-3.5 h-3.5 mr-1" />
                                <span>Từ chối</span>
                              </Button>
                            )}
                            {canDisburse && (
                              <Button
                                type="button"
                                size="sm"
                                disabled={isBusy}
                                onClick={() => handleProcessSimulation(refund)}
                                className="bg-sage-700 hover:bg-sage-800 text-white text-xs"
                              >
                                <Banknote className="w-3.5 h-3.5 mr-1" />
                                <span>Xác nhận đã chuyển tiền</span>
                              </Button>
                            )}
                            {!canApprove && !canReject && !canDisburse && (
                              <span className="text-xs text-slate-400 inline-flex items-center gap-1">
                                <Clock className="w-3 h-3" /> Đã chốt
                              </span>
                            )}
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

      {/* Decision Modal */}
      {decisionModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">
              {decisionModal.decision === "approve" ? "Xác Nhận Duyệt Hoàn Tiền" : "Từ Chối Yêu Cầu Hoàn Tiền"}
            </h2>
            <p className="text-sm text-slate-600">
              Mã hoàn: <strong>{decisionModal.refund.refund_ref}</strong> — Số tiền:{" "}
              <strong className="text-rose-700">{formatVnd(decisionModal.refund.amount)}</strong>
            </p>
            <form onSubmit={submitDecision} className="space-y-4">
              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1.5">
                  Lý do / Ghi chú xử lý
                </label>
                <textarea
                  rows={3}
                  required={decisionModal.decision === "reject"}
                  value={decisionReason}
                  onChange={(e) => setDecisionReason(e.target.value)}
                  placeholder="Nhập lý do duyệt hoặc từ chối…"
                  className="w-full rounded-lg border border-slate-200 p-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-sage-500"
                />
              </div>
              <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={() => setDecisionModal(null)}>
                  Hủy
                </Button>
                <Button
                  type="submit"
                  disabled={busyId === decisionModal.refund.id}
                  className={
                    decisionModal.decision === "approve"
                      ? "bg-emerald-600 hover:bg-emerald-700 text-white"
                      : "bg-rose-600 hover:bg-rose-700 text-white"
                  }
                >
                  {decisionModal.decision === "approve" ? "Xác nhận duyệt" : "Xác nhận từ chối"}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}

export default function AdminRefundsPage() {
  return (
    <AdminGuard returnTo="/admin/refunds">
      <RefundConsoleContent />
    </AdminGuard>
  )
}
