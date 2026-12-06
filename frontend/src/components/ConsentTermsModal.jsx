import { useEffect } from 'react'
import { FileText, ShieldCheck, X } from 'lucide-react'

export default function ConsentTermsModal({ isOpen, onClose, onAgree }) {
  useEffect(() => {
    if (!isOpen) return undefined
    function handleKeyDown(event) {
      if (event.key === 'Escape') {
        onClose()
      }
    }
    window.addEventListener('keydown', handleKeyDown)
    return () => window.removeEventListener('keydown', handleKeyDown)
  }, [isOpen, onClose])

  if (!isOpen) return null

  return (
    <div
      className="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
      onClick={onClose}
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-labelledby="consent-terms-title"
        className="flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white text-slate-800 shadow-2xl"
        onClick={(event) => event.stopPropagation()}
      >
        <header className="flex items-start justify-between gap-3 border-b border-slate-200 bg-slate-50 px-6 py-4">
          <div className="flex items-start gap-3">
            <div className="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sage-100 text-sage-800">
              <FileText size={20} aria-hidden="true" />
            </div>
            <div>
              <p className="text-[11px] font-bold uppercase tracking-wider text-sage-700">
                Văn bản pháp lý · Phiên bản v1.0
              </p>
              <h3 id="consent-terms-title" className="text-base font-bold text-slate-900 sm:text-lg">
                Điều khoản sử dụng và Chính sách xử lý dữ liệu cá nhân
              </h3>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Đóng điều khoản"
            className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-200/70 hover:text-slate-800"
          >
            <X size={20} />
          </button>
        </header>

        <div className="space-y-4 overflow-y-auto px-6 py-5 text-xs leading-relaxed text-slate-700 sm:text-sm">
          <p className="rounded-xl border border-sage-200 bg-sage-50/70 p-3.5 text-xs text-slate-700">
            Bằng việc xác nhận đồng ý, Chủ thể dữ liệu (hoặc Người giám hộ đối với người chưa đủ 16 tuổi)
            xác nhận đã đọc, hiểu rõ và tự nguyện chấp thuận các quy định về thu thập, lưu trữ và bảo vệ
            dữ liệu trên nền tảng đặt lịch khám trực tuyến <strong>MedSi</strong> dưới đây:
          </p>

          <div className="space-y-1.5">
            <h4 className="font-bold text-slate-900">Điều 1. Phạm vi và Mục đích xử lý dữ liệu</h4>
            <p>
              MedSi thu thập và xử lý thông tin hồ sơ người bệnh nhằm phục vụ trực tiếp cho việc định danh người đi khám,
              đăng ký và quản lý lịch hẹn khám bệnh tại bác sĩ hoặc cơ sở y tế, phát hành phiếu khám điện tử (mã QR),
              tiếp nhận tại quầy và giải quyết các yêu cầu hủy lịch, hoàn tiền hoặc đối soát giao dịch theo quy định.
            </p>
          </div>

          <div className="space-y-1.5">
            <h4 className="font-bold text-slate-900">Điều 2. Phân loại dữ liệu thu thập</h4>
            <ul className="list-disc space-y-1 pl-5">
              <li>
                <strong>Dữ liệu bắt buộc tối thiểu:</strong> Họ và tên, ngày sinh, giới tính và mối quan hệ với chủ tài khoản.
              </li>
              <li>
                <strong>Dữ liệu tùy chọn:</strong> Số điện thoại liên hệ, số CMND/CCCD, mã thẻ Bảo hiểm y tế (BHYT), email,
                dân tộc, nghề nghiệp và địa chỉ hành chính ba cấp (theo danh mục cũ trước ngày 01/07/2025). Việc để trống
                CCCD hoặc BHYT không cản trở quyền đặt lịch khám dịch vụ; thông tin đối chiếu bản chính được thực hiện
                trực tiếp tại quầy tiếp nhận của cơ sở y tế.
              </li>
            </ul>
          </div>

          <div className="space-y-1.5">
            <h4 className="font-bold text-slate-900">Điều 3. Quy định đối với người khám dưới 16 tuổi và Người giám hộ</h4>
            <p>
              Căn cứ quy định về thực hiện quyền của người bệnh chưa thành niên (khoản 3 Điều 15 Luật Khám bệnh, chữa bệnh
              15/2023/QH15) và ngưỡng quản lý của hệ thống, khi người được lập hồ sơ chưa đủ <strong>16 tuổi</strong>,
              tài khoản thực hiện bắt buộc phải kê khai thông tin người giám hộ gồm Họ tên, Số điện thoại liên hệ và
              Quan hệ với trẻ. Nền tảng MedSi chỉ tiếp nhận thông tin liên hệ phục vụ xác nhận lịch hẹn, không tự xác lập
              tư cách đại diện hợp pháp trên môi trường mạng; cơ sở y tế có trách nhiệm kiểm tra giấy tờ nhân thân hợp lệ
              khi tiếp đón trực tiếp.
            </p>
          </div>

          <div className="space-y-1.5">
            <h4 className="font-bold text-slate-900">Điều 4. Bảo mật, Che mờ dữ liệu và Giới hạn chia sẻ</h4>
            <ul className="list-disc space-y-1 pl-5">
              <li>
                Các trường định danh nhạy cảm (Số điện thoại, CMND/CCCD, mã thẻ BHYT, số điện thoại người giám hộ) được áp dụng
                cơ chế che mờ (masking) trên giao diện danh sách và bản sao phiếu khám (<em>patient_snapshot</em>); chỉ chủ sở hữu
                tài khoản mới được xem đầy đủ khi mở chế độ chỉnh sửa (<code>?mode=edit</code>).
              </li>
              <li>
                Dữ liệu hồ sơ chỉ được chia sẻ trong phạm vi cần thiết cho bác sĩ phụ trách ca khám, nhân viên tiếp nhận tại đúng
                cơ sở y tế đã đặt lịch và quản trị viên khi thực hiện nghiệp vụ vận hành, kiểm toán hoặc giải quyết khiếu nại.
                MedSi không mua bán hoặc chuyển giao dữ liệu cá nhân cho bên thứ ba ngoài mục đích cung cấp dịch vụ y tế đã đăng ký.
              </li>
            </ul>
          </div>

          <div className="space-y-1.5">
            <h4 className="font-bold text-slate-900">Điều 5. Thời hạn lưu trữ, Chính sách xóa hồ sơ và Nhật ký kiểm toán</h4>
            <ul className="list-disc space-y-1 pl-5">
              <li>
                <strong>Hồ sơ đang có lịch chờ xử lý:</strong> Không thể xóa cho đến khi lịch khám hoàn tất, hủy hoặc kết thúc
                quy trình xử lý (mã lỗi <code>EX-PRF-06</code>).
              </li>
              <li>
                <strong>Hồ sơ đã từng phát sinh lịch khám:</strong> Thực hiện lưu trữ mềm (<em>soft delete</em>) nhằm bảo toàn
                dữ liệu lịch sử khám và đối soát giao dịch; chủ tài khoản có thể yêu cầu khôi phục khi cần thiết.
              </li>
              <li>
                <strong>Hồ sơ chưa từng đặt lịch:</strong> Được xóa vĩnh viễn khỏi danh sách hồ sơ (<em>hard delete</em>), đồng thời
                hệ thống vẫn bảo lưu bản ghi bằng chứng đồng thuận (<code>patient_consents</code>) và nhật ký thao tác chỉ ghi thêm
                (<code>audit_logs</code>) phục vụ nghĩa vụ đối soát và chứng minh sự đồng ý hợp lệ.
              </li>
            </ul>
          </div>

          <div className="space-y-1.5">
            <h4 className="font-bold text-slate-900">Điều 6. Quyền của Chủ thể dữ liệu và Hiệu lực xác nhận</h4>
            <p>
              Chủ tài khoản có quyền xem, chỉnh sửa, yêu cầu xóa hồ sơ hoặc rút lại sự đồng ý xử lý dữ liệu theo quy định
              (việc rút đồng ý không làm mất hiệu lực hợp pháp của các hoạt động xử lý đã thực hiện trước thời điểm rút).
              Hệ thống lưu vết điện tử gồm thời điểm xác nhận, phiên bản điều khoản (<code>v1.0</code>), địa chỉ IP và thông tin
              trình duyệt như một bằng chứng xác thực về sự đồng thuận của người dùng.
            </p>
          </div>
        </div>

        <footer className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-6 py-3.5">
          <span className="inline-flex items-center gap-1.5 text-xs text-slate-600">
            <ShieldCheck size={16} className="text-sage-700" aria-hidden="true" />
            Bằng chứng lưu vết kèm thời gian &amp; phiên bản chính sách
          </span>
          <div className="flex items-center gap-2.5">
            <button
              type="button"
              onClick={onClose}
              className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 sm:text-sm"
            >
              Đóng
            </button>
            {onAgree && (
              <button
                type="button"
                onClick={onAgree}
                className="rounded-lg bg-sage-800 px-4 py-2 text-xs font-semibold text-white hover:bg-sage-900 sm:text-sm"
              >
                Tôi đã đọc và đồng ý
              </button>
            )}
          </div>
        </footer>
      </section>
    </div>
  )
}
