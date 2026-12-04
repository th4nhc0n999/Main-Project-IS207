export function cancellationCutoff(booking, hours = 24) {
  if (!booking?.work_date || !booking?.start_time) return NaN
  const time = booking.start_time.length === 5 ? booking.start_time + ':00' : booking.start_time.slice(0, 8)
  return Date.parse(booking.work_date.slice(0, 10) + 'T' + time + '+07:00') - hours * 3600000
}

export function isCancellationWindowClosed(booking, now) {
  return now > cancellationCutoff(booking)
}
