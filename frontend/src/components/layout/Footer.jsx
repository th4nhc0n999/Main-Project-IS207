import { Link } from 'react-router-dom'
import './footer.css'

export default function Footer() {
  return <footer className="med-footer print:hidden"><div className="footer-container"><div className="footer-grid">
    <section><Link to="/" aria-label="Trang chủ MedSi"><img src="/logo.png" alt="MedSi" className="w-40 rounded bg-white p-2"/></Link><p className="mt-4">Đặt lịch khám, quản lý hồ sơ gia đình và tra cứu phiếu khám trực tuyến.</p></section>
    <section><h2 className="mb-4 font-semibold">Tìm nơi khám</h2><ul className="space-y-3"><li><Link to="/dat-kham/bac-si">Đặt lịch bác sĩ</Link></li><li><Link to="/dat-kham/benh-vien">Đặt lịch bệnh viện</Link></li><li><Link to="/doctors">Tra cứu theo chuyên khoa và vị trí</Link></li></ul></section>
    <section><h2 className="mb-4 font-semibold">Hồ sơ và lịch khám</h2><ul className="space-y-3"><li><Link to="/my-bookings">Lịch hẹn và phiếu khám</Link></li><li><Link to="/my-bookings?tab=profiles">Hồ sơ người khám</Link></li><li><Link to="/login">Đăng nhập tài khoản</Link></li></ul><p className="mt-4">Theo dõi yêu cầu hoàn tiền trong từng lịch khám.</p></section>
    <section><h2 className="mb-4 font-semibold">Dành cho cơ sở khám</h2><ul className="space-y-3"><li><Link to="/doctor/appointments">Lịch tiếp khám của bác sĩ</Link></li><li><Link to="/check-in">Tiếp nhận bằng phiếu QR</Link></li><li><Link to="/admin/operations">Điều hành và báo cáo</Link></li></ul></section>
  </div><div className="footer-bottom-bar"><p>© {new Date().getFullYear()} MedSi. Thông tin và lịch khám được cung cấp theo từng cơ sở.</p></div></div></footer>
}
