import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import authApi from '@/api/authApi'
import { useAuth } from '@/context/AuthContext'
import './login.css'

export default function PasswordRecoveryPage({ reset = false }) {
  const location = useLocation()
  const navigate = useNavigate()
  const { clearSession } = useAuth()
  const [link] = useState(() => new URLSearchParams(location.hash.slice(1) || location.search.slice(1)))
  const [email, setEmail] = useState(reset ? link.get('email') || '' : '')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [done, setDone] = useState(false)
  const token = link.get('token') || ''

  useEffect(() => {
    if (reset && done && (location.hash || location.search)) navigate(location.pathname, { replace: true })
  }, [reset, done, location.hash, location.search, location.pathname, navigate])

  async function submit(event) {
    event.preventDefault()
    if (busy || done) return
    setError('')
    setMessage('')
    if (reset && password !== confirmation) {
      setError('Mật khẩu xác nhận không khớp.')
      return
    }
    setBusy(true)
    try {
      const result = reset
        ? await authApi.resetPassword({ email: email.trim(), token, password, password_confirmation: confirmation })
        : await authApi.forgotPassword(email.trim())
      if (reset) {
        clearSession()
        setPassword('')
        setConfirmation('')
      }
      setMessage(result.message)
      setDone(true)
    } catch (err) {
      setError(err.status === 429 ? 'Bạn đã thử quá nhiều lần. Vui lòng đợi một phút rồi thử lại.' : err.message)
    } finally {
      setBusy(false)
    }
  }

  return <section className="mx-auto my-10 max-w-lg rounded-2xl border border-sage-100 bg-white p-6 shadow-sm sm:p-8">
    <Link to="/"><img src="/logo.png" alt="MedSi" className="mb-6 h-10 w-auto" /></Link>
    <h1 className="mb-3 text-2xl font-bold text-sage-900">{reset ? 'Đặt mật khẩu mới' : 'Quên mật khẩu'}</h1>
    <p className="mb-6 text-slate-600">{reset ? 'Nhập mật khẩu mới có ít nhất 8 ký tự. Sau khi đổi, bạn cần đăng nhập lại.' : 'Nhập email tài khoản MedSi để nhận liên kết đặt lại mật khẩu.'}</p>
    {message && <p role="status" className="mb-4 rounded-lg bg-green-50 p-3 text-green-800">{message}</p>}
    {error && <p role="alert" className="mb-4 rounded-lg bg-red-50 p-3 text-red-800">{error}</p>}
    {reset && !token && !done
      ? <p role="alert">Thiếu liên kết khôi phục. <Link to="/forgot-password" className="underline">Yêu cầu liên kết mới</Link>.</p>
      : !done && <form onSubmit={submit} className="grid gap-4">
        <label className="grid gap-1">Email
          <input className="rounded-lg border p-3" type="email" required maxLength={150} autoComplete="email" value={email} onChange={e => setEmail(e.target.value)} readOnly={reset} />
        </label>
        {reset && <>
          <label className="grid gap-1">Mật khẩu mới
            <input className="rounded-lg border p-3" type="password" required minLength={8} maxLength={128} autoComplete="new-password" value={password} onChange={e => setPassword(e.target.value)} />
          </label>
          <label className="grid gap-1">Xác nhận mật khẩu mới
            <input className="rounded-lg border p-3" type="password" required minLength={8} maxLength={128} autoComplete="new-password" value={confirmation} onChange={e => setConfirmation(e.target.value)} />
          </label>
        </>}
        <button disabled={busy} className="rounded-lg bg-sage-800 p-3 font-semibold text-white disabled:opacity-60">{busy ? 'Đang xử lý…' : reset ? 'Lưu mật khẩu mới' : 'Gửi liên kết khôi phục'}</button>
      </form>}
    <div className="mt-6 flex flex-wrap gap-4 text-sm text-sage-800">
      <Link to="/login" className="underline">Quay lại đăng nhập</Link>
      {reset && <Link to="/forgot-password" className="underline">Yêu cầu liên kết mới</Link>}
      {!reset && done && <button type="button" onClick={() => { setDone(false); setMessage('') }} className="underline">Gửi lại hoặc đổi email</button>}
    </div>
  </section>
}
