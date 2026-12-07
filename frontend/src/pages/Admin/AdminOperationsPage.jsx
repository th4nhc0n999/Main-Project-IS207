import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import client from '@/api/axiosClient'
import useApi, { money } from '@/api/useApi'

const reports = { 'booking-status': 'Lịch theo trạng thái', 'net-revenue': 'Doanh thu ròng', 'cancellation-rate': 'Tỷ lệ hủy', 'top-booked': 'Bác sĩ và chuyên khoa' }
const labels = { pending_payment:'Chờ thanh toán',pending_approval:'Chờ duyệt',confirmed:'Đã xác nhận',checked_in:'Đã tiếp nhận',completed:'Đã khám',cancelled:'Đã hủy',expired:'Hết hạn',rejected:'Từ chối',no_show:'Vắng mặt',requested:'Chờ duyệt',approved:'Đã duyệt',processing:'Đang hoàn',succeeded:'Đã hoàn',failed:'Thất bại' }
const button = 'rounded border border-sage-700 bg-white px-3 py-2 text-sage-900 disabled:opacity-50'
export default function AdminOperationsPage() {
  const [tab,setTab] = useState('refunds')
  const [report,setReport] = useState('booking-status')
  const [range,setRange] = useState('')
  const [revision,refresh] = useState(0)
  const [error,setError] = useState('')
  const [notice,setNotice] = useState('')
  const [busy,setBusy] = useState(false)
  const [hospitals,setHospitals] = useState([])
  const path = tab === 'reports' ? '/admin/reports/'+report+range : tab === 'no-shows' ? '/admin/no-shows/eligible' : tab === 'accounts' ? '/admin/doctors' : '/admin/refunds'
  const {data,error:loadError} = useApi(path,revision)
  const result = data?.data
  useEffect(() => {
    if (tab !== 'accounts') return
    let active = true
    client.get('/admin/hospitals').then(res => {
      if (active) setHospitals(Array.isArray(res?.data) ? res.data : [])
    }).catch(() => {})
    return () => { active = false }
  }, [tab])
  async function action(url,payload) {
    setBusy(true);setError('');setNotice('')
    try { await client.post(url,payload); refresh(v=>v+1);setNotice('Đã lưu thành công.');return true }
    catch(err) { setError(err.message || 'Chưa thể lưu.');return false }
    finally {setBusy(false)}
  }
  function reasonAction(url,payload={}) {
    const reason = window.prompt('Lý do xử lý')?.trim()
    if (reason) return action(url,{...payload,reason})
  }
  async function createAccount(event) {
    event.preventDefault()
    const form=event.currentTarget
    const values=Object.fromEntries(new FormData(form))
    if(await action('/admin/doctors/account',{...values,doctor_id:Number(values.doctor_id)}))form.reset()
  }
  async function createStaffAccount(event) {
    event.preventDefault()
    const form=event.currentTarget
    const values=Object.fromEntries(new FormData(form))
    if(await action('/admin/staff/account',{...values,hospital_id:Number(values.hospital_id)}))form.reset()
  }
  const panel='my-4 rounded border bg-white p-4'
  return <section className="mx-auto max-w-6xl p-5"><Link to="/admin/bookings" className="underline">← Quản lý lịch khám</Link>
    <h1 className="my-4 text-3xl font-semibold">Điều hành cơ sở</h1>
    <nav aria-label="Nghiệp vụ quản trị" className="flex flex-wrap gap-2">{[['refunds','Hoàn tiền'],['no-shows','Lịch vắng mặt'],['accounts','Tài khoản nội bộ'],['reports','Báo cáo']].map(([id,name])=><button key={id} aria-pressed={tab===id} onClick={()=>{setTab(id);setError('');setNotice('')}} className={button}>{name}</button>)}</nav>
    {(error||loadError)&&<p role="alert" className="my-4 text-red-700">{error||loadError}</p>}{notice&&<p role="status" className="my-4 text-green-800">{notice}</p>}
    {!data&&!loadError&&<p role="status">Đang tải…</p>}
    {tab==='accounts'&&<>
      <form onSubmit={createAccount} className={panel+' grid gap-3'}><h2 className="text-xl font-semibold">Cấp tài khoản bác sĩ</h2>
        <label>Hồ sơ bác sĩ<select className="block w-full rounded border p-2" name="doctor_id" required defaultValue=""><option value="" disabled>Chọn hồ sơ chưa có tài khoản</option>{Array.isArray(result)&&result.filter(d=>!d.user_id).map(d=><option key={d.id} value={d.id}>{d.name}</option>)}</select></label>
        <label>Họ tên<input name="name" required maxLength={150} className="block w-full rounded border p-2" /></label>
        <label>Email<input name="email" type="email" required className="block w-full rounded border p-2" /></label>
        <label>Mật khẩu tạm<input name="password" type="password" required minLength={8} autoComplete="new-password" className="block w-full rounded border p-2" /></label><p>Bác sĩ phải đổi mật khẩu khi đăng nhập lần đầu.</p><button disabled={busy} className={button}>Tạo tài khoản chờ kích hoạt</button></form>
      <form onSubmit={createStaffAccount} className={panel+' grid gap-3'}><h2 className="text-xl font-semibold">Cấp tài khoản nhân viên tiếp nhận</h2>
        <label>Bệnh viện công tác<select className="block w-full rounded border p-2" name="hospital_id" required defaultValue=""><option value="" disabled>Chọn bệnh viện</option>{hospitals.map(h=><option key={h.id} value={h.id}>{h.name}</option>)}</select></label>
        <label>Họ tên<input name="name" required maxLength={150} className="block w-full rounded border p-2" /></label>
        <label>Email<input name="email" type="email" required className="block w-full rounded border p-2" /></label>
        <label>Số điện thoại<input name="phone" maxLength={20} className="block w-full rounded border p-2" /></label>
        <label>Mật khẩu tạm<input name="password" type="password" required minLength={8} autoComplete="new-password" className="block w-full rounded border p-2" /></label><p>Nhân viên tiếp nhận phải đổi mật khẩu khi đăng nhập lần đầu và chỉ tiếp nhận phiếu thuộc bệnh viện được phân công.</p><button disabled={busy} className={button}>Tạo tài khoản nhân viên tiếp nhận</button></form>
    </>}
    {tab==='refunds'&&Array.isArray(result)&&<div className={panel}><h2 className="text-xl font-semibold">Yêu cầu hoàn tiền</h2>{result.length===0&&<p>Chưa có yêu cầu hoàn tiền.</p>}{result.map(r=><article key={r.id} className="my-3 border-t pt-3"><h3>{r.refund_ref} · {r.booking?.code}</h3><p>{money(r.amount)} — {labels[r.status]||r.status}</p><p>{r.reason}</p><div className="flex flex-wrap gap-2">
      {['requested','failed'].includes(r.status)&&<button disabled={busy} className={button} onClick={()=>reasonAction('/admin/refunds/'+r.id+'/decide',{decision:'approve'})}>Duyệt</button>}
      {r.status==='requested'&&<button disabled={busy} className={button} onClick={()=>reasonAction('/admin/refunds/'+r.id+'/decide',{decision:'reject'})}>Từ chối</button>}
      {['approved','processing'].includes(r.status)&&<button disabled={busy} className={button} onClick={()=>action('/admin/refunds/'+r.id+'/process-simulation',{})}>Xác nhận đã chuyển tiền</button>}</div></article>)}</div>}
    {tab==='no-shows'&&Array.isArray(result)&&<div className={panel}><h2 className="text-xl font-semibold">Đủ điều kiện ghi vắng</h2>{result.length===0&&<p>Không có lịch đủ điều kiện.</p>}{result.map(b=><article key={b.id} className="my-3 border-t pt-3"><p>{b.code} — {b.patient_snapshot?.full_name}</p><button disabled={busy} className={button} onClick={()=>reasonAction('/admin/no-shows/bookings/'+b.id+'/confirm')}>Xác nhận vắng mặt</button></article>)}
      <form className="mt-6 grid gap-3" onSubmit={e=>{e.preventDefault();const v=Object.fromEntries(new FormData(e.currentTarget));action('/admin/no-shows/bookings/'+Number(v.booking_id)+'/complaint',v)}}><h3>Xử lý khiếu nại lịch đã ghi vắng</h3><label>Mã số lịch<input name="booking_id" type="number" min="1" required className="ml-3 rounded border p-2" /></label><label>Quyết định<select name="resolution" className="ml-3 rounded border p-2"><option value="accept">Chấp thuận hoàn phí khám</option><option value="reject">Bác bỏ</option></select></label><label>Lý do<textarea name="notes" required maxLength={500} className="block w-full rounded border p-2" /></label><button disabled={busy} className={button}>Lưu quyết định</button></form></div>}
    {tab==='reports'&&<div className={panel}><label>Báo cáo<select value={report} onChange={e=>setReport(e.target.value)} className="m-3 rounded border p-2">{Object.entries(reports).map(([id,name])=><option key={id} value={id}>{name}</option>)}</select></label>
      <form className="my-3 flex flex-wrap gap-3" onSubmit={e=>{e.preventDefault();setRange('?'+new URLSearchParams(new FormData(e.currentTarget)))}}><label>Từ ngày<input name="from_date" type="date" className="m-2 border p-2" /></label><label>Đến ngày<input name="to_date" type="date" className="m-2 border p-2" /></label><button className={button}>Áp dụng</button></form>
      {result&&report==='booking-status'&&<ul>{result.details?.map(row=><li className="border-t py-2" key={row.status}>{row.label}: <strong>{row.count}</strong> ({row.percentage}%)</li>)}</ul>}
      {result&&report==='net-revenue'&&<dl>{[['gross_revenue','Tổng thu'],['total_refunded','Đã hoàn'],['net_revenue','Doanh thu ròng']].map(([id,name])=><div className="flex justify-between border-t py-3" key={id}><dt>{name}</dt><dd>{money(result[id])}</dd></div>)}</dl>}
      {result&&report==='cancellation-rate'&&<><p>{result.total_cancelled}/{result.total_bookings} lịch bị hủy ({result.cancellation_rate}%)</p><ul>{result.by_reason?.map(row=><li key={row.reason_code}>{row.reason_code}: {row.count}</li>)}</ul></>}
      {result&&report==='top-booked'&&<div className="grid gap-4 md:grid-cols-2">{[['top_doctors','Bác sĩ'],['top_specialties','Chuyên khoa']].map(([id,name])=><section key={id}><h3>{name}</h3><ol>{result[id]?.map((row,i)=><li key={i} className="border-t py-2">{row.doctor_name||row.specialty_name} — {row.booking_count} lịch</li>)}</ol></section>)}</div>}</div>}
  </section>
}
