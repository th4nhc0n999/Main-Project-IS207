export default function BookingClosureReason({ booking }) {
  if (booking.status === 'cancelled' && booking.cancel_reason) {
    return <p className="text-sm text-slate-700"><strong>Lý do hủy:</strong> {booking.cancel_reason}</p>
  }

  if (booking.status === 'rejected' && booking.reject_reason) {
    return <p className="text-sm text-slate-700"><strong>Lý do bác sĩ từ chối:</strong> {booking.reject_reason}</p>
  }

  return null
}
