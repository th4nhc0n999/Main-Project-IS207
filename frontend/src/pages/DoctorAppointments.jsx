import { useState } from 'react'
import { useAuth } from '@/context/AuthContext'
import BookingSignIn from '@/components/BookingSignIn'
import PendingDoctorApprovals from '@/components/bkd/PendingDoctorApprovals'
import DoctorBookingList from '@/components/bkd/DoctorBookingList'
import DoctorSlotManagement from '@/components/bkd/DoctorSlotManagement'

export default function DoctorAppointments() {
  const { user, loading } = useAuth()
  if (loading) return <p className="clinic" role="status">Đang kiểm tra tài khoản…</p>
  if (!user) return <BookingSignIn title="Lịch tiếp khám"/>
  if (user.role !== 'doctor') return <p className="clinic" role="alert">Chỉ bác sĩ được truy cập lịch tiếp khám của mình.</p>
  return <DoctorWorkspace key={user.id}/>
}

function DoctorWorkspace() {
  const [revision, refresh] = useState(0)
  const [tab, setTab] = useState('pending')
  const tabs = [['pending', 'Chờ duyệt'], ['appointments', 'Lịch khám'], ['slots', 'Ca khám']]
  return <section className="mx-auto max-w-[1180px] px-5 py-10 font-sans text-[var(--med-ink)]">
    <h1 className="mb-2 text-3xl font-bold">Lịch tiếp khám</h1>
    <p className="mb-6 text-[var(--med-muted)]">Xem yêu cầu đã thanh toán và quyết định trước khi hết hạn duyệt.</p>
    <div role="tablist" aria-label="Lịch bác sĩ" className="mb-6 border-b border-[var(--med-line)]">
      {tabs.map(([value, label], index) => <button key={value} id={`doctor-${value}-tab`} type="button" role="tab" aria-selected={tab === value} aria-controls={`doctor-${value}-panel`} tabIndex={tab === value ? 0 : -1}
        onClick={() => setTab(value)} onKeyDown={event => {
          const next = event.key === 'ArrowRight' ? (index + 1) % tabs.length : event.key === 'ArrowLeft' ? (index + tabs.length - 1) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : null
          if (next !== null) { event.preventDefault(); setTab(tabs[next][0]); document.getElementById(`doctor-${tabs[next][0]}-tab`)?.focus() }
        }} className={`min-h-11 border-b-[3px] px-4 font-semibold ${tab === value ? 'border-[var(--med-coral)] text-sage-600' : 'border-transparent text-[var(--med-muted)]'}`}>{label}</button>)}
    </div>
    <div id={`doctor-${tab}-panel`} role="tabpanel" aria-labelledby={`doctor-${tab}-tab`}>
      {tab === 'pending' ? <PendingDoctorApprovals onDecision={() => refresh(value => value + 1)}/>
        : tab === 'appointments' ? <DoctorBookingList revision={revision} onChanged={() => refresh(value => value + 1)}/>
          : <DoctorSlotManagement/>}
    </div>
  </section>
}
