import { useEffect, useMemo, useState } from "react"
import {
  AlertTriangle,
  Building2,
  CheckCircle2,
  Clock,
  Database,
  Layers,
  Lock,
  Pencil,
  Plus,
  RefreshCw,
  Stethoscope,
  Tag,
  Trash2,
  Unlock,
  UserPlus,
  Users,
} from "lucide-react"
import adminApi from "@/api/adminApi"
import AdminGuard from "@/components/admin/AdminGuard"
import AdminHeader from "@/components/admin/AdminHeader"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { SLOT_STATUS_META, USER_STATUS_LABELS, formatDateVN, formatVnd } from "@/lib/adminFormatters"

function addMinutesToTime(hhmm, minutesToAdd) {
  if (!hhmm || !/^\d{2}:\d{2}/.test(hhmm)) return hhmm
  const [h, m] = hhmm.slice(0, 5).split(":").map(Number)
  const total = h * 60 + m + minutesToAdd
  const clamped = Math.min(23 * 60 + 59, Math.max(0, total))
  const nh = String(Math.floor(clamped / 60)).padStart(2, "0")
  const nm = String(clamped % 60).padStart(2, "0")
  return `${nh}:${nm}`
}

function getDefaultFutureDate() {
  const date = new Date(Date.now() + 86400000 * 2)
  return date.toISOString().split("T")[0]
}

