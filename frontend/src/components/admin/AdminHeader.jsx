import { Link, useLocation } from "react-router-dom"
import { BarChart3, ClipboardList, Database, RotateCcw, SlidersHorizontal } from "lucide-react"
import { Button } from "@/components/ui/button"

const NAV_ITEMS = [
  { to: "/admin/bookings", label: "Quản Lý Lịch Hẹn", Icon: ClipboardList, accent: "text-amber-300" },
  { to: "/admin/refunds", label: "Duyệt Hoàn Tiền", Icon: RotateCcw, accent: "text-rose-300" },
  { to: "/admin/catalog", label: "Danh Mục & Slots", Icon: Database, accent: "text-sky-300" },
  { to: "/admin/reports", label: "Báo Cáo", Icon: BarChart3, accent: "text-emerald-300" },
  { to: "/admin/operations", label: "Điều Hành Cơ Sở", Icon: SlidersHorizontal, accent: "text-teal-300" },
]

export default function AdminHeader({ badge, badgeIcon: BadgeIcon, title, subtitle }) {
  const { pathname } = useLocation()

  return (
    <div className="bg-sage-900 text-white py-8 px-4 sm:px-6 lg:px-8 shadow-inner">
      <div className="max-w-7xl mx-auto flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
          <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded bg-amber-500/20 text-amber-300 text-xs font-bold uppercase tracking-wider mb-2">
            {BadgeIcon ? <BadgeIcon className="w-3.5 h-3.5" /> : null}
            <span>{badge}</span>
          </div>
          <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">{title}</h1>
          <p className="text-xs sm:text-sm text-slate-300 mt-1">{subtitle}</p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <div className="hidden md:flex bg-white px-3 py-1.5 rounded-lg shadow-xs mr-1">
            <img src="/logo.png" alt="MedSi" className="h-8 w-auto object-contain" />
          </div>
          {NAV_ITEMS.map(({ to, label, Icon, accent }) => {
            const active = pathname === to
            return (
              <Button
                key={to}
                asChild
                variant="outline"
                className={
                  active
                    ? "bg-white text-slate-900 border-white hover:bg-white/95 text-xs font-bold"
                    : "bg-white/10 hover:bg-white/20 text-white border-white/20 text-xs font-semibold"
                }
              >
                <Link to={to}>
                  <Icon className={`w-4 h-4 mr-1.5 ${active ? "text-sage-700" : accent}`} />
                  <span>{label}</span>
                </Link>
              </Button>
            )
          })}
        </div>
      </div>
    </div>
  )
}
