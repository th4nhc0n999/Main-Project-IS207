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
  checked_in: { label: "Đã tiếp nhận", variant: "info", barClass: "bg-cyan-600" },
  completed: { label: "Đã hoàn thành", variant: "purple", barClass: "bg-purple-600" },
  cancelled: { label: "Đã hủy", variant: "danger", barClass: "bg-rose-500" },
  expired: { label: "Hết hạn", variant: "secondary", barClass: "bg-slate-400" },
  rejected: { label: "Bác sĩ từ chối", variant: "danger", barClass: "bg-orange-500" },
  no_show: { label: "Vắng mặt", variant: "warning", barClass: "bg-amber-600" },
}

export const PAYMENT_STATUS_META = {
  pending: { label: "Chờ thanh toán", variant: "warning" },
  paid: { label: "Đã thanh toán", variant: "success" },
  failed: { label: "Thanh toán thất bại", variant: "danger" },
  cancelled: { label: "Đã hủy", variant: "secondary" },
  expired: { label: "Hết hạn", variant: "secondary" },
  refunded: { label: "Đã hoàn tiền", variant: "info" },
}

export const TICKET_STATUS_META = {
  issued: { label: "Đã phát hành", variant: "success" },
  checked_in: { label: "Đã tiếp nhận", variant: "info" },
  completed: { label: "Đã khám", variant: "purple" },
  cancelled: { label: "Đã hủy", variant: "danger" },
  expired: { label: "Hết hạn", variant: "secondary" },
}

export const SLOT_STATUS_META = {
  available: { label: "Còn chỗ", variant: "success" },
  full: { label: "Đã đầy", variant: "warning" },
  blocked: { label: "Đã khóa", variant: "danger" },
}

export const BOOKING_TYPE_LABELS = {
  doctor: "Đặt khám bác sĩ",
  hospital: "Đặt khám bệnh viện",
}

export const ACTOR_ROLE_LABELS = {
  patient: "Bệnh nhân",
  doctor: "Bác sĩ",
  admin: "Quản trị viên",
  staff: "Nhân viên tiếp nhận",
}

export const USER_STATUS_LABELS = {
  pending: "Chờ kích hoạt",
  active: "Đang hoạt động",
  locked: "Đang bị khóa",
  disabled: "Đã vô hiệu hóa",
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
  doctor_rejected: "Bác sĩ từ chối lịch hẹn (hoàn 100% phí khám và phí tiện ích)",
  approval_expired: "Quá hạn duyệt 30 phút (hoàn 100% phí khám và phí tiện ích)",
  doctor_unavailable: "Bác sĩ bận đột xuất (hoàn 100% phí khám và phí tiện ích)",
  doctor_emergency_cancel: "Bác sĩ nghỉ đột xuất (hoàn 100% phí khám và phí tiện ích)",
  hospital_closed: "Bệnh viện tạm ngưng tiếp nhận (hoàn 100% phí khám và phí tiện ích)",
  provider_reschedule: "Cơ sở y tế điều chỉnh lịch (hoàn 100% phí khám và phí tiện ích)",
  early_cancellation: "Hủy sớm trước 24 giờ (hoàn 100% phí khám)",
  patient_early_cancel: "Hủy sớm trước 24 giờ (hoàn 100% phí khám)",
  late_cancellation: "Hủy muộn dưới 24 giờ (hoàn 50% phí khám)",
  patient_late_cancel: "Hủy muộn dưới 24 giờ (hoàn 50% phí khám)",
  patient_late_cancel_admin: "Quản trị viên hủy muộn dưới 24 giờ (hoàn 50% phí khám)",
  late_payment: "Tiền đến muộn sau khi hết hạn (hoàn 100%)",
  duplicate_payment: "Thu trùng giao dịch (hoàn khoản dư)",
  no_show_complaint_accepted: "Chấp nhận khiếu nại vắng mặt (hoàn 100% phí khám)",
}

export const CANCEL_REASON_LABELS = {
  patient_request: "Bệnh nhân yêu cầu hủy",
  patient_early_cancel: "Bệnh nhân hủy sớm (trước 24 giờ)",
  patient_late_cancel: "Bệnh nhân hủy muộn (dưới 24 giờ)",
  early_cancellation: "Hủy sớm (trước 24 giờ)",
  late_cancellation: "Hủy muộn (dưới 24 giờ)",
  doctor_rejected: "Bác sĩ từ chối tiếp nhận",
  doctor_emergency: "Bác sĩ có lịch khẩn cấp",
  doctor_unavailable: "Bác sĩ bận đột xuất",
  hospital_closed: "Bệnh viện tạm ngưng tiếp nhận",
  provider_reschedule: "Cơ sở y tế điều chỉnh lịch",
  admin_override: "Quản trị viên hủy lịch",
  ADMIN_OVERRIDE_CANCEL: "Quản trị viên hủy lịch",
  system_expired: "Hệ thống tự động hết hạn",
  unspecified: "Chưa ghi rõ lý do",
}