function AdminCatalogContent() {
  const [activeTab, setActiveTab] = useState("specialties") // specialties | doctors | hospitals | exam_types | slots
  const [revision, setRevision] = useState(0)
  const [catalogState, setCatalogState] = useState({
    key: null,
    specialties: [],
    doctors: [],
    hospitals: [],
    examTypes: [],
    slots: [],
    staffAccounts: [],
    error: null,
  })

  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState(null)

  // Filters
  const [doctorSpecFilter, setDoctorSpecFilter] = useState("")
  const [slotOwnerFilter, setSlotOwnerFilter] = useState("all")
  const [slotStatusFilter, setSlotStatusFilter] = useState("all")

  // Modals
  const [specModal, setSpecModal] = useState(null) // null | { mode: 'create'|'edit', data }
  const [doctorModal, setDoctorModal] = useState(null)
  const [hospitalModal, setHospitalModal] = useState(null)
  const [examTypeModal, setExamTypeModal] = useState(null)
  const [staffModal, setStaffModal] = useState(null)

  // New slot form
  const [slotForm, setSlotForm] = useState(() => ({
    owner_type: "doctor",
    owner_id: "",
    specialty_id: "",
    work_date: getDefaultFutureDate(),
    start_time: "08:00",
    end_time: "08:30",
    capacity: 1,
  }))

  const requestKey = `catalog:${revision}`

  useEffect(() => {
    let cancelled = false
    Promise.all([
      adminApi.getSpecialties(),
      adminApi.getDoctors(),
      adminApi.getHospitals(),
      adminApi.getExamTypes(),
      adminApi.getSlots(),
      adminApi.getStaffAccounts().catch(() => ({ data: [] })),
    ])
      .then(([specRes, docRes, hospRes, examRes, slotRes, staffRes]) => {
        if (!cancelled) {
          setCatalogState({
            key: requestKey,
            specialties: Array.isArray(specRes?.data) ? specRes.data : [],
            doctors: Array.isArray(docRes?.data) ? docRes.data : [],
            hospitals: Array.isArray(hospRes?.data) ? hospRes.data : [],
            examTypes: Array.isArray(examRes?.data) ? examRes.data : [],
            slots: Array.isArray(slotRes?.data) ? slotRes.data : [],
            staffAccounts: Array.isArray(staffRes?.data) ? staffRes.data : [],
            error: null,
          })
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setCatalogState((prev) => ({
            ...prev,
            key: requestKey,
            error: err?.message || "Không thể tải dữ liệu Danh mục từ API.",
          }))
        }
      })

    return () => {
      cancelled = true
    }
  }, [requestKey])

  const { specialties, doctors, hospitals, examTypes, slots, staffAccounts } = catalogState
  const isLoading = catalogState.key !== requestKey
  const loadError = catalogState.key === requestKey ? catalogState.error : null

  const specialtyMap = useMemo(() => {
    const map = new Map()
    specialties.forEach((s) => map.set(s.id, s))
    return map
  }, [specialties])

  const hospitalSpecialtiesMap = useMemo(() => {
    const map = new Map()
    hospitals.forEach((h) => {
      map.set(h.id, { specIds: new Set(), hasGeneral: false, items: [] })
    })
    examTypes.forEach((et) => {
      const entry = map.get(et.hospital_id)
      if (!entry) return
      if (et.specialty_id == null) {
        entry.hasGeneral = true
      } else if (!entry.specIds.has(et.specialty_id)) {
        entry.specIds.add(et.specialty_id)
        const specObj = et.specialty || specialtyMap.get(et.specialty_id)
        if (specObj) entry.items.push(specObj)
      }
    })
    return map
  }, [hospitals, examTypes, specialtyMap])

  const doctorMap = useMemo(() => {
    const map = new Map()
    doctors.forEach((d) => map.set(d.id, d))
    return map
  }, [doctors])

  const hospitalMap = useMemo(() => {
    const map = new Map()
    hospitals.forEach((h) => map.set(h.id, h))
    return map
  }, [hospitals])

  const filteredDoctors = useMemo(() => {
    if (!doctorSpecFilter) return doctors
    return doctors.filter((d) => String(d.specialty_id) === String(doctorSpecFilter))
  }, [doctors, doctorSpecFilter])

  const filteredSlots = useMemo(() => {
    return slots.filter((s) => {
      if (slotOwnerFilter !== "all" && s.owner_type !== slotOwnerFilter) return false
      if (slotStatusFilter !== "all" && s.status !== slotStatusFilter) return false
      return true
    })
  }, [slots, slotOwnerFilter, slotStatusFilter])

  const runMutation = async (actionFn, successFallback) => {
    setBusy(true)
    setFeedback(null)
    try {
      const res = await actionFn()
      setFeedback({ type: "success", text: res?.message || successFallback })
      setRevision((r) => r + 1)
      return true
    } catch (err) {
      setFeedback({ type: "error", text: err?.message || "Thao tác thất bại." })
      return false
    } finally {
      setBusy(false)
    }
  }

  // -----------------------------------------------------------------------
  // Specialty Handlers
  // -----------------------------------------------------------------------
  const openCreateSpecialty = () =>
    setSpecModal({
      mode: "create",
      data: { code: "", name: "", description: "", default_instructions: "" },
    })

  const openEditSpecialty = (spec) =>
    setSpecModal({
      mode: "edit",
      id: spec.id,
      data: {
        code: spec.code || "",
        name: spec.name || "",
        description: spec.description || "",
        default_instructions: spec.default_instructions || "",
      },
    })

  const submitSpecialty = async (e) => {
    e.preventDefault()
    const payload = {
      code: specModal.data.code.trim(),
      name: specModal.data.name.trim(),
      description: specModal.data.description.trim() || null,
      default_instructions: specModal.data.default_instructions.trim() || null,
    }
    const ok = await runMutation(
      () =>
        specModal.mode === "create"
          ? adminApi.createSpecialty(payload)
          : adminApi.updateSpecialty(specModal.id, payload),
      "Lưu chuyên khoa thành công."
    )
    if (ok) setSpecModal(null)
  }

  const handleDeleteSpecialty = (spec) =>
    runMutation(() => adminApi.deleteSpecialty(spec.id), `Đã xóa chuyên khoa ${spec.name}.`)

  // -----------------------------------------------------------------------
  // Doctor Handlers
  // -----------------------------------------------------------------------
  const openCreateDoctor = () =>
    setDoctorModal({
      mode: "create",
      data: {
        name: "",
        specialty_id: specialties[0]?.id ? String(specialties[0].id) : "",
        hospital_id: hospitals[0]?.id ? String(hospitals[0].id) : "",
        title: "Bác sĩ Chuyên khoa I",
        years_experience: 10,
        consultation_fee: 300000,
        city: "Hồ Chí Minh",
        address: "",
        bio: "",
      },
    })

  const openEditDoctor = (doc) =>
    setDoctorModal({
      mode: "edit",
      id: doc.id,
      data: {
        name: doc.name || "",
        specialty_id: doc.specialty_id ? String(doc.specialty_id) : "",
        hospital_id: doc.hospital_id ? String(doc.hospital_id) : "",
        title: doc.title || "",
        years_experience: doc.years_experience ?? 0,
        consultation_fee: Number(doc.consultation_fee || 0),
        city: doc.city || "",
        address: doc.address || "",
        bio: doc.bio || "",
      },
    })

  const submitDoctor = async (e) => {
    e.preventDefault()
    const d = doctorModal.data
    const payload = {
      name: d.name.trim(),
      specialty_id: Number(d.specialty_id),
      hospital_id: d.hospital_id ? Number(d.hospital_id) : null,
      title: d.title.trim() || null,
      years_experience: d.years_experience === "" ? null : Number(d.years_experience),
      consultation_fee: Number(d.consultation_fee),
      city: d.city.trim(),
      address: d.address.trim() || null,
      bio: d.bio.trim() || null,
    }
    const ok = await runMutation(
      () =>
        doctorModal.mode === "create"
          ? adminApi.createDoctor(payload)
          : adminApi.updateDoctor(doctorModal.id, payload),
      "Lưu hồ sơ bác sĩ thành công."
    )
    if (ok) setDoctorModal(null)
  }

  const handleDeleteDoctor = (doc) =>
    runMutation(() => adminApi.deleteDoctor(doc.id), `Đã ngừng hoạt động bác sĩ ${doc.name}.`)

  // -----------------------------------------------------------------------
  // Hospital Handlers
  // -----------------------------------------------------------------------
  const openCreateHospital = () =>
    setHospitalModal({
      mode: "create",
      data: { name: "", city: "Hồ Chí Minh", address: "", hotline: "", latitude: "", longitude: "", description: "" },
    })

  const openEditHospital = (hosp) =>
    setHospitalModal({
      mode: "edit",
      id: hosp.id,
      data: {
        name: hosp.name || "",
        city: hosp.city || "",
        address: hosp.address || "",
        hotline: hosp.hotline || "",
        latitude: hosp.latitude ?? "",
        longitude: hosp.longitude ?? "",
        description: hosp.description || "",
      },
    })

  const submitHospital = async (e) => {
    e.preventDefault()
    const h = hospitalModal.data
    const payload = {
      name: h.name.trim(),
      city: h.city.trim(),
      address: h.address.trim(),
      hotline: h.hotline.trim() || null,
      latitude: h.latitude === "" ? null : Number(h.latitude),
      longitude: h.longitude === "" ? null : Number(h.longitude),
      description: h.description.trim() || null,
    }
    const ok = await runMutation(
      () =>
        hospitalModal.mode === "create"
          ? adminApi.createHospital(payload)
          : adminApi.updateHospital(hospitalModal.id, payload),
      "Lưu thông tin bệnh viện thành công."
    )
    if (ok) setHospitalModal(null)
  }

  const handleDeleteHospital = (hosp) =>
    runMutation(() => adminApi.deleteHospital(hosp.id), `Đã ngừng hoạt động ${hosp.name}.`)

  // -----------------------------------------------------------------------
  // Staff Account Handlers
  // -----------------------------------------------------------------------
  const openCreateStaff = (hospitalId = "") =>
    setStaffModal({
      hospital_id: hospitalId ? String(hospitalId) : String(hospitals[0]?.id || ""),
      name: "",
      email: "",
      phone: "",
      password: "",
    })

  const submitStaffAccount = async (e) => {
    e.preventDefault()
    if (!staffModal) return
    const ok = await runMutation(
      () =>
        adminApi.createStaffAccount({
          hospital_id: Number(staffModal.hospital_id),
          name: staffModal.name.trim(),
          email: staffModal.email.trim(),
          phone: staffModal.phone.trim() || null,
          password: staffModal.password,
        }),
      "Tạo tài khoản nhân viên tiếp nhận thành công."
    )
    if (ok) setStaffModal(null)
  }

  // -----------------------------------------------------------------------
  // Exam Type Handlers
  // -----------------------------------------------------------------------
  const openCreateExamType = () =>
    setExamTypeModal({
      mode: "create",
      data: {
        hospital_id: hospitals[0]?.id ? String(hospitals[0].id) : "",
        specialty_id: specialties[0]?.id ? String(specialties[0].id) : "",
        name: "",
        price: 200000,
      },
    })

  const openEditExamType = (et) =>
    setExamTypeModal({
      mode: "edit",
      id: et.id,
      data: {
        hospital_id: et.hospital_id ? String(et.hospital_id) : "",
        specialty_id: et.specialty_id ? String(et.specialty_id) : "",
        name: et.name || "",
        price: Number(et.price || 0),
      },
    })

  const submitExamType = async (e) => {
    e.preventDefault()
    const et = examTypeModal.data
    const payload = {
      hospital_id: Number(et.hospital_id),
      specialty_id: et.specialty_id ? Number(et.specialty_id) : null,
      name: et.name.trim(),
      price: Number(et.price),
    }
    const ok = await runMutation(
      () =>
        examTypeModal.mode === "create"
          ? adminApi.createExamType(payload)
          : adminApi.updateExamType(examTypeModal.id, payload),
      "Lưu gói loại khám thành công."
    )
    if (ok) setExamTypeModal(null)
  }

  const handleDeleteExamType = (et) =>
    runMutation(() => adminApi.deleteExamType(et.id), `Đã ngừng hoạt động gói khám ${et.name}.`)

  // -----------------------------------------------------------------------
  // Slot Handlers
  // -----------------------------------------------------------------------
  const selectedSlotOwnerId =
    slotForm.owner_id ||
    (slotForm.owner_type === "doctor" ? String(doctors[0]?.id || "") : String(hospitals[0]?.id || ""))

  const availableHospitalSlotSpecialties = useMemo(() => {
    if (slotForm.owner_type !== "hospital" || !selectedSlotOwnerId) return specialties
    const info = hospitalSpecialtiesMap.get(Number(selectedSlotOwnerId))
    if (!info || info.hasGeneral || info.items.length === 0) return specialties
    return info.items
  }, [slotForm.owner_type, selectedSlotOwnerId, hospitalSpecialtiesMap, specialties])

  const selectedSlotSpecialtyId =
    slotForm.specialty_id ||
    (slotForm.owner_type === "doctor" && selectedSlotOwnerId
      ? String(doctorMap.get(Number(selectedSlotOwnerId))?.specialty_id || specialties[0]?.id || "")
      : String(availableHospitalSlotSpecialties[0]?.id || specialties[0]?.id || ""))

  const effectiveEndTime =
    slotForm.owner_type === "doctor" ? addMinutesToTime(slotForm.start_time, 30) : slotForm.end_time

  const effectiveCapacity = slotForm.owner_type === "doctor" ? 1 : Number(slotForm.capacity || 1)

  const submitCreateSlot = async (e) => {
    e.preventDefault()
    if (!selectedSlotOwnerId || !selectedSlotSpecialtyId) return
    if (slotForm.start_time < "06:00" || slotForm.start_time >= "21:00" || effectiveEndTime > "21:00") {
      setFeedback({
        type: "error",
        text: "Khung giờ khám ngoại trú chỉ được mở trong khoảng 06:00 – 21:00.",
      })
      return
    }
    if (effectiveEndTime <= slotForm.start_time) {
      setFeedback({
        type: "error",
        text: "Giờ kết thúc phải sau giờ bắt đầu.",
      })
      return
    }
    await runMutation(
      () =>
        adminApi.createSlot({
          owner_type: slotForm.owner_type,
          owner_id: Number(selectedSlotOwnerId),
          specialty_id: Number(selectedSlotSpecialtyId),
          work_date: slotForm.work_date,
          start_time: slotForm.start_time,
          end_time: effectiveEndTime,
          capacity: effectiveCapacity,
        }),
      "Khởi tạo khung giờ mới thành công."
    )
  }

  const handleToggleBlockSlot = (slot) =>
    runMutation(() => adminApi.toggleBlockSlot(slot.id), "Đã cập nhật trạng thái khóa khung giờ.")

  const handleDeleteSlot = (slot) =>
    runMutation(() => adminApi.deleteSlot(slot.id), "Đã xóa khung giờ.")

  return (
    <div className="min-h-screen bg-background pb-16">
      <AdminHeader
        badge="Quản Trị Danh Mục"
        badgeIcon={Database}
        title="Quản Lý Danh Mục Y Tế & Khung Giờ"
        subtitle="Quản lý chuyên khoa, hồ sơ bác sĩ, cơ sở y tế, gói khám và lịch khung giờ phục vụ."
      />

      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 space-y-6">
        {/* Feedback / Error Alert */}
        {(feedback || loadError) && (
          <div
            role="alert"
            className={`rounded-xl border px-4 py-3 flex items-center justify-between gap-3 text-sm ${
              feedback?.type === "success"
                ? "border-emerald-200 bg-emerald-50 text-emerald-800"
                : "border-rose-200 bg-rose-50 text-rose-800"
            }`}
          >
            <div className="flex items-center gap-2.5">
              {feedback?.type === "success" ? (
                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              ) : (
                <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
              )}
              <span>{feedback?.text || loadError}</span>
            </div>
            {feedback && (
              <button type="button" onClick={() => setFeedback(null)} className="text-xs font-semibold underline">
                Đóng
              </button>
            )}
          </div>
        )}

        {/* Navigation Tabs */}
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
          <div className="flex items-center gap-2 overflow-x-auto scrollbar-none">
            {[
              { key: "specialties", label: `Chuyên Khoa (${specialties.length})`, Icon: Layers },
              { key: "doctors", label: `Bác Sĩ (${doctors.length})`, Icon: Stethoscope },
              { key: "hospitals", label: `Bệnh Viện (${hospitals.length})`, Icon: Building2 },
              { key: "exam_types", label: `Gói Khám Bệnh Viện (${examTypes.length})`, Icon: Tag },
              { key: "slots", label: `Khung Giờ (${slots.length})`, Icon: Clock },
            ].map(({ key, label, Icon }) => (
              <button
                key={key}
                type="button"
                onClick={() => setActiveTab(key)}
                className={`px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition-all whitespace-nowrap ${
                  activeTab === key
                    ? "bg-slate-900 text-white shadow-xs"
                    : "bg-white text-slate-600 hover:bg-slate-100 border border-slate-200"
                }`}
              >
                <Icon className="w-4 h-4 text-sage-500" />
                <span>{label}</span>
              </button>
            ))}
          </div>

          <Button
            type="button"
            size="sm"
            variant="outline"
            disabled={isLoading}
            onClick={() => setRevision((r) => r + 1)}
          >
            <RefreshCw className={`w-3.5 h-3.5 mr-1.5 ${isLoading ? "animate-spin" : ""}`} />
            <span>Làm mới</span>
          </Button>
        </div>

        {/* TAB 1: SPECIALTIES */}
        {activeTab === "specialties" && (
          <div className="space-y-4">
            <div className="flex items-center justify-between">
              <h2 className="text-lg font-bold text-slate-900">Danh Sách Chuyên Khoa ({specialties.length})</h2>
              <Button type="button" onClick={openCreateSpecialty} className="bg-sage-700 hover:bg-sage-800 text-white text-xs">
                <Plus className="w-4 h-4 mr-1" /> Thêm Chuyên Khoa
              </Button>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
              {specialties.map((spec) => (
                <Card key={spec.id} className="border-slate-200 shadow-sm flex flex-col justify-between">
                  <CardContent className="p-4 space-y-2">
                    <div className="flex items-center justify-between gap-2">
                      <Badge variant="info" className="font-mono">{spec.code}</Badge>
                      <span className="text-xs font-semibold text-slate-500">{spec.doctors_count ?? 0} bác sĩ</span>
                    </div>
                    <div className="font-bold text-slate-900">{spec.name}</div>
                    <p className="text-xs text-slate-500 line-clamp-2">{spec.description || "Chưa có mô tả"}</p>
                  </CardContent>
                  <div className="px-4 py-2.5 border-t border-slate-100 flex justify-end gap-2">
                    <Button type="button" size="sm" variant="outline" onClick={() => openEditSpecialty(spec)} className="text-xs h-8">
                      <Pencil className="w-3.5 h-3.5 mr-1" /> Sửa
                    </Button>
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      disabled={busy}
                      onClick={() => handleDeleteSpecialty(spec)}
                      className="text-xs h-8 text-rose-600 border-rose-200 hover:bg-rose-50"
                    >
                      <Trash2 className="w-3.5 h-3.5 mr-1" /> Xóa
                    </Button>
                  </div>
                </Card>
              ))}
            </div>
          </div>
        )}

        {/* TAB 2: DOCTORS */}
        {activeTab === "doctors" && (
          <div className="space-y-4">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div className="flex items-center gap-3">
                <h2 className="text-lg font-bold text-slate-900">Hồ Sơ Bác Sĩ ({filteredDoctors.length})</h2>
                <select
                  value={doctorSpecFilter}
                  onChange={(e) => setDoctorSpecFilter(e.target.value)}
                  className="h-9 rounded-md border border-slate-200 bg-white px-3 text-xs font-medium"
                >
                  <option value="">Tất cả chuyên khoa</option>
                  {specialties.map((s) => (
                    <option key={s.id} value={s.id}>{s.code} — {s.name}</option>
                  ))}
                </select>
              </div>
              <Button type="button" onClick={openCreateDoctor} className="bg-sage-700 hover:bg-sage-800 text-white text-xs">
                <Plus className="w-4 h-4 mr-1" /> Thêm Bác Sĩ
              </Button>
            </div>

            <Card className="border-slate-200 shadow-sm overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full text-left border-collapse text-sm">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      <th className="py-3 px-4">Bác Sĩ</th>
                      <th className="py-3 px-4">Chuyên Khoa</th>
                      <th className="py-3 px-4">Bệnh Viện / Khu Vực</th>
                      <th className="py-3 px-4">Phí Khám</th>
                      <th className="py-3 px-4">Kinh Nghiệm</th>
                      <th className="py-3 px-4 text-right">Thao Tác</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {filteredDoctors.map((doc) => (
                      <tr key={doc.id} className="hover:bg-slate-50/70">
                        <td className="py-3.5 px-4">
                          <div className="font-bold text-slate-900">{doc.name}</div>
                          <div className="text-xs text-slate-500">{doc.title || "Bác sĩ"}</div>
                        </td>
                        <td className="py-3.5 px-4">
                          <Badge variant="info">{doc.specialty?.name || `#${doc.specialty_id}`}</Badge>
                        </td>
                        <td className="py-3.5 px-4">
                          <div className="text-slate-800">{doc.hospital?.name || "Phòng khám độc lập"}</div>
                          <div className="text-xs text-slate-500">{doc.city}</div>
                        </td>
                        <td className="py-3.5 px-4 font-bold text-emerald-700">{formatVnd(doc.consultation_fee)}</td>
                        <td className="py-3.5 px-4 text-slate-600">{doc.years_experience ?? 0} năm</td>
                        <td className="py-3.5 px-4 text-right">
                          <div className="inline-flex gap-2">
                            <Button type="button" size="sm" variant="outline" onClick={() => openEditDoctor(doc)} className="h-8 text-xs">
                              <Pencil className="w-3.5 h-3.5 mr-1" /> Sửa
                            </Button>
                            <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              disabled={busy}
                              onClick={() => handleDeleteDoctor(doc)}
                              className="h-8 text-xs text-rose-600 border-rose-200 hover:bg-rose-50"
                            >
                              <Trash2 className="w-3.5 h-3.5 mr-1" /> Ngừng hoạt động
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Card>
          </div>
        )}

        {/* TAB 3: HOSPITALS */}
        {activeTab === "hospitals" && (
          <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <h2 className="text-lg font-bold text-slate-900">Bệnh Viện Hợp Tác ({hospitals.length})</h2>
              <div className="flex flex-wrap gap-2">
                <Button type="button" variant="outline" onClick={() => openCreateStaff()} className="text-xs border-sage-300 text-sage-800 hover:bg-sage-50">
                  <UserPlus className="w-4 h-4 mr-1" /> Cấp Tài Khoản Tiếp Nhận
                </Button>
                <Button type="button" onClick={openCreateHospital} className="bg-sage-700 hover:bg-sage-800 text-white text-xs">
                  <Plus className="w-4 h-4 mr-1" /> Thêm Bệnh Viện
                </Button>
              </div>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {hospitals.map((hosp) => {
                const specInfo = hospitalSpecialtiesMap.get(hosp.id)
                return (
                  <Card key={hosp.id} className="border-slate-200 shadow-sm">
                    <CardContent className="p-5 space-y-2.5">
                      <div className="flex items-start justify-between gap-2">
                        <div>
                          <div className="font-bold text-base text-slate-900">{hosp.name}</div>
                          <div className="text-xs text-slate-500">{hosp.address} — <strong>{hosp.city}</strong></div>
                        </div>
                        <Badge variant="success">{hosp.city}</Badge>
                      </div>
                      <p className="text-xs text-slate-600">{hosp.description}</p>
                      <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                        <span className="text-[11px] font-semibold text-slate-500">Chuyên khoa phục vụ:</span>
                        {specInfo?.items?.length > 0 ? (
                          specInfo.items.map((sp) => (
                            <Badge key={sp.id} variant="info" className="text-[11px]">{sp.name}</Badge>
                          ))
                        ) : specInfo?.hasGeneral ? (
                          <Badge variant="secondary" className="text-[11px]">Khám tổng quát (tất cả chuyên khoa)</Badge>
                        ) : (
                          <span className="text-[11px] text-slate-400">Chưa gắn gói khám chuyên khoa</span>
                        )}
                      </div>
                      <div className="flex flex-wrap gap-3 text-xs text-slate-500 pt-1">
                        <span>Đường dây nóng: <strong>{hosp.hotline || "—"}</strong></span>
                        <span>Tọa độ: <code>{hosp.latitude ?? "—"}, {hosp.longitude ?? "—"}</code></span>
                        <span>{hosp.doctors_count ?? 0} bác sĩ • {hosp.exam_types_count ?? 0} gói khám</span>
                      </div>
                      <div className="pt-2 border-t border-slate-100 flex flex-wrap justify-end gap-2">
                        <Button type="button" size="sm" variant="outline" onClick={() => openCreateStaff(hosp.id)} className="h-8 text-xs text-sage-800 border-sage-200 hover:bg-sage-50">
                          <UserPlus className="w-3.5 h-3.5 mr-1" /> Cấp tài khoản tiếp nhận
                        </Button>
                        <Button type="button" size="sm" variant="outline" onClick={() => openEditHospital(hosp)} className="h-8 text-xs">
                          <Pencil className="w-3.5 h-3.5 mr-1" /> Sửa
                        </Button>
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          disabled={busy}
                          onClick={() => handleDeleteHospital(hosp)}
                          className="h-8 text-xs text-rose-600 border-rose-200 hover:bg-rose-50"
                        >
                          <Trash2 className="w-3.5 h-3.5 mr-1" /> Ngừng hoạt động
                        </Button>
                      </div>
                    </CardContent>
                  </Card>
                )
              })}
            </div>

            <Card className="border-slate-200 shadow-sm overflow-hidden">
              <CardHeader className="pb-3 flex flex-row items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                  <Users className="w-4 h-4 text-sage-700" />
                  <CardTitle className="text-base">Tài Khoản Nhân Viên Tiếp Nhận ({staffAccounts.length})</CardTitle>
                </div>
                <span className="text-xs text-slate-500">Mỗi tài khoản gắn cố định 1 bệnh viện tiếp nhận</span>
              </CardHeader>
              <div className="overflow-x-auto">
                <table className="w-full text-left border-collapse text-sm">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      <th className="py-3 px-4">Nhân Viên</th>
                      <th className="py-3 px-4">Email / SĐT</th>
                      <th className="py-3 px-4">Bệnh Viện Phụ Trách</th>
                      <th className="py-3 px-4">Trạng Thái</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {staffAccounts.length === 0 ? (
                      <tr>
                        <td colSpan={4} className="py-6 text-center text-slate-500 text-xs">
                          Chưa có tài khoản nhân viên tiếp nhận nào.
                        </td>
                      </tr>
                    ) : (
                      staffAccounts.map((st) => (
                        <tr key={st.id} className="hover:bg-slate-50/70">
                          <td className="py-3 px-4 font-semibold text-slate-900">{st.name}</td>
                          <td className="py-3 px-4 text-xs text-slate-600">
                            <div>{st.email}</div>
                            {st.phone && <div className="text-slate-400">{st.phone}</div>}
                          </td>
                          <td className="py-3 px-4 text-slate-800">{st.hospital?.name || hospitalMap.get(st.hospital_id)?.name || "—"}</td>
                          <td className="py-3 px-4">
                            <Badge variant={st.status === "active" ? "success" : "warning"}>
                              {USER_STATUS_LABELS[st.status] || st.status}
                            </Badge>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
          </div>
        )}

        {/* TAB 4: EXAM TYPES */}
        {activeTab === "exam_types" && (
          <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 className="text-lg font-bold text-slate-900">Gói Khám Bệnh Viện ({examTypes.length})</h2>
                <p className="text-xs text-slate-500 mt-0.5">
                  Cấu hình dịch vụ, chuyên khoa phục vụ và mức phí cho luồng đặt khám tại bệnh viện (đặt khám bác sĩ lấy phí trực tiếp từ hồ sơ bác sĩ).
                </p>
              </div>
              <Button type="button" onClick={openCreateExamType} className="bg-sage-700 hover:bg-sage-800 text-white text-xs">
                <Plus className="w-4 h-4 mr-1" /> Thêm Gói Khám
              </Button>
            </div>
            <Card className="border-slate-200 shadow-sm overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full text-left border-collapse text-sm">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      <th className="py-3 px-4">Tên Gói Khám</th>
                      <th className="py-3 px-4">Bệnh Viện</th>
                      <th className="py-3 px-4">Chuyên Khoa</th>
                      <th className="py-3 px-4">Giá Khám</th>
                      <th className="py-3 px-4 text-right">Thao Tác</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {examTypes.map((et) => (
                      <tr key={et.id} className="hover:bg-slate-50/70">
                        <td className="py-3.5 px-4 font-semibold text-slate-900">{et.name}</td>
                        <td className="py-3.5 px-4 text-slate-700">{et.hospital?.name || `#${et.hospital_id}`}</td>
                        <td className="py-3.5 px-4">
                          <Badge variant="info">{et.specialty?.name || "Chung"}</Badge>
                        </td>
                        <td className="py-3.5 px-4 font-bold text-emerald-700">{formatVnd(et.price)}</td>
                        <td className="py-3.5 px-4 text-right">
                          <div className="inline-flex gap-2">
                            <Button type="button" size="sm" variant="outline" onClick={() => openEditExamType(et)} className="h-8 text-xs">
                              <Pencil className="w-3.5 h-3.5 mr-1" /> Sửa
                            </Button>
                            <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              disabled={busy}
                              onClick={() => handleDeleteExamType(et)}
                              className="h-8 text-xs text-rose-600 border-rose-200 hover:bg-rose-50"
                            >
                              <Trash2 className="w-3.5 h-3.5 mr-1" /> Ngừng hoạt động
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Card>
          </div>
        )}

        {/* TAB 5: SLOTS */}
        {activeTab === "slots" && (
          <div className="space-y-6">
            <Card className="border-slate-200 shadow-sm">
              <CardHeader className="pb-3">
                <CardTitle className="text-base">Khởi Tạo Khung Giờ Mới</CardTitle>
                <p className="text-xs text-slate-500">
                  Giờ khám ngoại trú hỗ trợ từ 06:00 đến 21:00. Khung giờ bác sĩ tự động cố định độ dài 30 phút và sức chứa 1 chỗ.
                </p>
              </CardHeader>
              <CardContent>
                <form onSubmit={submitCreateSlot} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3 items-end">
                  <div>
                    <Label className="text-xs">Đối tượng</Label>
                    <select
                      value={slotForm.owner_type}
                      onChange={(e) =>
                        setSlotForm((prev) => ({ ...prev, owner_type: e.target.value, owner_id: "", specialty_id: "" }))
                      }
                      className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                    >
                      <option value="doctor">Bác sĩ</option>
                      <option value="hospital">Bệnh viện</option>
                    </select>
                  </div>
                  <div className="lg:col-span-2">
                    <Label className="text-xs">{slotForm.owner_type === "doctor" ? "Chọn Bác sĩ" : "Chọn Bệnh viện"}</Label>
                    <select
                      value={selectedSlotOwnerId}
                      onChange={(e) => setSlotForm((prev) => ({ ...prev, owner_id: e.target.value, specialty_id: "" }))}
                      className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                    >
                      {slotForm.owner_type === "doctor"
                        ? doctors.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)
                        : hospitals.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}
                    </select>
                  </div>
                  <div>
                    <Label className="text-xs">Chuyên khoa</Label>
                    <select
                      value={selectedSlotSpecialtyId}
                      onChange={(e) => setSlotForm((prev) => ({ ...prev, specialty_id: e.target.value }))}
                      className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                    >
                      {(slotForm.owner_type === "hospital" ? availableHospitalSlotSpecialties : specialties).map((s) => (
                        <option key={s.id} value={s.id}>{s.code} — {s.name}</option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <Label className="text-xs">Ngày khám</Label>
                    <Input
                      type="date"
                      required
                      value={slotForm.work_date}
                      onChange={(e) => setSlotForm((prev) => ({ ...prev, work_date: e.target.value }))}
                      className="mt-1"
                    />
                  </div>
                  <div className="grid grid-cols-2 gap-1.5">
                    <div>
                      <Label className="text-xs">Bắt đầu</Label>
                      <Input
                        type="time"
                        min="06:00"
                        max="20:59"
                        required
                        value={slotForm.start_time}
                        onChange={(e) => setSlotForm((prev) => ({ ...prev, start_time: e.target.value }))}
                        className="mt-1 px-2"
                      />
                    </div>
                    <div>
                      <Label className="text-xs">Kết thúc</Label>
                      <Input
                        type="time"
                        min="06:01"
                        max="21:00"
                        required
                        disabled={slotForm.owner_type === "doctor"}
                        value={effectiveEndTime}
                        onChange={(e) => setSlotForm((prev) => ({ ...prev, end_time: e.target.value }))}
                        className="mt-1 px-2 disabled:bg-slate-100"
                      />
                    </div>
                  </div>
                  <div className="flex items-end gap-2">
                    <div className="w-20">
                      <Label className="text-xs">Số chỗ</Label>
                      <Input
                        type="number"
                        min={1}
                        required
                        disabled={slotForm.owner_type === "doctor"}
                        value={effectiveCapacity}
                        onChange={(e) => setSlotForm((prev) => ({ ...prev, capacity: e.target.value }))}
                        className="mt-1 disabled:bg-slate-100"
                      />
                    </div>
                    <Button type="submit" disabled={busy} className="bg-sage-700 hover:bg-sage-800 text-white text-xs h-10">
                      <Plus className="w-4 h-4 mr-1" /> Tạo
                    </Button>
                  </div>
                </form>
              </CardContent>
            </Card>

            <div className="flex flex-wrap items-center justify-between gap-3">
              <h2 className="text-lg font-bold text-slate-900">Danh Sách Khung Giờ ({filteredSlots.length})</h2>
              <div className="flex gap-2">
                <select
                  value={slotOwnerFilter}
                  onChange={(e) => setSlotOwnerFilter(e.target.value)}
                  className="h-9 rounded-md border border-slate-200 bg-white px-3 text-xs"
                >
                  <option value="all">Tất cả khung giờ</option>
                  <option value="doctor">Khung giờ bác sĩ</option>
                  <option value="hospital">Khung giờ bệnh viện</option>
                </select>
                <select
                  value={slotStatusFilter}
                  onChange={(e) => setSlotStatusFilter(e.target.value)}
                  className="h-9 rounded-md border border-slate-200 bg-white px-3 text-xs"
                >
                  <option value="all">Tất cả trạng thái</option>
                  <option value="available">Còn chỗ</option>
                  <option value="full">Đã đầy</option>
                  <option value="blocked">Đã khóa</option>
                </select>
              </div>
            </div>

            <Card className="border-slate-200 shadow-sm overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full text-left border-collapse text-sm">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      <th className="py-3 px-4">Ngày / Giờ</th>
                      <th className="py-3 px-4">Đơn Vị Phụ Trách</th>
                      <th className="py-3 px-4">Chuyên Khoa</th>
                      <th className="py-3 px-4">Đã Đặt / Sức Chứa</th>
                      <th className="py-3 px-4">Trạng Thái</th>
                      <th className="py-3 px-4 text-right">Thao Tác</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {filteredSlots.slice(0, 60).map((slot) => {
                      const ownerName =
                        slot.owner_type === "doctor"
                          ? doctorMap.get(slot.owner_id)?.name || `Bác sĩ #${slot.owner_id}`
                          : hospitalMap.get(slot.owner_id)?.name || `Bệnh viện #${slot.owner_id}`
                      const slotMeta = SLOT_STATUS_META[slot.status] || { label: slot.status, variant: "secondary" }
                      return (
                        <tr key={slot.id} className="hover:bg-slate-50/70">
                          <td className="py-3 px-4">
                            <div className="font-semibold text-slate-900">{formatDateVN(slot.work_date)}</div>
                            <div className="text-xs text-slate-500">
                              {String(slot.start_time).slice(0, 5)} – {String(slot.end_time).slice(0, 5)}
                            </div>
                          </td>
                          <td className="py-3 px-4">
                            <div className="font-medium text-slate-800">{ownerName}</div>
                            <span className="text-[11px] text-slate-400">
                              {slot.owner_type === "doctor" ? "Bác sĩ" : "Bệnh viện"}
                            </span>
                          </td>
                          <td className="py-3 px-4">{slot.specialty?.name || `#${slot.specialty_id}`}</td>
                          <td className="py-3 px-4 font-mono">
                            {slot.booked_count} / {slot.capacity}
                          </td>
                          <td className="py-3 px-4">
                            <Badge variant={slotMeta.variant}>{slotMeta.label}</Badge>
                          </td>
                          <td className="py-3 px-4 text-right">
                            <div className="inline-flex gap-2">
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() => handleToggleBlockSlot(slot)}
                                className="h-8 text-xs"
                              >
                                {slot.status === "blocked" ? (
                                  <><Unlock className="w-3.5 h-3.5 mr-1" /> Mở khóa</>
                                ) : (
                                  <><Lock className="w-3.5 h-3.5 mr-1" /> Khóa ca</>
                                )}
                              </Button>
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() => handleDeleteSlot(slot)}
                                className="h-8 text-xs text-rose-600 border-rose-200 hover:bg-rose-50"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </div>
              {filteredSlots.length > 60 && (
                <div className="px-4 py-2.5 bg-slate-50 border-t border-slate-200 text-xs text-slate-500">
                  Đang hiển thị 60 / {filteredSlots.length} khung giờ đầu tiên (hãy lọc theo loại hoặc trạng thái để thu gọn).
                </div>
              )}
            </Card>
          </div>
        )}
      </div>

      {/* SPECIALTY MODAL */}
      {specModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">
              {specModal.mode === "create" ? "Thêm Chuyên Khoa Mới" : "Cập Nhật Chuyên Khoa"}
            </h2>
            <form onSubmit={submitSpecialty} className="space-y-3">
              <div>
                <Label className="text-xs">Mã chuyên khoa (VD: CK15)</Label>
                <Input
                  required
                  value={specModal.data.code}
                  onChange={(e) => setSpecModal((m) => ({ ...m, data: { ...m.data, code: e.target.value } }))}
                  className="mt-1"
                />
              </div>
              <div>
                <Label className="text-xs">Tên chuyên khoa</Label>
                <Input
                  required
                  value={specModal.data.name}
                  onChange={(e) => setSpecModal((m) => ({ ...m, data: { ...m.data, name: e.target.value } }))}
                  className="mt-1"
                />
              </div>
              <div>
                <Label className="text-xs">Mô tả</Label>
                <textarea
                  rows={2}
                  value={specModal.data.description}
                  onChange={(e) => setSpecModal((m) => ({ ...m, data: { ...m.data, description: e.target.value } }))}
                  className="mt-1 w-full rounded-md border border-slate-200 p-2 text-sm"
                />
              </div>
              <div>
                <Label className="text-xs">Chỉ dẫn mặc định trên phiếu</Label>
                <textarea
                  rows={2}
                  value={specModal.data.default_instructions}
                  onChange={(e) =>
                    setSpecModal((m) => ({ ...m, data: { ...m.data, default_instructions: e.target.value } }))
                  }
                  className="mt-1 w-full rounded-md border border-slate-200 p-2 text-sm"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="outline" onClick={() => setSpecModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busy} className="bg-sage-700 hover:bg-sage-800 text-white">Lưu</Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* DOCTOR MODAL */}
      {doctorModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 space-y-4 shadow-xl max-h-[90vh] overflow-y-auto">
            <h2 className="text-lg font-bold text-slate-900">
              {doctorModal.mode === "create" ? "Thêm Hồ Sơ Bác Sĩ" : "Cập Nhật Hồ Sơ Bác Sĩ"}
            </h2>
            <form onSubmit={submitDoctor} className="space-y-3">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <Label className="text-xs">Họ tên bác sĩ</Label>
                  <Input
                    required
                    value={doctorModal.data.name}
                    onChange={(e) => setDoctorModal((m) => ({ ...m, data: { ...m.data, name: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label className="text-xs">Học vị / Chức danh</Label>
                  <Input
                    value={doctorModal.data.title}
                    onChange={(e) => setDoctorModal((m) => ({ ...m, data: { ...m.data, title: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label className="text-xs">Chuyên khoa</Label>
                  <select
                    required
                    value={doctorModal.data.specialty_id}
                    onChange={(e) => setDoctorModal((m) => ({ ...m, data: { ...m.data, specialty_id: e.target.value } }))}
                    className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                  >
                    {specialties.map((s) => (
                      <option key={s.id} value={s.id}>{s.code} — {s.name}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <Label className="text-xs">Bệnh viện công tác</Label>
                  <select
                    value={doctorModal.data.hospital_id}
                    onChange={(e) => setDoctorModal((m) => ({ ...m, data: { ...m.data, hospital_id: e.target.value } }))}
                    className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                  >
                    <option value="">Không gắn bệnh viện</option>
                    {hospitals.map((h) => (
                      <option key={h.id} value={h.id}>{h.name}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <Label className="text-xs">Giá khám (VNĐ)</Label>
                  <Input
                    type="number"
                    min={0}
                    required
                    value={doctorModal.data.consultation_fee}
                    onChange={(e) =>
                      setDoctorModal((m) => ({ ...m, data: { ...m.data, consultation_fee: e.target.value } }))
                    }
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label className="text-xs">Số năm kinh nghiệm</Label>
                  <Input
                    type="number"
                    min={0}
                    max={70}
                    value={doctorModal.data.years_experience}
                    onChange={(e) =>
                      setDoctorModal((m) => ({ ...m, data: { ...m.data, years_experience: e.target.value } }))
                    }
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label className="text-xs">Tỉnh / Thành phố</Label>
                  <Input
                    required
                    value={doctorModal.data.city}
                    onChange={(e) => setDoctorModal((m) => ({ ...m, data: { ...m.data, city: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label className="text-xs">Địa chỉ khám</Label>
                  <Input
                    value={doctorModal.data.address}
                    onChange={(e) => setDoctorModal((m) => ({ ...m, data: { ...m.data, address: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
              </div>
              <div>
                <Label className="text-xs">Tiểu sử chuyên môn</Label>
                <textarea
                  rows={2}
                  value={doctorModal.data.bio}
                  onChange={(e) => setDoctorModal((m) => ({ ...m, data: { ...m.data, bio: e.target.value } }))}
                  className="mt-1 w-full rounded-md border border-slate-200 p-2 text-sm"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="outline" onClick={() => setDoctorModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busy} className="bg-sage-700 hover:bg-sage-800 text-white">Lưu</Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* HOSPITAL MODAL */}
      {hospitalModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">
              {hospitalModal.mode === "create" ? "Thêm Bệnh Viện Mới" : "Cập Nhật Bệnh Viện"}
            </h2>
            <form onSubmit={submitHospital} className="space-y-3">
              <div>
                <Label className="text-xs">Tên bệnh viện</Label>
                <Input
                  required
                  value={hospitalModal.data.name}
                  onChange={(e) => setHospitalModal((m) => ({ ...m, data: { ...m.data, name: e.target.value } }))}
                  className="mt-1"
                />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <Label className="text-xs">Tỉnh / Thành phố</Label>
                  <Input
                    required
                    value={hospitalModal.data.city}
                    onChange={(e) => setHospitalModal((m) => ({ ...m, data: { ...m.data, city: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label className="text-xs">Đường dây nóng</Label>
                  <Input
                    value={hospitalModal.data.hotline}
                    onChange={(e) => setHospitalModal((m) => ({ ...m, data: { ...m.data, hotline: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
              </div>
              <div>
                <Label className="text-xs">Địa chỉ</Label>
                <Input
                  required
                  value={hospitalModal.data.address}
                  onChange={(e) => setHospitalModal((m) => ({ ...m, data: { ...m.data, address: e.target.value } }))}
                  className="mt-1"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <Label className="text-xs">Vĩ độ</Label>
                  <Input
                    type="number"
                    step="any"
                    value={hospitalModal.data.latitude}
                    onChange={(e) => setHospitalModal((m) => ({ ...m, data: { ...m.data, latitude: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label className="text-xs">Kinh độ</Label>
                  <Input
                    type="number"
                    step="any"
                    value={hospitalModal.data.longitude}
                    onChange={(e) => setHospitalModal((m) => ({ ...m, data: { ...m.data, longitude: e.target.value } }))}
                    className="mt-1"
                  />
                </div>
              </div>
              <div>
                <Label className="text-xs">Mô tả tiếp đón</Label>
                <textarea
                  rows={2}
                  value={hospitalModal.data.description}
                  onChange={(e) => setHospitalModal((m) => ({ ...m, data: { ...m.data, description: e.target.value } }))}
                  className="mt-1 w-full rounded-md border border-slate-200 p-2 text-sm"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="outline" onClick={() => setHospitalModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busy} className="bg-sage-700 hover:bg-sage-800 text-white">Lưu</Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* EXAM TYPE MODAL */}
      {examTypeModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">
              {examTypeModal.mode === "create" ? "Thêm Gói Loại Khám" : "Cập Nhật Gói Loại Khám"}
            </h2>
            <form onSubmit={submitExamType} className="space-y-3">
              <div>
                <Label className="text-xs">Bệnh viện</Label>
                <select
                  required
                  value={examTypeModal.data.hospital_id}
                  onChange={(e) => setExamTypeModal((m) => ({ ...m, data: { ...m.data, hospital_id: e.target.value } }))}
                  className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                >
                  {hospitals.map((h) => (
                    <option key={h.id} value={h.id}>{h.name}</option>
                  ))}
                </select>
              </div>
              <div>
                <Label className="text-xs">Chuyên khoa</Label>
                <select
                  required
                  value={examTypeModal.data.specialty_id}
                  onChange={(e) => setExamTypeModal((m) => ({ ...m, data: { ...m.data, specialty_id: e.target.value } }))}
                  className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                >
                  {examTypeModal.mode === "edit" && examTypeModal.data.specialty_id === "" && (
                    <option value="">Khám tổng quát (tất cả chuyên khoa)</option>
                  )}
                  {specialties.map((s) => (
                    <option key={s.id} value={s.id}>{s.code} — {s.name}</option>
                  ))}
                </select>
              </div>
              <div>
                <Label className="text-xs">Tên gói khám</Label>
                <Input
                  required
                  value={examTypeModal.data.name}
                  onChange={(e) => setExamTypeModal((m) => ({ ...m, data: { ...m.data, name: e.target.value } }))}
                  className="mt-1"
                />
              </div>
              <div>
                <Label className="text-xs">Giá khám (VNĐ)</Label>
                <Input
                  type="number"
                  min={0}
                  required
                  value={examTypeModal.data.price}
                  onChange={(e) => setExamTypeModal((m) => ({ ...m, data: { ...m.data, price: e.target.value } }))}
                  className="mt-1"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="outline" onClick={() => setExamTypeModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busy} className="bg-sage-700 hover:bg-sage-800 text-white">Lưu</Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* STAFF ACCOUNT MODAL */}
      {staffModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
            <h2 className="text-lg font-bold text-slate-900">Cấp Tài Khoản Nhân Viên Tiếp Nhận</h2>
            <p className="text-xs text-slate-500">
              Nhân viên tiếp nhận sẽ buộc đổi mật khẩu khi đăng nhập lần đầu và chỉ được quét mã tiếp nhận thuộc bệnh viện được phân công.
            </p>
            <form onSubmit={submitStaffAccount} className="space-y-3">
              <div>
                <Label className="text-xs">Bệnh viện công tác</Label>
                <select
                  required
                  value={staffModal.hospital_id}
                  onChange={(e) => setStaffModal((m) => ({ ...m, hospital_id: e.target.value }))}
                  className="mt-1 h-10 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm"
                >
                  {hospitals.map((h) => (
                    <option key={h.id} value={h.id}>{h.name}</option>
                  ))}
                </select>
              </div>
              <div>
                <Label className="text-xs">Họ tên nhân viên</Label>
                <Input
                  required
                  maxLength={150}
                  value={staffModal.name}
                  onChange={(e) => setStaffModal((m) => ({ ...m, name: e.target.value }))}
                  className="mt-1"
                />
              </div>
              <div>
                <Label className="text-xs">Email đăng nhập</Label>
                <Input
                  type="email"
                  required
                  value={staffModal.email}
                  onChange={(e) => setStaffModal((m) => ({ ...m, email: e.target.value }))}
                  className="mt-1"
                />
              </div>
              <div>
                <Label className="text-xs">Số điện thoại (tùy chọn)</Label>
                <Input
                  maxLength={20}
                  value={staffModal.phone}
                  onChange={(e) => setStaffModal((m) => ({ ...m, phone: e.target.value }))}
                  className="mt-1"
                />
              </div>
              <div>
                <Label className="text-xs">Mật khẩu tạm (tối thiểu 8 ký tự)</Label>
                <Input
                  type="password"
                  required
                  minLength={8}
                  autoComplete="new-password"
                  value={staffModal.password}
                  onChange={(e) => setStaffModal((m) => ({ ...m, password: e.target.value }))}
                  className="mt-1"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="outline" onClick={() => setStaffModal(null)}>Hủy</Button>
                <Button type="submit" disabled={busy} className="bg-sage-700 hover:bg-sage-800 text-white">Tạo tài khoản</Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}

export default function AdminCatalogPage() {
  return (
    <AdminGuard returnTo="/admin/catalog">
      <AdminCatalogContent />
    </AdminGuard>
  )
}
