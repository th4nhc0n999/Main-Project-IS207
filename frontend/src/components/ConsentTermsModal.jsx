import { useEffect } from 'react'
import { FileText, X } from 'lucide-react'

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
        <header className="flex items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-6 py-4">
          <div className="flex items-center gap-3">
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sage-100 text-sage-800">
              <FileText size={18} aria-hidden="true" />
            </div>
            <h3 id="consent-terms-title" className="text-base font-bold text-slate-900 sm:text-lg">
              Điều khoản sử dụng
            </h3>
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

        <div className="space-y-5 overflow-y-auto px-6 py-5 text-sm leading-relaxed text-slate-700">
          <h4 className="text-center text-base font-bold uppercase tracking-wide text-slate-900">
            THỎA THUẬN SỬ DỤNG DỊCH VỤ MEDSI
          </h4>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">1. Giới Thiệu</h5>
            <p>
              <strong>1.1</strong> Thỏa Thuận Sử Dụng Dịch Vụ MedSi (“Thỏa Thuận”) này quy định về việc
              sử dụng Dịch Vụ được mô tả tại Điều 2 do Chúng Tôi cung cấp trên nền tảng MedSi, bao gồm
              các điều khoản, điều kiện sử dụng và thông báo xử lý dữ liệu cá nhân.
            </p>
            <p>
              <strong>1.2</strong> Việc xác nhận đồng ý với Thỏa Thuận này được hiểu là Người dùng đã
              đọc, đã hiểu và cam kết tuân thủ toàn bộ nội dung của Thỏa Thuận này cùng các quy chế,
              hướng dẫn được công bố trên nền tảng MedSi. Trường hợp không đồng ý với bất kỳ nội dung
              nào, Người dùng vui lòng ngừng thao tác đăng ký hồ sơ hoặc ngừng sử dụng Dịch Vụ.
            </p>
            <p>
              <strong>1.3</strong> Nhằm cải thiện chất lượng dịch vụ, bảo đảm an toàn thông tin hoặc
              tuân thủ quy định pháp luật tại từng thời điểm, Chúng Tôi có thể nâng cấp hệ thống, sửa
              đổi hoặc bổ sung nội dung Thỏa Thuận và thông báo công khai trên nền tảng trước khi áp
              dụng.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">2. Định Nghĩa</h5>
            <p>
              <strong>2.1 Chúng Tôi (MedSi):</strong> Đơn vị vận hành và cung cấp nền tảng đặt lịch
              khám chữa bệnh trực tuyến MedSi.
            </p>
            <p>
              <strong>2.2 Người dùng / Bạn:</strong> Cá nhân đăng ký Tài khoản và sử dụng Dịch Vụ trên
              nền tảng MedSi, bao gồm người tự đặt lịch khám cho bản thân hoặc lập hồ sơ đặt lịch cho
              người thân theo đúng quy định của Thỏa Thuận này.
            </p>
            <p>
              <strong>2.3 Chủ thể dữ liệu:</strong> Cá nhân được dữ liệu cá nhân phản ánh, bao gồm
              chủ tài khoản và người được lập hồ sơ khám bệnh.
            </p>
            <p>
              <strong>2.4 Hồ sơ người bệnh:</strong> Tập hợp thông tin hành chính và thông tin liên hệ
              của cá nhân được Người dùng khởi tạo trên Tài khoản nhằm phục vụ đăng ký và quản lý lịch
              hẹn khám bệnh.
            </p>
            <p>
              <strong>2.5 Dịch Vụ:</strong> Các tiện ích trực tuyến do MedSi cung cấp bao gồm tra cứu
              bác sĩ và cơ sở y tế, khởi tạo và quản lý Hồ sơ người bệnh, đăng ký và theo dõi lịch hẹn
              khám bệnh, phát hành phiếu khám điện tử và hỗ trợ tiếp nhận tại cơ sở y tế.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">3. Tài Khoản Và Hồ Sơ Người Bệnh</h5>
            <p>
              <strong>3.1</strong> Để sử dụng Dịch Vụ, Người dùng cần đăng ký Tài khoản và khởi tạo
              Hồ sơ người bệnh tương ứng. Nhằm bảo đảm an toàn thông tin và phòng ngừa hành vi lạm
              dụng, Chúng Tôi có thể áp dụng giới hạn hợp lý đối với số lượng Hồ sơ người bệnh được
              quản lý trên mỗi Tài khoản.
            </p>
            <p>
              <strong>3.2</strong> Người dùng có trách nhiệm cung cấp thông tin đầy đủ, trung thực,
              chính xác và kịp thời cập nhật khi có thay đổi; đồng thời tự bảo mật thông tin đăng
              nhập, mật khẩu và thiết bị truy cập Tài khoản của mình.
            </p>
            <p>
              <strong>3.3</strong> Trường hợp Người dùng lập Hồ sơ người bệnh cho người thân hoặc
              người khác, Người dùng cam kết đã có sự đồng ý hợp pháp của người đó hoặc có tư cách đại
              diện hợp pháp theo quy định pháp luật. Mọi trách nhiệm phát sinh từ việc kê khai sai
              lệch hoặc chưa được ủy quyền thuộc về Người dùng.
            </p>
            <p>
              <strong>3.4</strong> Khi khởi tạo và cập nhật Hồ sơ người bệnh, Người dùng phải cung
              cấp đầy đủ các thông tin định danh và thông tin hành chính bắt buộc tương ứng theo từng
              độ tuổi: (i) mọi hồ sơ đều phải khai báo chính xác địa chỉ hành chính ba cấp (Tỉnh/Thành
              phố, Quận/Huyện, Phường/Xã) và dân tộc để phục vụ tiếp nhận tại cơ sở y tế; (ii) người
              bệnh từ đủ 14 tuổi trở lên bắt buộc phải cung cấp đầy đủ thông tin CMND/CCCD/Định danh
              cá nhân gồm số định danh, nơi cấp và ngày hết hạn theo quy định của Luật Căn cước 2023
              (trường hợp chủ động kê khai số CCCD cho người dưới 14 tuổi cũng cần điền đủ nơi cấp và
              ngày hết hạn để đối chiếu); (iii) người bệnh chưa đủ 18 tuổi bắt buộc phải có thông tin
              của người giám hộ hoặc người đại diện hợp pháp (họ tên, số điện thoại liên hệ và mối
              quan hệ với người bệnh) theo quy định của Luật Khám bệnh, chữa bệnh 2023 và Bộ luật Dân
              sự 2015.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">4. Hành Vi Vi Phạm</h5>
            <p>Người dùng không được thực hiện các hành vi sau khi sử dụng Dịch Vụ:</p>
            <p>
              <strong>4.1</strong> Cung cấp thông tin giả mạo, mạo danh cá nhân hoặc tự ý sử dụng
              thông tin nhân thân, giấy tờ tùy thân, thẻ bảo hiểm y tế của người khác khi không được
              phép.
            </p>
            <p>
              <strong>4.2</strong> Kê khai sai sự thật về độ tuổi của người đi khám hoặc thông tin
              người giám hộ đối với người chưa đủ 18 tuổi.
            </p>
            <p>
              <strong>4.3</strong> Lợi dụng chức năng đặt lịch để đặt lịch ảo, gây cản trở hoạt động
              tiếp nhận và khám chữa bệnh của bác sĩ hoặc cơ sở y tế.
            </p>
            <p>
              <strong>4.4</strong> Can thiệp trái phép, phá hoại, làm gián đoạn hệ thống, truy cập trái
              phép vào dữ liệu hoặc Tài khoản của người khác.
            </p>
            <p>
              <strong>4.5</strong> Sao chép, thu thập, khai thác hoặc chuyển giao trái phép dữ liệu từ
              nền tảng MedSi cho mục đích thương mại hoặc trái quy định pháp luật.
            </p>
            <p>
              <strong>4.6</strong> Thực hiện các hành vi khác vi phạm Thỏa Thuận này hoặc quy định pháp
              luật hiện hành của nước Cộng hòa xã hội chủ nghĩa Việt Nam.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">
              5. Thu Thập, Sử Dụng Và Bảo Vệ Dữ Liệu Cá Nhân
            </h5>
            <p>
              <strong>5.1 Mục đích xử lý dữ liệu:</strong> Chúng Tôi chỉ thu thập và xử lý dữ liệu cá
              nhân trong phạm vi cần thiết để cung cấp và vận hành Dịch Vụ trên cơ sở sự đồng ý của
              Người dùng, bao gồm: (i) định danh người đi khám và quản lý Hồ sơ người bệnh; (ii) đăng
              ký, xác nhận, nhắc lịch và quản lý lịch hẹn khám với bác sĩ hoặc cơ sở y tế; (iii) phát
              hành phiếu khám điện tử và hỗ trợ đối chiếu tiếp nhận tại quầy; (iv) xử lý yêu cầu hủy
              lịch, hoàn tiền, đối soát giao dịch và giải quyết khiếu nại; (v) bảo đảm an ninh, phòng
              chống gian lận và thực hiện nghĩa vụ theo quy định pháp luật.
            </p>
            <div className="space-y-1.5">
              <p>
                <strong>5.2 Các loại dữ liệu cá nhân được thu thập:</strong> Việc thu thập phụ thuộc vào
                thông tin Người dùng chủ động cung cấp khi sử dụng tính năng:
              </p>
              <p className="pl-4">
                <strong>(i)</strong> <em>Dữ liệu cá nhân cơ bản:</em> Họ và tên, ngày sinh, giới tính,
                mối quan hệ với chủ tài khoản, địa chỉ hành chính ba cấp (Tỉnh/Thành phố, Quận/Huyện,
                Phường/Xã), dân tộc, cùng thông tin CMND/CCCD/Định danh cá nhân (số định danh, nơi cấp
                và ngày hết hạn — bắt buộc đối với người từ đủ 14 tuổi trở lên theo quy định của Luật
                Căn cước 2023); và các thông tin tùy chọn do Người dùng chủ động bổ sung như số điện
                thoại liên hệ, địa chỉ cụ thể, nghề nghiệp, mã thẻ bảo hiểm y tế (BHYT) và địa chỉ
                thư điện tử. Việc để trống mã thẻ BHYT (hoặc thông tin CMND/CCCD đối với người dưới 14
                tuổi) không cản trở quyền đặt lịch khám dịch vụ; cơ sở y tế sẽ thực hiện đối chiếu
                giấy tờ bản chính khi tiếp nhận trực tiếp.
              </p>
              <p className="pl-4">
                <strong>(ii)</strong> <em>Dữ liệu cá nhân nhạy cảm và dữ liệu hoạt động:</em> Thông
                tin lịch hẹn khám bệnh, chuyên khoa hoặc cơ sở y tế đăng ký, thông tin hỗ trợ thanh
                toán/đối soát giao dịch và dữ liệu kỹ thuật ghi nhận thời điểm xác nhận đồng ý, địa
                chỉ truy cập, thông tin trình duyệt nhằm chứng minh sự đồng thuận hợp lệ và bảo vệ an
                toàn Tài khoản.
              </p>
            </div>
            <p>
              <strong>
                5.3 Bảo vệ dữ liệu cá nhân của người chưa thành niên (dưới 18 tuổi) và trẻ em:
              </strong>{' '}
              Khi Người dùng lập Hồ sơ người bệnh cho người chưa đủ 18 tuổi, Người dùng phải cung cấp
              thông tin người giám hộ hoặc người đại diện gồm họ tên, số điện thoại liên hệ và mối
              quan hệ với người bệnh để phục vụ xác nhận lịch hẹn và liên hệ khi cần thiết. Việc thực
              hiện các quyền của người bệnh chưa thành niên và quyền của chủ thể dữ liệu đối với trẻ em
              (dưới 16 tuổi) được thực hiện thông qua cha, mẹ hoặc người đại diện hợp pháp theo quy
              định của Luật Khám bệnh, chữa bệnh 2023, Bộ luật Dân sự 2015 và pháp luật về bảo vệ dữ
              liệu cá nhân. Nền tảng MedSi chỉ tiếp nhận thông tin liên hệ trên môi trường mạng và
              không thay thế thủ tục kiểm tra giấy tờ nhân thân hợp lệ tại cơ sở y tế khi tiếp đón
              trực tiếp.
            </p>
            <p>
              <strong>5.4 Tiếp nhận, chia sẻ và chuyển giao dữ liệu:</strong> Chúng Tôi không mua bán
              hoặc chia sẻ dữ liệu cá nhân của Người dùng cho bên thứ ba trái phép. Dữ liệu chỉ được
              cung cấp trong phạm vi cần thiết cho: (i) bác sĩ phụ trách và nhân viên tiếp nhận tại
              đúng cơ sở y tế mà Người dùng đặt lịch; (ii) đối tác cung cấp hạ tầng kỹ thuật hoặc cổng
              thanh toán trong phạm vi tính năng Người dùng sử dụng, với yêu cầu tuân thủ nghĩa vụ bảo
              mật tương đương; (iii) cơ quan nhà nước có thẩm quyền khi có yêu cầu hợp pháp theo quy
              định pháp luật.
            </p>
            <p>
              <strong>5.5 Thời gian lưu trữ và xóa hồ sơ:</strong> Dữ liệu cá nhân được lưu trữ ở mức
              tối thiểu cần thiết trong thời gian Người dùng sử dụng Dịch Vụ hoặc theo thời hạn pháp
              luật quy định. Khi Người dùng yêu cầu xóa Hồ sơ người bệnh: hồ sơ đang có lịch hẹn chờ
              xử lý sẽ chưa thể xóa cho đến khi lịch hẹn hoàn tất hoặc kết thúc xử lý; hồ sơ đã từng
              phát sinh lịch hẹn sẽ được chuyển sang trạng thái tạm ngừng sử dụng nhằm bảo toàn lịch
              sử khám và đối soát giao dịch (Người dùng có thể yêu cầu khôi phục khi cần); hồ sơ chưa
              từng phát sinh lịch hẹn sẽ được xóa khỏi danh sách quản lý. Chứng cứ xác nhận đồng ý và
              nhật ký bảo mật hệ thống được bảo lưu theo quy định pháp luật để phục vụ đối soát và bảo
              vệ quyền lợi hợp pháp của các bên.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">
              6. Các Trường Hợp Xử Lý Dữ Liệu Cá Nhân Không Cần Sự Đồng Ý
            </h5>
            <p>
              Theo quy định của pháp luật về bảo vệ dữ liệu cá nhân, Chúng Tôi có thể xử lý dữ liệu cá
              nhân mà không cần sự đồng ý của Người dùng trong các trường hợp sau:
            </p>
            <p>
              <strong>6.1</strong> Trong trường hợp khẩn cấp, cần xử lý ngay dữ liệu cá nhân có liên
              quan để bảo vệ tính mạng, sức khỏe của Chủ thể dữ liệu hoặc người khác.
            </p>
            <p>
              <strong>6.2</strong> Việc công khai dữ liệu cá nhân theo quy định của luật.
            </p>
            <p>
              <strong>6.3</strong> Thực hiện nghĩa vụ theo hợp đồng, thỏa thuận của Chủ thể dữ liệu
              với cơ quan, tổ chức, cá nhân có liên quan theo quy định của pháp luật.
            </p>
            <p>
              <strong>6.4</strong> Phục vụ hoạt động của cơ quan nhà nước đã được quy định theo luật
              chuyên ngành hoặc theo yêu cầu hợp pháp của cơ quan nhà nước có thẩm quyền.
            </p>
            <p>
              <strong>6.5</strong> Các trường hợp khác theo quy định của pháp luật Việt Nam.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">
              7. Bảo Vệ An Toàn Thông Tin Của Người Dùng
            </h5>
            <p>
              <strong>7.1</strong> Chúng Tôi áp dụng các biện pháp kỹ thuật và tổ chức phù hợp để bảo
              vệ dữ liệu cá nhân trước nguy cơ truy cập trái phép, rò rỉ hoặc sửa đổi trái phép, bao
              gồm cơ chế phân quyền truy cập theo vai trò và che giấu một phần thông tin định danh
              nhạy cảm (số điện thoại, số CMND/CCCD, mã thẻ BHYT) khi hiển thị thông thường; chỉ chủ
              sở hữu Tài khoản mới được xem đầy đủ khi chủ động chỉnh sửa hồ sơ.
            </p>
            <p>
              <strong>7.2</strong> Mức độ an toàn thông tin cũng phụ thuộc vào việc Người dùng bảo vệ
              thiết bị và thông tin đăng nhập của mình. Chúng Tôi khuyến nghị Người dùng không chia sẻ
              mật khẩu, mã xác thực hoặc thiết bị đang đăng nhập cho người khác và thông báo ngay cho
              Chúng Tôi khi phát hiện dấu hiệu truy cập bất thường.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">
              8. Quyền Và Nghĩa Vụ Của Chủ Thể Dữ Liệu Cá Nhân
            </h5>
            <p>
              <strong>8.1 Quyền của Chủ thể dữ liệu:</strong> (i) Được biết về hoạt động xử lý dữ liệu
              cá nhân của mình; (ii) Đồng ý, không đồng ý hoặc yêu cầu rút lại sự đồng ý xử lý dữ
              liệu cá nhân (việc rút lại sự đồng ý không ảnh hưởng đến tính hợp pháp của các hoạt động
              xử lý đã được thực hiện trước thời điểm rút); (iii) Xem, chỉnh sửa hoặc yêu cầu chỉnh
              sửa dữ liệu cá nhân; (iv) Yêu cầu xóa hoặc hạn chế xử lý dữ liệu cá nhân theo quy định
              của Thỏa Thuận này và pháp luật; (v) Phản đối việc xử lý dữ liệu, khiếu nại, tố cáo hoặc
              khởi kiện theo quy định pháp luật.
            </p>
            <p>
              <strong>8.2 Nghĩa vụ của Chủ thể dữ liệu:</strong> (i) Cung cấp đầy đủ, chính xác dữ liệu
              cá nhân khi đồng ý cho phép xử lý; (ii) Tôn trọng và bảo vệ dữ liệu cá nhân của người
              khác, bao gồm thông tin người thân được lập hồ sơ hộ; (iii) Tự bảo vệ dữ liệu cá nhân
              của bản thân và tuân thủ các quy định của pháp luật về bảo vệ dữ liệu cá nhân.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">9. Phạm Vi Trách Nhiệm Và Miễn Trừ</h5>
            <p>
              <strong>9.1</strong> MedSi là nền tảng công nghệ trung gian hỗ trợ quản lý hồ sơ và đặt
              lịch hẹn khám bệnh, không trực tiếp thực hiện hoạt động thăm khám, chẩn đoán, kê đơn hay
              điều trị y khoa. Mọi quyết định chuyên môn và chất lượng dịch vụ khám chữa bệnh thuộc
              trách nhiệm của bác sĩ và cơ sở y tế tiếp nhận.
            </p>
            <p>
              <strong>9.2</strong> Chúng Tôi không chịu trách nhiệm đối với thiệt hại phát sinh do
              Người dùng kê khai sai thông tin người bệnh, để lộ thông tin đăng nhập hoặc do sự kiện
              bất khả kháng nằm ngoài khả năng kiểm soát hợp lý của Chúng Tôi.
            </p>
          </section>

          <section className="space-y-2">
            <h5 className="font-bold text-slate-900">
              10. Luật Áp Dụng, Giải Quyết Tranh Chấp Và Điều Khoản Chung
            </h5>
            <p>
              <strong>10.1</strong> Thỏa Thuận này được điều chỉnh và giải thích theo pháp luật nước
              Cộng hòa xã hội chủ nghĩa Việt Nam. Mọi tranh chấp phát sinh sẽ được ưu tiên giải quyết
              thông qua thương lượng, hòa giải; trường hợp không đạt được thỏa thuận, tranh chấp sẽ
              được giải quyết tại Tòa án có thẩm quyền của Việt Nam.
            </p>
            <p>
              <strong>10.2</strong> Trường hợp một hoặc một số quy định trong Thỏa Thuận này không phù
              hợp với quy định pháp luật hiện hành thì phần quy định đó sẽ được điều chỉnh tương ứng,
              các điều khoản còn lại vẫn giữ nguyên hiệu lực thi hành.
            </p>
            <p>
              <strong>10.3</strong> Thỏa Thuận này có hiệu lực đối với Người dùng kể từ thời điểm
              Người dùng xác nhận đồng ý trên giao diện nền tảng MedSi và duy trì hiệu lực trong suốt
              quá trình sử dụng Dịch Vụ.
            </p>
          </section>

          <p className="pt-2 font-medium text-slate-800">
            Chúng Tôi xin trân trọng cảm ơn Người dùng đã tin tưởng và sử dụng Dịch Vụ MedSi.
          </p>
          <p className="text-xs text-slate-500">Thời gian cập nhật cuối: 01/04/2026</p>
        </div>

        <footer className="flex items-center justify-end gap-2.5 border-t border-slate-200 bg-slate-50 px-6 py-3.5">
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
              Đồng ý
            </button>
          )}
        </footer>
      </section>
    </div>
  )
}
