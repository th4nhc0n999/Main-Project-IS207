<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Models\PatientProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PatientProfilePolicy
{
    public function view(User $user, PatientProfile $profile): bool
    {
        if ($user->status !== UserStatus::ACTIVE) {
            return false;
        }
        if ($user->role === 'admin') {
            return true;
        }
        if ($user->role === 'patient') {
            return (int) $profile->user_id === (int) $user->id;
        }

        return $user->role === 'doctor' && DB::table('bookings as b')->join('doctors as d', 'd.id', '=', 'b.doctor_id')
            ->where('b.patient_profile_id', $profile->id)->where('d.user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->status === UserStatus::ACTIVE && in_array($user->role, ['patient', 'admin'], true);
    }

    public function update(User $user, PatientProfile $profile): bool
    {
        return $this->create($user) && ($user->role === 'admin' || (int) $profile->user_id === (int) $user->id);
    }

    public function delete(User $user, PatientProfile $profile): bool
    {
        return $this->update($user, $profile);
    }
}
