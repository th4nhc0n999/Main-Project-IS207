export function formatVnd(value) {
  return `${Number(value || 0).toLocaleString("vi-VN")} ₫`
}

export function formatDateVN(value) {
  if (!value) return "—"
  const raw = String(value).slice(0, 10)
  const parts = raw.split("-")
  if (parts.length !== 3) return String(value)
  return `${parts[2]}/${parts[1]}/${parts[0]}`
}

export function formatDateTimeVN(value) {
  if (!value) return "—"
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return String(value)
  return date.toLocaleString("vi-VN", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  })
}

export const BOOKING_STATUS_META = {
  pending_payment: { label: "Chờ thanh toán", variant: "warning", barClass: "bg-amber-400" },
  pending_approval: { label: "Chờ bác sĩ duyệt", variant: "info", barClass: "bg-sky-500" },
  confirmed: { label: "Đã xác nhận", variant: "success", barClass: "bg-emerald-500" },
  checked_in: { label: "Đã check-in", variant: "info", barClass: "bg-cyan-600" },
  completed: { label: "Đã hoàn thành", variant: "purple", barClass: "bg-purple-600" },
  cancelled: { label: "Đã hủy", variant: "danger", barClass: "bg-rose-500" },
  expired: { label: "Hết hạn", variant: "secondary", barClass: "bg-slate-400" },
  rejected: { label: "Bác sĩ từ chối", variant: "danger", barClass: "bg-orange-500" },
  no_show: { label: "Vắng mặt", variant: "warning", barClass: "bg-amber-600" },
}

export const REFUND_STATUS_META = {
  requested: { label: "Chờ duyệt", variant: "warning" },
  approved: { label: "Đã duyệt (chờ giải ngân)", variant: "info" },
  processing: { label: "Đang xử lý", variant: "purple" },
  succeeded: { label: "Đã giải ngân", variant: "success" },
  rejected: { label: "Đã từ chối", variant: "danger" },
  failed: { label: "Thất bại (duyệt lại)", variant: "danger" },
}

export const POLICY_CASE_LABELS = {
  doctor_rejected: "Bác sĩ từ chối (E05 — hoàn 100% 2 phí)",
  approval_expired: "Hết hạn duyệt 30p (E06 — hoàn 100% 2 phí)",
  doctor_emergency_cancel: "Bác sĩ nghỉ đột xuất (E09 — hoàn 100% 2 phí)",
  patient_early_cancel: "Bệnh nhân hủy sớm ≥24h (E07 — hoàn 100% phí khám)",
  patient_late_cancel_admin: "Admin hủy muộn <24h (E08 — hoàn 50% phí khám)",
  patient_late_cancel: "Hủy muộn <24h (E08 — hoàn 50% phí khám)",
  late_payment: "Tiền đến muộn sau hết hạn (E10 — hoàn 100%)",
  duplicate_payment: "Thu trùng giao dịch (E11 — hoàn khoản dư)",
  no_show_complaint_accepted: "Khiếu nại No-show được chấp nhận (E12 — hoàn phí khám)",
}

export const CANCEL_REASON_LABELS = {
  patient_request: "Bệnh nhân yêu cầu hủy",
  patient_early_cancel: "Bệnh nhân hủy sớm (>24h)",
  patient_late_cancel: "Bệnh nhân hủy muộn (<24h)",
  doctor_rejected: "Bác sĩ từ chối tiếp nhận",
  doctor_emergency: "Bác sĩ có lịch khẩn cấp",
  admin_override: "Quản trị viên can thiệp hủy",
  ADMIN_OVERRIDE_CANCEL: "Quản trị viên hủy lịch",
  system_expired: "Hệ thống tự động hết hạn",
  unspecified: "Chưa ghi rõ lý do",
}
