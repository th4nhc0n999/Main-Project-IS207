import { useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '@/context/AuthContext'
import client from '@/api/axiosClient'

export default function FirstPasswordPage() {
  const { user, loading, updateUserProfile } = useAuth()
  const navigate = useNavigate()
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  if (loading) return <p role="status">Đang kiểm tra tài khoản…</p>
  if (!user) return <Navigate to="/login" replace />
  if (user.status !== 'pending') return <Navigate to="/" replace />
  async function submit(event) {
    event.preventDefault()
    setBusy(true); setError('')
    const values = Object.fromEntries(new FormData(event.currentTarget))
    try {
      await client.post('/auth/first-login-change-password', values)
      updateUserProfile({ status: 'active', require_password_change: false })
      navigate('/doctor/appointments', { replace: true })
    } catch (err) { setError(err.message || 'Chưa đổi được mật khẩu.') }
    finally { setBusy(false) }
  }
  return <section className="mx-auto max-w-lg p-6"><h1 className="text-2xl font-semibold">Đổi mật khẩu lần đầu</h1>
    <p className="my-4">Đặt mật khẩu riêng để kích hoạt tài khoản bác sĩ.</p>
    <form onSubmit={submit} className="grid gap-4">
      <label>Mật khẩu tạm<input className="block w-full rounded border p-3" name="current_password" type="password" autoComplete="current-password" required /></label>
      <label>Mật khẩu mới<input className="block w-full rounded border p-3" name="new_password" type="password" minLength={8} autoComplete="new-password" required /></label>
      <label>Xác nhận mật khẩu mới<input className="block w-full rounded border p-3" name="new_password_confirmation" type="password" minLength={8} autoComplete="new-password" required /></label>
      {error && <p role="alert" className="text-red-700">{error}</p>}
      <button disabled={busy} className="rounded bg-sage-900 p-3 text-white">{busy ? 'Đang lưu…' : 'Đổi mật khẩu và kích hoạt'}</button>
    </form></section>
}
