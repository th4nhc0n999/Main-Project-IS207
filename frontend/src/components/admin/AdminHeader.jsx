export default function AdminHeader({ badge, badgeIcon: BadgeIcon, title, subtitle }) {
  return (
    <div className="bg-sage-900 text-white py-8 px-4 sm:px-6 lg:px-8 shadow-inner">
      <div className="max-w-7xl mx-auto">
        <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded bg-amber-500/20 text-amber-300 text-xs font-bold uppercase tracking-wider mb-2">
          {BadgeIcon ? <BadgeIcon className="w-3.5 h-3.5" /> : null}
          <span>{badge}</span>
        </div>
        <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">{title}</h1>
        <p className="text-xs sm:text-sm text-slate-300 mt-1">{subtitle}</p>
      </div>
    </div>
  )
}
