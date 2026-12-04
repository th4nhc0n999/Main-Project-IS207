import {useState} from 'react'
import { useAuth } from '@/context/AuthContext'
import ProfileModal from './ProfileModal'

export default function ProfileCreator({onCreated}){
  const [open,setOpen]=useState(false)
  const { user, loading } = useAuth()
  if (loading || user?.status !== 'active' || !['patient', 'admin'].includes(user.role)) return null
  return <div><button type="button" onClick={()=>setOpen(true)}>Tạo hồ sơ mới</button>
    <ProfileModal isOpen={open} onClose={()=>setOpen(false)} onCreated={onCreated}/>
  </div>
}
