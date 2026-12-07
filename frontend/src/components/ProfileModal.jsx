import { useRef, useState } from 'react'
import { X } from 'lucide-react'
import { useAuth } from '@/context/AuthContext'
import useApi from '@/api/useApi'
import { createPatientProfile, fetchEditableProfile, updatePatientProfile } from '@/api/profileApi'
import ConsentTermsModal from './ConsentTermsModal'

const fields = ['full_name','phone','dob','gender','province','district','ward','address','identity_card_number','identity_card_issue_place','identity_card_expiry_date','ethnicity','occupation','health_insurance_code','email','relationship','guardian_name','guardian_phone','guardian_relationship']
const inputClass = 'w-full rounded-lg border border-slate-300 p-2.5 text-sm bg-white focus:border-sage-600 focus:ring-1 focus:ring-sage-600'
const today = () => new Intl.DateTimeFormat('en-CA', {timeZone:'Asia/Ho_Chi_Minh',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date())
const isUnderAge = (dob, age) => Boolean(dob && today() < String(Number(dob.slice(0,4)) + age) + dob.slice(4))
const isAtLeastAge = (dob, age) => Boolean(dob && today() >= String(Number(dob.slice(0,4)) + age) + dob.slice(4))
const formatDobVN = dob => (dob ? dob.slice(0, 10).split('-').reverse().join('/') : '')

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
  const [guardianMode, setGuardianMode] = useState('manual')
  const [selectedGuardianId, setSelectedGuardianId] = useState('')
  const [guardianLoading, setGuardianLoading] = useState(false)
  const [guardianNote, setGuardianNote] = useState('')
  const [guardianPhoneLocked, setGuardianPhoneLocked] = useState(false)
  const guardianReqRef = useRef(0)

  const params = new URLSearchParams({province:values.province,district:values.district})
  const options = useApi('/profile-options?' + params)
  const settings = options.data?.data
  const guardianThreshold = settings?.guardian_age_threshold ?? 18
  const cccdThreshold = settings?.identity_card_age_threshold ?? 14
  const needsGuardian = isUnderAge(values.dob, guardianThreshold)
  const needsCccd = isAtLeastAge(values.dob, cccdThreshold)
  const hasCccd = Boolean(values.identity_card_number.trim())
  const showCccdDetails = hasCccd
  const needsCccdDetails = needsCccd || hasCccd
  const cccdLabel = !values.dob
    ? `Số CCCD/Định danh (bắt buộc từ đủ ${cccdThreshold} tuổi)`
    : needsCccd
      ? 'Số CCCD/Định danh'
      : 'Số CCCD/Định danh (tùy chọn)'
  const showGuardianSection = needsGuardian || Boolean(values.guardian_name || values.guardian_phone || values.guardian_relationship)

  const existingProfiles = useApi(showGuardianSection ? '/patient-profiles' : null)
  const profilesLoaded = Boolean(existingProfiles.data)
  const adultProfiles = (existingProfiles.data?.data || []).filter(
    profile => profile.id !== initialData?.id && isAtLeastAge(profile.dob?.slice(0, 10), guardianThreshold)
  )

  function change(event) {
    const {name,value} = event.target
    setValues(previous => ({
      ...previous,
      [name]: value,
      ...(name === 'province' ? {district:'',ward:''} : name === 'district' ? {ward:''} : {}),
      ...(name === 'identity_card_number' && !value.trim()
        ? {identity_card_issue_place:'',identity_card_expiry_date:'',province:'',district:'',ward:'',ethnicity:''}
        : {}),
    }))
    if (name === 'dob' && !isUnderAge(value, guardianThreshold)) {
      guardianReqRef.current += 1
      setGuardianLoading(false)
      setSelectedGuardianId('')
      setGuardianNote('')
      setGuardianPhoneLocked(false)
    }
    setErrors(previous => ({
      ...previous,
      [name]: null,
      ...(name === 'dob'
        ? {identity_card_number: null, identity_card_issue_place: null, identity_card_expiry_date: null, province: null, district: null, ward: null, ethnicity: null, guardian_name: null, guardian_phone: null, guardian_relationship: null}
        : {}),
      ...(name === 'identity_card_number' && !value.trim()
        ? {identity_card_issue_place: null, identity_card_expiry_date: null, province: null, district: null, ward: null, ethnicity: null}
        : {}),
    }))
  }

  function switchGuardianMode(mode) {
    if (mode === guardianMode) return
    guardianReqRef.current += 1
    setGuardianLoading(false)
    setGuardianMode(mode)
    setSelectedGuardianId('')
    setGuardianNote('')
    setGuardianPhoneLocked(false)
    setErrors(previous => ({ ...previous, guardian_name: null, guardian_phone: null, guardian_relationship: null }))
  }

  async function handleSelectGuardianProfile(event) {
    const id = event.target.value
    setSelectedGuardianId(id)
    setGuardianNote('')
    if (!id) {
      guardianReqRef.current += 1
      setGuardianLoading(false)
      setGuardianPhoneLocked(false)
      setValues(previous => ({ ...previous, guardian_name: '', guardian_phone: '' }))
      return
    }
    const reqId = ++guardianReqRef.current
    setGuardianLoading(true)
    try {
      const response = await fetchEditableProfile(id)
      if (reqId !== guardianReqRef.current) return
      const picked = response?.data
      const suggestedRelation = picked?.relationship === 'Cha'
        ? 'Cha'
        : picked?.relationship === 'Mẹ'
          ? 'Mẹ'
          : values.relationship === 'Con' && picked?.gender === 'male'
            ? 'Bố'
            : values.relationship === 'Con' && picked?.gender === 'female'
              ? 'Mẹ'
              : values.guardian_relationship
      const hasPhone = Boolean(picked?.phone)
      setValues(previous => ({
        ...previous,
        guardian_name: picked?.full_name || '',
        guardian_phone: picked?.phone || '',
        guardian_relationship: suggestedRelation,
      }))
      setGuardianPhoneLocked(hasPhone)
      if (!hasPhone) {
        setGuardianNote('Hồ sơ này chưa có số điện thoại, vui lòng nhập SĐT người giám hộ bên dưới.')
      }
      setErrors(previous => ({ ...previous, guardian_name: null, guardian_phone: null, guardian_relationship: null }))
    } catch (issue) {
      if (reqId === guardianReqRef.current) {
        setGuardianNote(issue.message || 'Không tải được thông tin hồ sơ đã chọn.')
      }
    } finally {
      if (reqId === guardianReqRef.current) {
        setGuardianLoading(false)
      }
    }
  }

  const inlineError = name => errors[name] && <p id={'profile-' + name + '-error'} role="alert" className="mt-1 text-sm text-red-800">{errors[name][0]}</p>
  function control(name,label,{required=false,type='text',maxLength,pattern,choices,hint,min,max,autoComplete,placeholder,readOnly=false}={}) {
    const id = 'profile-' + name
    const hintId = hint ? id + '-hint' : undefined
    const describedBy = [errors[name] ? id + '-error' : undefined, hintId].filter(Boolean).join(' ') || undefined
    const fieldClass = readOnly ? inputClass.replace('bg-white', 'bg-slate-100 text-slate-600') : inputClass
    const attributes = {id,name,value:values[name],onChange:change,required,readOnly,className:fieldClass,'aria-invalid':Boolean(errors[name]),'aria-describedby':describedBy,
      onInvalid: e => {const message = e.currentTarget.validationMessage;setErrors(previous => ({...previous,[name]:[message]}))},
      onBlur: e => {if (!e.currentTarget.validity.valid) {const message = e.currentTarget.validationMessage;setErrors(previous => ({...previous,[name]:[message]}))}}}
    return <div key={name}><label htmlFor={id} className="mb-1 block text-sm font-semibold">{label}{required && <span aria-hidden="true"> *</span>}</label>
      {choices ? <select {...attributes} disabled={!settings || (name === 'district' && !values.province) || (name === 'ward' && !values.district)}><option value="">Chọn {label.toLowerCase()}</option>{choices.map(value => <option key={value} value={value}>{({male:'Nam',female:'Nữ',other:'Khác'})[value] || value}</option>)}</select>
        : <input {...attributes} type={type} maxLength={maxLength} pattern={pattern} min={min} max={max} autoComplete={autoComplete} placeholder={placeholder}/>}
      {hint && <p id={hintId} className="mt-1 text-xs text-slate-500">{hint}</p>}
      {inlineError(name)}</div>
  }

  async function save(event) {
    event.preventDefault()
    if (busy || guardianLoading || !settings) return
    const trimmed = Object.fromEntries(fields.map(key => [key, values[key].trim() || null]))
    if (!hasCccd && !needsCccd) {
      trimmed.identity_card_issue_place = null
      trimmed.identity_card_expiry_date = null
      trimmed.province = null
      trimmed.district = null
      trimmed.ward = null
      trimmed.ethnicity = null
    }
    const issues = {}
    if (!trimmed.full_name) issues.full_name = ['Vui lòng nhập họ và tên.']
    if (needsCccd && !trimmed.identity_card_number) issues.identity_card_number = ['Số CCCD/Định danh là bắt buộc đối với bệnh nhân từ đủ ' + cccdThreshold + ' tuổi trở lên.']
    if (needsCccdDetails) {
      if (!trimmed.identity_card_issue_place) issues.identity_card_issue_place = ['Vui lòng nhập Nơi cấp CCCD/Định danh.']
      if (!trimmed.identity_card_expiry_date) issues.identity_card_expiry_date = ['Vui lòng nhập Ngày hết hạn CCCD/Định danh.']
      if (!trimmed.province) issues.province = ['Vui lòng chọn Tỉnh / Thành phố.']
      if (!trimmed.district) issues.district = ['Vui lòng chọn Quận / Huyện.']
      if (!trimmed.ward) issues.ward = ['Vui lòng chọn Phường / Xã.']
      if (!trimmed.ethnicity) issues.ethnicity = ['Vui lòng nhập Dân tộc.']
    }
    if (needsGuardian) for (const key of ['guardian_name','guardian_phone','guardian_relationship']) if (!trimmed[key]) issues[key] = ['Vui lòng nhập thông tin người giám hộ.']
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

  const lockedFromExisting = guardianMode === 'existing' && Boolean(selectedGuardianId)

  return <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <section role="dialog" aria-modal="true" aria-labelledby="profile-dialog-title" className="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-6 text-slate-800 shadow-xl">
      <header className="mb-5 flex items-center justify-between"><h2 id="profile-dialog-title" className="text-xl font-bold">{isEdit ? 'Chỉnh sửa hồ sơ' : 'Thêm hồ sơ mới'}</h2><button type="button" onClick={onClose} aria-label="Đóng" disabled={busy}><X size={20}/></button></header>
      {(error || options.error) && <p role="alert" className="mb-4 rounded bg-red-50 p-3 text-red-800">{error || options.error}</p>}
      {!settings && !options.error && <p role="status">Đang tải danh mục hồ sơ…</p>}
      <form onSubmit={save} className="space-y-5"><fieldset disabled={busy} className="grid grid-cols-1 gap-4 border-0 p-0 sm:grid-cols-2">
        {control('full_name','Họ và tên',{required:true,maxLength:150})}
        {control('phone','Số điện thoại (tùy chọn)',{type:'tel',maxLength:10,pattern:'0[35789][0-9]{8}'})}
        {control('dob','Ngày sinh',{required:true,type:'date',max:today()})}
        {control('gender','Giới tính',{required:true,choices:['male','female','other'].map(v => v)})}
        {control('relationship','Quan hệ với chủ tài khoản',{required:true,choices:['Bản thân','Cha','Mẹ','Con','Vợ','Chồng','Khác']})}
        {control('identity_card_number',cccdLabel,{required:needsCccd,maxLength:12,pattern:'[0-9]{9,12}',autoComplete:'off'})}
        {showCccdDetails && (
          <div className="sm:col-span-2 grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2">
            <div className="sm:col-span-2">
              <p className="text-sm font-semibold text-slate-800">Thông tin trên CCCD/Định danh (bắt buộc khi cung cấp CCCD)</p>
              <p className="text-xs text-slate-600 mt-0.5">Địa chỉ hành chính 3 cấp ghi trên CCCD/giấy tờ</p>
            </div>
            {control('identity_card_issue_place','Nơi cấp CCCD/Định danh',{required:needsCccdDetails,maxLength:200,placeholder:'VD: Cục Cảnh sát QLHC về TTXH'})}
            {control('identity_card_expiry_date','Ngày hết hạn CCCD/Định danh',{required:needsCccdDetails,type:'date',min:isEdit ? undefined : today()})}
            {control('province','Tỉnh / Thành phố',{required:needsCccdDetails,choices:settings?.provinces || []})}
            {control('district','Quận / Huyện',{required:needsCccdDetails,choices:settings?.districts || []})}
            {control('ward','Phường / Xã',{required:needsCccdDetails,choices:settings?.wards || []})}
            {control('ethnicity','Dân tộc',{required:needsCccdDetails,maxLength:100})}
          </div>
        )}
        {control('address','Địa chỉ cụ thể (tùy chọn)',{maxLength:500})}
        {control('occupation','Nghề nghiệp (tùy chọn)',{maxLength:150})}
        {control('health_insurance_code','Mã thẻ BHYT (tùy chọn)',{maxLength:20,hint:'Nhập mã thẻ BHYT (nếu có) để cơ sở y tế hỗ trợ đối chiếu quyền lợi bảo hiểm khi tiếp nhận.'})}
        {control('email','Email (tùy chọn)',{type:'email',maxLength:254})}
      </fieldset>
      {showGuardianSection && <fieldset disabled={busy} className="grid gap-4 rounded-lg border border-amber-200 bg-amber-50 p-4 sm:grid-cols-3">
        <legend className="text-sm font-semibold">Người giám hộ{needsGuardian ? ' (bắt buộc dưới ' + guardianThreshold + ' tuổi)' : ' (tùy chọn)'}</legend>
        <div className="sm:col-span-3 space-y-2">
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              aria-pressed={guardianMode === 'manual'}
              onClick={() => switchGuardianMode('manual')}
              className={guardianMode === 'manual'
                ? 'rounded-lg bg-sage-800 px-3 py-1.5 text-xs font-semibold text-white'
                : 'rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-amber-100/60'}
            >
              Nhập thủ công
            </button>
            <button
              type="button"
              aria-pressed={guardianMode === 'existing'}
              disabled={profilesLoaded && adultProfiles.length === 0}
              onClick={() => switchGuardianMode('existing')}
              className={guardianMode === 'existing'
                ? 'rounded-lg bg-sage-800 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50'
                : 'rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-amber-100/60 disabled:cursor-not-allowed disabled:opacity-50'}
            >
              Chọn từ hồ sơ có sẵn (≥ {guardianThreshold} tuổi){profilesLoaded ? ` (${adultProfiles.length})` : ''}
            </button>
          </div>
          {profilesLoaded && adultProfiles.length === 0 && (
            <p className="text-xs text-slate-600">Chưa có hồ sơ đủ {guardianThreshold} tuổi để chọn nhanh.</p>
          )}
          {guardianMode === 'existing' && (
            <div className="space-y-1.5 pt-1">
              <label htmlFor="profile-guardian-source" className="block text-xs font-semibold text-slate-700">
                Chọn hồ sơ người giám hộ (≥ {guardianThreshold} tuổi)
              </label>
              <select
                id="profile-guardian-source"
                value={selectedGuardianId}
                onChange={handleSelectGuardianProfile}
                disabled={guardianLoading || !profilesLoaded || adultProfiles.length === 0}
                className={inputClass}
              >
                <option value="">-- Chọn hồ sơ đã tạo --</option>
                {adultProfiles.map(profile => (
                  <option key={profile.id} value={String(profile.id)}>
                    {profile.full_name} — {formatDobVN(profile.dob)} ({profile.relationship})
                  </option>
                ))}
              </select>
              {guardianLoading && <p className="text-xs text-slate-600">Đang lấy thông tin hồ sơ…</p>}
              {guardianNote && <p className="text-xs text-amber-800">{guardianNote}</p>}
            </div>
          )}
        </div>
        {control('guardian_name','Họ tên người giám hộ',{required:needsGuardian,maxLength:150,readOnly:lockedFromExisting})}
        {control('guardian_phone','SĐT người giám hộ',{required:needsGuardian,type:'tel',maxLength:10,pattern:'0[35789][0-9]{8}',readOnly:lockedFromExisting && guardianPhoneLocked})}
        {control('guardian_relationship','Quan hệ với người bệnh',{required:needsGuardian,maxLength:50})}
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
            Tôi đã đọc, hiểu và đồng ý với{' '}
            <button
              type="button"
              onClick={() => setTermsOpen(true)}
              className="font-semibold text-sage-700 underline underline-offset-2 hover:text-sage-900"
            >
              Thỏa thuận sử dụng dịch vụ MedSi
            </button>{' '}
            (bao gồm thông báo xử lý dữ liệu cá nhân).
          </label>
        </div>
      )}
      {inlineError('consent_agreed')}
      <footer className="flex justify-end gap-3 border-t pt-4"><button type="button" onClick={onClose} disabled={busy} className="rounded border px-4 py-2">Hủy</button><button disabled={busy || guardianLoading || !settings} className="rounded bg-sage-800 px-4 py-2 text-white">{busy ? 'Đang lưu…' : 'Lưu hồ sơ'}</button></footer>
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
