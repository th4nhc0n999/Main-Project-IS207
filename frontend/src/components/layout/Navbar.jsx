import { useEffect, useRef, useState } from 'react'
import { CalendarDays, CalendarPlus, Check, ChevronDown, Hospital, Search, Stethoscope } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { useAuth } from '@/context/AuthContext'
import './navbar.css'

const bookingLinks = [
  { to: '/dat-kham/bac-si', title: 'Đặt khám bác sĩ', Icon: Stethoscope, matches: /^\/(?:dat-(?:kham|lich)\/bac-si\/?$|doctors\/[^/]+|booking\/confirm)/ },
  { to: '/dat-kham/benh-vien', title: 'Đặt khám bệnh viện', Icon: Hospital, matches: /^\/(?:dat-(?:kham|lich)\/benh-vien\/?$|hospital-booking|hospitals\/)/ },
]

function BookingSwitch({ pathname }) {
  const [open, setOpen] = useState(false)
  const root = useRef(null)
  const trigger = useRef(null)
  useEffect(() => {
    if (!open) return
    function dismiss(event) {
      if (!root.current?.contains(event.target)) setOpen(false)
    }
    document.addEventListener('pointerdown', dismiss)
    return () => document.removeEventListener('pointerdown', dismiss)
  }, [open])
  return <div className="booking-switch" ref={root}
    onBlur={e => { if (!e.currentTarget.contains(e.relatedTarget)) setOpen(false) }}
    onKeyDown={e => {
      if (open && e.key === 'Escape') {
        setOpen(false)
        trigger.current.focus()
      }
    }}>
    <button ref={trigger} aria-expanded={open} aria-controls="booking-links" onClick={() => setOpen(!open)}>
      <CalendarPlus size={18}/> Đặt lịch <ChevronDown size={15}/>
    </button>
    <div id="booking-links" className="booking-links" hidden={!open}>
      {bookingLinks.map(({ to, title, Icon, matches }) =>
        <Link key={to} to={to} aria-current={matches.test(pathname) ? 'location' : undefined} onClick={() => setOpen(false)}>
          <Icon size={19}/>{title}{matches.test(pathname) && <Check size={16}/>}
        </Link>)}
    </div>
  </div>
}

export default function Navbar() {
  const { user, logout } = useAuth()
  const location = useLocation()
  return <header className="med-header print:hidden"><nav aria-label="Điều hướng chính">
    <Link className="med-brand" to="/" aria-label="Trang chủ MedSi">
      <img src="/logo.png" alt="MedSi - Đặt lịch y tế trực tuyến" className="med-brand-logo" />
    </Link>
    <form action="/doctors" role="search">
      <Search size={16} />
      <input
        name="q"
        type="search"
        maxLength={150}
        placeholder="Tìm nơi khám…"
        aria-label="Tìm nơi khám"
        autoComplete="off"
        spellCheck="false"
      />
    </form>
    <div className="header-actions">
      <Link className="browse-link" to="/doctors" aria-current={location.pathname === '/doctors' ? 'page' : undefined}>Tìm nơi khám</Link>
      <BookingSwitch key={location.key} pathname={location.pathname}/>
      {(!user || ['patient', 'admin'].includes(user.role)) && (
        <Link to="/my-bookings" aria-current={location.pathname === '/my-bookings' && !location.search.includes('tab=profiles') && !location.search.includes('tab=account') ? 'page' : undefined}><CalendarDays size={17}/> Lịch khám</Link>
      )}
      {['patient', 'admin'].includes(user?.role) && (
        <Link to="/my-bookings?tab=profiles" aria-current={location.pathname === '/my-bookings' && location.search.includes('tab=profiles') ? 'page' : undefined}>Hồ sơ</Link>
      )}
      {user?.role === 'doctor' && <Link to="/doctor/appointments" aria-current={location.pathname === '/doctor/appointments' ? 'page' : undefined}>Lịch tiếp khám</Link>}
      {['doctor', 'staff'].includes(user?.role) && (
        <Link to="/my-bookings?tab=account" aria-current={location.pathname === '/my-bookings' && location.search.includes('tab=account') ? 'page' : undefined}>Tài khoản</Link>
      )}
      {user?.role === 'admin' && <>
        <Link to="/admin/bookings" aria-current={location.pathname === '/admin/bookings' ? 'page' : undefined}>Quản lý lịch</Link>
        <Link to="/admin/refunds" aria-current={location.pathname === '/admin/refunds' ? 'page' : undefined}>Hoàn tiền</Link>
        <Link to="/admin/catalog" aria-current={location.pathname === '/admin/catalog' ? 'page' : undefined}>Danh mục</Link>
        <Link to="/admin/reports" aria-current={location.pathname === '/admin/reports' ? 'page' : undefined}>Báo cáo</Link>
        <Link to="/admin/operations" aria-current={location.pathname === '/admin/operations' ? 'page' : undefined}>Điều hành</Link>
      </>}
      {['staff','admin'].includes(user?.role) && <Link to="/check-in" aria-current={location.pathname === '/check-in' ? 'page' : undefined}>Tiếp nhận</Link>}
      {user ? <button className="header-account" onClick={logout}>Đăng xuất</button> : <Link className="header-account" to="/login">Đăng nhập</Link>}
    </div>
  </nav></header>
}
