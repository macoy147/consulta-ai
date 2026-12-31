<?php

namespace App\Models;

use App\Notifications\AccountPasswordReset;
use App\Notifications\AccountVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, SoftDeletes;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_STUDENT = 'student';

    public const ROLE_FACULTY = 'faculty';

    public const ROLE_DEAN = 'dean';

    public const ROLE_GUIDANCE_SAO = 'guidance_sao';

    public const ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_STUDENT,
        self::ROLE_FACULTY,
        self::ROLE_DEAN,
        self::ROLE_GUIDANCE_SAO,
    ];

    protected $fillable = [
        'name',
        'display_name',
        'email',
        'password',
        'institutional_id',
        'contact_number',
        'role',
        'account_status',
        'position_title',
        'department_name',
        'office_location',
        'office_type',
        'last_login_at',
        'notification_email_enabled',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'google_linked_at' => 'datetime',
            'has_local_password' => 'boolean',
            'notification_email_enabled' => 'boolean',
        ];
    }

    public function hasGoogleLinked(): bool
    {
        return is_string($this->google_sub) && trim($this->google_sub) !== '';
    }

    public function usesLocalPassword(): bool
    {
        return (bool) ($this->has_local_password ?? true);
    }

    public function authMethodLabel(): string
    {
        if ($this->hasGoogleLinked() && $this->usesLocalPassword()) {
            return 'Google + Password';
        }
        if ($this->hasGoogleLinked()) {
            return 'Google';
        }
        if (! $this->usesLocalPassword()) {
            return 'Google · Awaiting sign-in';
        }

        return 'Password';
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new AccountPasswordReset($token));
    }

    public function sendEmailVerificationNotification()
    {
        $this->notify(new AccountVerifyEmail);
    }

    public function isFaculty(): bool
    {
        return $this->hasRole(self::ROLE_FACULTY);
    }

    public function isStudent(): bool
    {
        return $this->hasRole(self::ROLE_STUDENT);
    }

    public function isDean(): bool
    {
        return $this->hasRole(self::ROLE_DEAN);
    }

    public function isGuidanceSao(): bool
    {
        return $this->hasRole(self::ROLE_GUIDANCE_SAO);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function roleLabel(): string
    {
        return self::roleDisplayName($this->role);
    }

    public static function roleDisplayName(string $role): string
    {
        return match ($role) {
            self::ROLE_ADMIN => 'Administrator',
            self::ROLE_STUDENT => 'Student',
            self::ROLE_FACULTY => 'Faculty',
            self::ROLE_DEAN => 'Dean',
            self::ROLE_GUIDANCE_SAO => 'Guidance / Student Affairs Office',
            default => 'Unassigned',
        };
    }

    public function createdFacultyAccounts()
    {
        return $this->hasMany(User::class, 'created_by');
    }

    public function studyLoads()
    {
        return $this->hasMany(StudyLoad::class, 'student_user_id');
    }

    public function activeStudyLoad()
    {
        return $this->hasOne(StudyLoad::class, 'student_user_id')
            ->whereHas('term', fn ($query) => $query->where('is_active', true));
    }

    public function consultationRequests()
    {
        return $this->hasMany(ConsultationRequest::class, 'student_id');
    }

    public function appointmentsAsStudent()
    {
        return $this->hasMany(AppointmentSchedule::class, 'student_id');
    }

    public function appointmentsAsProvider()
    {
        return $this->hasMany(AppointmentSchedule::class, 'provider_user_id');
    }
}
