<?php

namespace App\Enums;

enum Role: string
{
    case PATIENT = 'patient';
    case DOCTOR = 'doctor';
    case STAFF = 'staff';
    case ADMIN = 'admin';
}
