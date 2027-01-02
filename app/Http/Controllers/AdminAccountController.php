<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use App\Services\EmailVerificationCodeService;
use App\Services\GoogleAuthService;
use App\Services\IntakeEligibilityService;
use App\Services\ManagedAccountService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminAccountController extends Controller
{
    public function __construct(private readonly ManagedAccountService $accounts) {}

    public function index(Request $request)
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(ManagedAccountService::ROLES)], 'status' => ['nullable', Rule::in(['active', 'inactive'])]]);
        $query = User::whereIn('role', ManagedAccountService::ROLES)
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('account_status', $status))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('institutional_id', 'like', '%'.$search.'%')));

        return view('proposal.admin-users', [
            'users' => $query->orderBy('role')->orderBy('name')->paginate(20)->withQueryString(),
            'roles' => ManagedAccountService::ROLES,
            'accounts' => $this->accounts,
            'googleConfigured' => app(GoogleAuthService::class)->isConfigured(),
        ]);
    }

    public function store(Request $request)
    {
        $this->normalize($request);
        $data = $request->validate($this->rules($request));
        DB::transaction(function () use ($request, $data) {
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->first();
            abort_unless($actor?->isAdmin() && $actor->account_status === 'active', 403);
            $this->assertUniqueEmail($data['email']);
            $this->assertUniqueIdentifier($data['institutional_id']);
            $accessMode = $data['access_mode'] ?? 'password';
            $isGoogleOnly = $accessMode === 'google';
            $attributes = [
                'name' => $data['name'], 'display_name' => $data['name'], 'institutional_id' => $data['institutional_id'],
                'email' => $data['email'], 'password' => $isGoogleOnly ? Str::random(64) : $data['password'], 'role' => $data['role'], 'account_status' => 'active',
                'department_name' => $data['role'] === User::ROLE_STUDENT ? null : $data['department_name'],
                'position_title' => $data['role'] === User::ROLE_STUDENT ? null : ($data['position_title'] ?? match ($data['role']) {
                    User::ROLE_DEAN => 'College Dean', User::ROLE_GUIDANCE_SAO => 'Guidance / SAO Staff', default => 'Faculty Member',
                }),
                'office_location' => $data['role'] === User::ROLE_STUDENT ? null : ($data['office_location'] ?? null),
                'contact_number' => $data['contact_number'] ?? null,
            ];
            $user = app(IntakeEligibilityService::class)->mutate(null, $attributes, function () use ($attributes, $isGoogleOnly) {
                $created = User::create($attributes);
                $created->forceFill([
                    'auth_provider' => $isGoogleOnly ? 'google' : 'local',
                    'has_local_password' => ! $isGoogleOnly,
                ])->save();

                return $created;
            });
            if ($user->isStudent()) {
                DB::table('student_profiles')->insert(['user_id' => $user->id, 'program_code' => $data['program_code'],
                    'program_name' => $data['program_code'], 'year_level' => $data['year_level'], 'section_code' => $data['section_code'] ?? null,
                    'student_status' => 'enrolled', 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $this->accounts->syncStaffProfile($user);
            }
            $auditFacts = [
                'role' => $user->role,
                'account_status' => 'active',
            ];
            if ($isGoogleOnly) {
                $auditFacts['auth_method'] = 'google';
            }
            app(AuditService::class)->log('account.created', $actor, $user, $auditFacts);
            app(NotificationService::class)->accountChanged($user, 'account_created', $actor);
        }, 3);

        return redirect()->route('admin.users.index')->with('success', 'Account created.');
    }

    public function edit(User $user)
    {
        $this->authorizeTarget($user);

        return view('proposal.admin-user-edit', ['account' => $user, 'revision' => $this->accounts->revision($user)]);
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeTarget($user);
        $this->normalize($request);
        $data = $request->validate($this->rules($request, $user));
        DB::transaction(function () use ($request, $user, $data) {
            $locked = $this->accounts->lockTarget($request->user(), $user, $data['account_revision']);
            if (($data['role'] ?? $locked->role) !== $locked->role || ($data['department_name'] ?? $locked->department_name) !== $locked->department_name) {
                throw ValidationException::withMessages(['account' => 'Role and department cannot be changed on this form.']);
            }
            $this->assertUniqueEmail($data['email'], $locked->id);
            $this->assertUniqueIdentifier($data['institutional_id'], $locked->id);
            $oldEmail = $locked->email;
            $oldName = $locked->name;
            $attributes = collect($data)->only(['name', 'email', 'institutional_id', 'position_title', 'office_location', 'contact_number'])->all();
            if ($locked->isStudent()) {
                unset($attributes['position_title'], $attributes['office_location']);
            }
            $locked->fill($attributes);
            if ($locked->display_name === $oldName) {
                $locked->display_name = $data['name'];
            }
            $emailChanged = $oldEmail !== $data['email'];
            if ($emailChanged) {
                $this->accounts->revokeResetTokens([$oldEmail, $data['email']]);
                app(EmailVerificationCodeService::class)->revokeLocked($locked);
                $locked->forceFill([
                    'email_verified_at' => null,
                    'google_sub' => null,
                    'google_avatar' => null,
                    'google_linked_at' => null,
                    'auth_provider' => $locked->usesLocalPassword() ? 'local' : 'google',
                    'remember_token' => Str::random(60),
                ]);
            }
            $changed = array_keys($locked->getDirty());
            app(IntakeEligibilityService::class)->mutate($locked, $attributes, function () use ($locked) {
                $locked->save();

                return $locked;
            });
            if (! $locked->isStudent()) {
                $this->accounts->syncStaffProfile($locked);
            }
            if ($changed) {
                app(AuditService::class)->log('account.updated', $request->user(), $locked, ['role' => $locked->role, 'changed_fields' => $changed]);
                app(NotificationService::class)->accountChanged($locked, 'profile_updated', $request->user());
            }
        }, 3);

        return redirect()->route('admin.users.edit', $user)->with('success', 'Account updated.');
    }

    public function toggle(Request $request, User $user)
    {
        $this->authorizeTarget($user);
        $data = $request->validate(['account_revision' => ['required', 'string', 'size:64']]);
        DB::transaction(function () use ($request, $user, $data) {
            $locked = $this->accounts->lockTarget($request->user(), $user, $data['account_revision']);
            $attributes = ['account_status' => $locked->account_status === 'active' ? 'inactive' : 'active', 'remember_token' => Str::random(60)];
            app(IntakeEligibilityService::class)->mutate($locked, $attributes, function () use ($locked, $attributes) {
                $locked->forceFill($attributes)->save();

                return $locked;
            });
            $this->accounts->revokeResetTokens([$locked->email]);
            app(EmailVerificationCodeService::class)->revokeLocked($locked);
            app(AuditService::class)->log('account.status_changed', $request->user(), $locked, ['role' => $locked->role, 'account_status' => $locked->account_status]);
            if ($locked->account_status === 'active') {
                app(NotificationService::class)->accountChanged($locked, 'account_status_changed', $request->user());
            }
        }, 3);

        return back()->with('success', 'Account status updated.');
    }

    public function destroy(Request $request, User $user)
    {
        $this->authorizeTarget($user);
        $data = $request->validate(['account_revision' => ['required', 'string', 'size:64']]);
        DB::transaction(function () use ($request, $user, $data) {
            $locked = $this->accounts->lockTarget($request->user(), $user, $data['account_revision']);
            $this->accounts->assertCanDelete($locked);
            $this->accounts->revokeResetTokens([$locked->email]);
            app(EmailVerificationCodeService::class)->revokeLocked($locked);
            $attributes = ['account_status' => 'inactive', 'remember_token' => Str::random(60)];
            app(IntakeEligibilityService::class)->mutate($locked, $attributes, function () use ($locked, $attributes) {
                $locked->forceFill($attributes)->save();
                $locked->delete();

                return $locked;
            }, deleting: true);
            app(AuditService::class)->log('account.deleted', $request->user(), $locked, ['role' => $locked->role, 'account_status' => 'inactive']);
        }, 3);

        return redirect()->route('admin.users.index')->with('success', 'Account deleted.');
    }

    private function rules(Request $request, ?User $user = null): array
    {
        $role = $user?->role ?? $request->input('role');
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'institutional_id' => ['required', $role === User::ROLE_STUDENT ? 'digits:8' : 'string', 'max:50', Rule::unique('users', 'institutional_id')->ignore($user?->id)],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'position_title' => ['nullable', 'string', 'max:255'], 'office_location' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
        ];
        if ($user) {
            $rules['account_revision'] = ['required', 'string', 'size:64'];
            $rules['role'] = ['sometimes', 'required', Rule::in([$user->role])];
            $rules['department_name'] = ['sometimes', 'nullable', 'string', 'max:255'];
        } else {
            $accessMode = $request->input('access_mode', 'password');
            $rules += [
                'role' => ['required', Rule::in(ManagedAccountService::ROLES)],
                'access_mode' => ['nullable', Rule::in(['google', 'password'])],
                'password' => $accessMode === 'google'
                    ? ['nullable']
                    : ['bail', 'required', 'string', 'confirmed', 'min:8', 'max:72', function ($attribute, $value, $fail) {
                        if (strlen($value) > 72 || str_contains($value, "\0")) {
                            $fail('Please choose a different password.');
                        }
                    }],
                'department_name' => [$role !== User::ROLE_STUDENT ? 'required' : 'nullable', 'string', 'max:255'],
                'program_code' => ['nullable', 'required_if:role,student', 'string', 'max:30'],
                'year_level' => ['nullable', 'required_if:role,student', 'string', 'max:30'],
                'section_code' => ['nullable', 'string', 'max:30'],
            ];
        }

        return $rules;
    }

    private function normalize(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
    }

    private function assertUniqueEmail(string $email, ?int $except = null): void
    {
        if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->when($except, fn ($query) => $query->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address is already in use.']);
        }
    }

    private function authorizeTarget(User $user): void
    {
        abort_unless(in_array($user->role, ManagedAccountService::ROLES, true) && $user->id !== auth()->id(), 403);
    }

    private function assertUniqueIdentifier(string $identifier, ?int $except = null): void
    {
        $value = Str::lower($identifier);
        $exists = User::withTrashed()->whereRaw('LOWER(institutional_id) = ?', [$value])
            ->when($except, fn ($query) => $query->whereKeyNot($except))->exists();
        $profileExists = DB::table('staff_profiles')->whereRaw('LOWER(employee_number) = ?', [$value])
            ->when($except, fn ($query) => $query->where('user_id', '!=', $except))->exists();
        if ($exists || $profileExists) {
            throw ValidationException::withMessages(['institutional_id' => 'This institutional ID is already in use.']);
        }
    }
}
