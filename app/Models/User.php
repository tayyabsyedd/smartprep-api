<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'is_enrolled',
        'enrollment_id',
        'fcm_token',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_enrolled' => 'boolean',
        ];
    }

    public function enrollmentRequests()
    {
        return $this->hasMany(EnrollmentRequest::class);
    }

    public function testAttempts()
    {
        return $this->hasMany(TestAttempt::class);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function entitlements()
    {
        return $this->hasMany(Entitlement::class);
    }

    public function activeEntitlements()
    {
        return $this->entitlements()->whereNull('revoked_at');
    }

    public function tutorProfile()
    {
        return $this->hasOne(Tutor::class);
    }

    public function sessionsAsStudent()
    {
        return $this->hasMany(Session::class, 'student_id');
    }

    public function batchBookings()
    {
        return $this->hasMany(BatchBooking::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function claimedRoster()
    {
        return $this->hasOne(InstituteRoster::class, 'claimed_by');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isContentManager(): bool
    {
        return $this->role === 'content_manager';
    }

    /**
     * Filament panel access: full admins, plus content managers
     * (institute staff who add tests/questions; resource-level checks
     * limit them to Content resources).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() || $this->isContentManager();
    }

    public function isInstructor(): bool
    {
        return $this->role === 'instructor';
    }

    /**
     * Does the user currently have access to this purchasable?
     * Access checks always go through entitlements, never purchases.
     */
    public function canAccess(string $type, int $id): bool
    {
        return $this->activeEntitlements()
            ->where('entitled_type', $type)
            ->where('entitled_id', $id)
            ->exists();
    }

    /**
     * Free-test allowance per module (client rule, 2026-12-17):
     * 2 distinct tests for logged-in non-enrolled students,
     * 5 distinct tests total for enrolled students.
     */
    public function freeTestAllowance(): int
    {
        return $this->is_enrolled ? 5 : 2;
    }

    /**
     * Distinct tests already accessed free in a module. Submitted
     * attempts marked used_free_quota count once per test, so retakes
     * never consume more allowance. Attempts on is_free tests are
     * marked too (they count toward the cap, but stay accessible
     * forever -- see AccessService); entitled (purchased/granted)
     * attempts are not marked and never count.
     */
    public function freeTestsUsed(Module $module): int
    {
        return $this->testAttempts()
            ->where('status', 'submitted')
            ->where('used_free_quota', true)
            ->whereHas('test', fn ($q) => $q->where('module_id', $module->id))
            ->select('test_id')
            ->distinct()
            ->get()
            ->count();
    }

    public function freeTestsRemaining(Module $module): int
    {
        return max(0, $this->freeTestAllowance() - $this->freeTestsUsed($module));
    }

    /**
     * Has the student already submitted an attempt of this test?
     * Retaking an already-attempted test is always allowed.
     */
    public function hasSubmittedAttempt(Test $test): bool
    {
        return $this->testAttempts()
            ->where('test_id', $test->id)
            ->where('status', 'submitted')
            ->exists();
    }
}
