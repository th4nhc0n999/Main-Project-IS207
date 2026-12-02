import { Link } from "react-router-dom"
import { Loader2, Lock, ShieldAlert } from "lucide-react"
import { useAuth } from "@/context/AuthContext"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"

export default function AdminGuard({ returnTo = "/admin/bookings", children }) {
  const { user, loading } = useAuth()

  if (loading) {
    return (
      <div className="min-h-screen bg-background flex items-center justify-center p-6">
        <div className="flex items-center gap-3 text-slate-600 text-sm font-medium">
          <Loader2 className="w-5 h-5 animate-spin text-sage-600" />
          <span>Đang kiểm tra phiên đăng nhập Quản trị…</span>
        </div>
      </div>
    )
  }

  if (!user) {
    return (
      <div className="min-h-screen bg-background flex items-center justify-center p-6">
        <Card className="max-w-md w-full border-slate-200">
          <CardHeader>
            <div className="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200 flex items-center justify-center mb-2">
              <Lock className="w-5 h-5 text-amber-600" />
            </div>
            <CardTitle>Yêu cầu đăng nhập Quản trị viên</CardTitle>
            <CardDescription>
              Chức năng Quản trị MedSi yêu cầu tài khoản có quyền <code>admin</code>. Vui lòng đăng nhập để tiếp tục.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild className="w-full">
              <Link to="/login" state={{ returnTo }}>
                Đăng nhập tài khoản Quản trị
              </Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    )
  }

  if (user.role !== "admin") {
    return (
      <div className="min-h-screen bg-background flex items-center justify-center p-6">
        <Card className="max-w-md w-full border-rose-200">
          <CardHeader>
            <div className="w-11 h-11 rounded-xl bg-rose-50 border border-rose-200 flex items-center justify-center mb-2">
              <ShieldAlert className="w-5 h-5 text-rose-600" />
            </div>
            <CardTitle>Không có quyền truy cập (403)</CardTitle>
            <CardDescription>
              Tài khoản hiện tại (<strong>{user.email}</strong> — vai trò <code>{user.role}</code>) không được phép truy cập phân hệ Quản trị.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild variant="outline" className="w-full">
              <Link to="/">Quay về trang chủ</Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    )
  }

  return children
}
