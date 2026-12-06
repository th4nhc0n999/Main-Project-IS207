import { useState } from 'react'
import { X } from 'lucide-react'
import { useAuth } from '@/context/AuthContext'
import useApi from '@/api/useApi'
import { createPatientProfile, updatePatientProfile } from '@/api/profileApi'
import ConsentTermsModal from './ConsentTermsModal'

const fields = ['full_name','phone','dob','gender','province','district','ward','address','identity_card_number','ethnicity','occupation','health_insurance_code','email','relationship','guardian_name','guardian_phone','guardian_relationship']
const inputClass = 'w-full rounded-lg border border-slate-300 p-2.5 text-sm bg-white focus:border-sage-600 focus:ring-1 focus:ring-sage-600'
const today = () => new Intl.DateTimeFormat('en-CA', {timeZone:'Asia/Ho_Chi_Minh',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date())
const guardianRequired = (dob, age) => Boolean(dob && today() < String(Number(dob.slice(0,4)) + age) + dob.slice(4))

export default function ProfileModal({ isOpen, ...props }) {
  const { user, loading } = useAuth()
  if (!isOpen || loading || user?.status !== 'active' || !['patient','admin'].includes(user.role)) return null
  return <ProfileForm key={props.initialData?.id || 'new'} {...props}/>
}

function ProfileForm({ onClose, onCreated, onUpdated, initialData = null }) {
  const isEdit = Boolean(initialData?.id)
  const [values, setValues] = useState(() => Object.fromEntries(fields.map(key => [key, initialData?.[key] ?? (key === 'gender' ? 'male' : key === 'relationship' ? 'Bản thân' : '')])))
  const [consent, setConsent] = useState(false)
  const [termsOpen, setTermsOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})
  const params = new URLSearchParams({province:values.province,district:values.district})
  const options = useApi('/profile-options?' + params)
  const settings = options.data?.data
  const threshold = settings?.guardian_age_threshold ?? 16
  const child = guardianRequired(values.dob, threshold)
  function change(event) {
    const {name,value} = event.target
    setValues(previous => ({...previous,[name]:value,...(name === 'province' ? {district:'',ward:''} : name === 'district' ? {ward:''} : {})}))
    setErrors(previous => ({...previous,[name]:null}))
  }
  const inlineError = name => errors[name] && <p id={'profile-' + name + '-error'} role="alert" className="mt-1 text-sm text-red-800">{errors[name][0]}</p>
  function control(name,label,{required=false,type='text',maxLength,pattern,choices}={}) {
    const id = 'profile-' + name
    const attributes = {id,name,value:values[name],onChange:change,required,className:inputClass,'aria-invalid':Boolean(errors[name]),'aria-describedby':errors[name] ? id+'-error' : undefined,
      onInvalid: e => {const message = e.currentTarget.validationMessage;setErrors(previous => ({...previous,[name]:[message]}))},
      onBlur: e => {if (!e.currentTarget.validity.valid) {const message = e.currentTarget.validationMessage;setErrors(previous => ({...previous,[name]:[message]}))}}}
    return <div key={name}><label htmlFor={id} className="mb-1 block text-sm font-semibold">{label}{required && <span aria-hidden="true"> *</span>}</label>
      {choices ? <select {...attributes} disabled={!settings || (name === 'district' && !values.province) || (name === 'ward' && !values.district)}><option value="">Chọn {label.toLowerCase()}</option>{choices.map(value => <option key={value} value={value}>{({male:'Nam',female:'Nữ',other:'Khác'})[value] || value}</option>)}</select>
        : <input {...attributes} type={type} maxLength={maxLength} pattern={pattern} max={type === 'date' ? today() : undefined}/>}
      {inlineError(name)}</div>
  }
  async function save(event) {
    event.preventDefault()
    if (busy || !settings) return
    const trimmed = Object.fromEntries(fields.map(key => [key, values[key].trim() || null]))
    const issues = {}
    if (!trimmed.full_name) issues.full_name = ['Vui lòng nhập họ và tên.']
    if (child) for (const key of ['guardian_name','guardian_phone','guardian_relationship']) if (!trimmed[key]) issues[key] = ['Vui lòng nhập thông tin người giám hộ.']
    if (Object.keys(issues).length) {setErrors(issues);return}
    setBusy(true);setError('');setErrors({})
    try {
      const response = isEdit ? await updatePatientProfile(initialData.id,trimmed) : await createPatientProfile({...trimmed,consent_agreed:consent})
      if (isEdit) (onUpdated || onCreated)?.(response.data)
      else onCreated?.(response.data)
      onClose()
    } catch (issue) {setErrors(issue.errors || {});setError(issue.message || 'Chưa lưu được hồ sơ. Vui lòng kiểm tra lại.')}
    finally {setBusy(false)}
  }
  return <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <section role="dialog" aria-modal="true" aria-labelledby="profile-dialog-title" className="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-6 text-slate-800 shadow-xl">
      <header className="mb-5 flex items-center justify-between"><h2 id="profile-dialog-title" className="text-xl font-bold">{isEdit ? 'Chỉnh sửa hồ sơ' : 'Thêm hồ sơ mới'}</h2><button type="button" onClick={onClose} aria-label="Đóng" disabled={busy}><X size={20}/></button></header>
      {(error || options.error) && <p role="alert" className="mb-4 rounded bg-red-50 p-3 text-red-800">{error || options.error}</p>}
      {!settings && !options.error && <p role="status">Đang tải danh mục hồ sơ…</p>}
      <form onSubmit={save} className="space-y-5"><fieldset disabled={busy} className="grid grid-cols-1 gap-4 border-0 p-0 sm:grid-cols-2">
        {control('full_name','Họ và tên',{required:true,maxLength:150})}
        {control('phone','Số điện thoại (tùy chọn)',{type:'tel',maxLength:10,pattern:'0[35789][0-9]{8}'})}
        {control('dob','Ngày sinh',{required:true,type:'date'})}
        {control('gender','Giới tính',{required:true,choices:['male','female','other'].map(v => v)})}
        {control('relationship','Quan hệ với chủ tài khoản',{required:true,choices:['Bản thân','Cha','Mẹ','Con','Vợ','Chồng','Khác']})}
        {control('identity_card_number','Số CMND/CCCD (tùy chọn)',{maxLength:12,pattern:'[0-9]{9,12}'})}
        <p className="text-sm sm:col-span-2">Địa chỉ theo danh mục cũ trước 07/2025. Các trường địa chỉ đều tùy chọn.</p>
        {control('province','Tỉnh / Thành phố',{choices:settings?.provinces || []})}
        {control('district','Quận / Huyện',{choices:settings?.districts || []})}
        {control('ward','Phường / Xã',{choices:settings?.wards || []})}
        {control('address','Địa chỉ cụ thể (tùy chọn)',{maxLength:500})}
        {control('ethnicity','Dân tộc (tùy chọn)',{maxLength:100})}
        {control('occupation','Nghề nghiệp (tùy chọn)',{maxLength:150})}
        {control('health_insurance_code','Mã thẻ BHYT (tùy chọn)',{maxLength:20})}
        {control('email','Email (tùy chọn)',{type:'email',maxLength:254})}
      </fieldset>
      {(child || values.guardian_name || values.guardian_phone || values.guardian_relationship) && <fieldset disabled={busy} className="grid gap-4 rounded-lg border border-amber-200 bg-amber-50 p-4 sm:grid-cols-3">
        <legend className="text-sm font-semibold">Người giám hộ{child ? ' (bắt buộc dưới ' + threshold + ' tuổi)' : ' (tùy chọn)'}</legend>
        {control('guardian_name','Họ tên người giám hộ',{required:child,maxLength:150})}
        {control('guardian_phone','SĐT người giám hộ',{required:child,type:'tel',maxLength:10,pattern:'0[35789][0-9]{8}'})}
        {control('guardian_relationship','Quan hệ với trẻ',{required:child,maxLength:50})}
      </fieldset>}
      {!isEdit && (
        <div className="flex items-start gap-2 text-sm">
          <input
            id="profile-consent-agreed"
            name="consent_agreed"
            type="checkbox"
            required
            checked={consent}
            onChange={(e) => {
              setConsent(e.target.checked)
              setErrors((previous) => ({ ...previous, consent_agreed: null }))
            }}
            disabled={busy}
            className="mt-1 shrink-0"
          />
          <label htmlFor="profile-consent-agreed" className="leading-relaxed text-slate-700">
            Tôi đã đọc và đồng ý với{' '}
            <button
              type="button"
              onClick={() => setTermsOpen(true)}
              className="font-semibold text-sage-700 underline underline-offset-2 hover:text-sage-900"
            >
              Điều khoản sử dụng và Chính sách xử lý dữ liệu cá nhân (v1.0)
            </button>{' '}
            để MedSi xử lý dữ liệu hồ sơ phục vụ đặt và quản lý lịch khám.
          </label>
        </div>
      )}
      {inlineError('consent_agreed')}
      <footer className="flex justify-end gap-3 border-t pt-4"><button type="button" onClick={onClose} disabled={busy} className="rounded border px-4 py-2">Hủy</button><button disabled={busy || !settings} className="rounded bg-sage-800 px-4 py-2 text-white">{busy ? 'Đang lưu…' : 'Lưu hồ sơ'}</button></footer>
      </form>
      <ConsentTermsModal
        isOpen={termsOpen}
        onClose={() => setTermsOpen(false)}
        onAgree={() => {
          setConsent(true)
          setErrors((previous) => ({ ...previous, consent_agreed: null }))
          setTermsOpen(false)
        }}
      />
    </section>
  </div>
}
