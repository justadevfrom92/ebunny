<?php

namespace App\Http\Controllers\Backend\Sheriff;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\HistoryItem;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSignIn;
use App\Support\AdminApps;
use App\Support\History;
use App\Support\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sheriff → Users: the employees who sign in to the admin. Each has a role, and access can be
 * added or taken away for one person on top of it (e.g. a CSR who may not make permanent deletes).
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $users = User::with(['role', 'manager'])->orderByDesc('active')->orderBy('name')->get();

        return view('backend.sheriff.users', [
            // Employees by department, then 3rd-party company users by company
            'groups' => $users->where('active', true)->whereNull('company')->groupBy(fn ($u) => $u->department ?? 'No department')->sortKeys(),
            'external' => $users->where('active', true)->whereNotNull('company')->groupBy('company')->sortKeys(),
            'disabled' => $users->where('active', false),
            'apps' => AdminApps::all(),
            'rights' => config('admin.permissions'),
            'q' => $q,
        ]);
    }

    public function create(): View
    {
        return $this->form(new User(['active' => true]));
    }

    /** Directory profile: who they are, their team, what they can open and do, recent activity, and Log in as. */
    public function show(User $user): View
    {
        $user->load(['role', 'manager', 'reports' => fn ($q) => $q->orderBy('name')]);

        return view('backend.sheriff.user-show', [
            'u' => $user,
            'apps' => AdminApps::all(),
            'rights' => config('admin.permissions'),
            'changes' => $user->accessChanges(),
            'blocked' => request()->user()->cannotLogInAs($user),
            'activity' => HistoryItem::with('customer')->where('user_id', $user->id)->latest('created_at')->latest('id')->limit(20)->get(),
            'logins' => HistoryItem::where('model', 'AdminLogin_model')->where('record_id', $user->id)->latest('created_at')->limit(6)->get(),
        ]);
    }

    /** Lost phone and backup codes: turn their two-step sign-in off so their password works on its own; they turn it on again with a new phone. */
    public function twoStepOff(Request $request, User $user): RedirectResponse
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id, 'action' => 'updated', 'summary' => 'Two-step sign-in turned off by '.$request->user()->name]);
        AdminNotification::notify($user, 'security', 'Your two-step sign-in was turned off', $request->user()->name.' turned it off in Sheriff. Turn it on again in Account → Two-Step Sign-in.', route('admin.account.two-step'));

        return back()->with('status', $user->name.'\'s two-step sign-in is off.');
    }

    /** Sign in as this person to see the admin the way they do. The session remembers who you are so you can switch back. */
    public function logInAs(Request $request, User $user): RedirectResponse
    {
        if ($why = $request->user()->cannotLogInAs($user)) {
            return back()->withErrors(['login_as' => 'Can\'t log in as '.$user->name.': '.$why]);
        }
        $me = $request->user();
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $me->id, 'action' => 'logged', 'summary' => 'Logged in as '.$user->name.' (from Sheriff)']);
        // Stay "logged in as" across a chain: the first person is who you go back to
        $original = $request->session()->get('impersonator_id', $me->id);
        UserSignIn::end($request, 'Used Log in as for '.$user->name);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('impersonator_id', $original);
        UserSignIn::start($request, $user, 'log_in_as', $original);
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id, 'action' => 'logged', 'summary' => 'Signed in by '.$me->name.' with Log in as']);

        return redirect()->route('admin.launcher')->with('status', 'You are logged in as '.$user->name.'. Use "Back to '.$me->name.'" at the top to return.');
    }

    public function edit(User $user): View
    {
        return $this->form($user);
    }

    private function form(User $user): View
    {
        return view('backend.sheriff.user-form', [
            'u' => $user,
            'roles' => Role::orderBy('name')->get(),
            'managers' => User::where('active', true)->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'title']),
            'apps' => AdminApps::all(),
            'rights' => config('admin.permissions'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $user = User::create($data + ['active' => true]);

        return redirect()->route('sheriff.users.show', $user)->with('status', $user->name.' added. Share the temporary password with them securely.');
    }

    /** The edit form, or a quick change from the list (enable/disable). */
    public function update(Request $request, User $user): RedirectResponse
    {
        if (! $request->has('name')) {
            // Quick changes without the full form: enable/disable, or a new password
            if ($request->has('active')) {
                if ($user->is($request->user())) {
                    return back()->withErrors(['user' => 'You cannot disable your own account.']);
                }
                $user->update(['active' => $request->boolean('active')]);

                return back()->with('status', $user->name.($user->active ? ' enabled' : ' disabled'));
            }
            $user->update($request->validate(['password' => ['required', ...PasswordRules::rules($user)]]) + ['password_changed_at' => null]);

            return back()->with('status', $user->name.'\'s password changed. They\'ll pick their own at their next sign-in.');
        }
        $data = $this->validated($request, $user);
        if ($user->is($request->user()) && ($data['role_id'] != $user->role_id || in_array('sheriff', $data['denied_perms'], true))) {
            return back()->withInput()->withErrors(['role_id' => 'You cannot change your own role or remove your own Sheriff access.']);
        }
        $user->update($data);

        return redirect()->route('sheriff.users.show', $user)->with('status', $user->name.' saved');
    }

    private function validated(Request $request, ?User $user): array
    {
        $perms = array_merge(array_keys(AdminApps::all()), array_keys(config('admin.permissions')));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:200', Rule::unique('users', 'email')->ignore($user)],
            'employee_id' => ['nullable', 'string', 'max:20', Rule::unique('users', 'employee_id')->ignore($user)],
            'title' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', Rule::in(config('admin.departments'))],
            'manager_id' => ['nullable', 'exists:users,id', Rule::notIn([$user?->id])],
            'phone_ext' => ['nullable', 'string', 'max:10'],
            'customer_account' => ['nullable', 'string', 'max:20', 'exists:customers,account'],
            'location' => ['nullable', 'string', 'max:100'],
            'hired_on' => ['nullable', 'date'],
            'company' => ['nullable', 'string', 'max:120'],
            'access_ends_on' => ['nullable', 'date'],
            'role_id' => ['required', 'exists:roles,id'],
            'access' => ['array'],
            'access.*' => [Rule::in(['role', 'allow', 'deny'])],
            'access_note' => ['nullable', 'string', 'max:250'],
            'languages' => ['nullable', 'array'],
            'languages.*' => [Rule::in(config('corral.staff_languages'))],
            'password' => [$user ? 'nullable' : 'required', ...PasswordRules::rules($user)],
        ]);
        // Per-person access: "allow" adds what the role lacks, "deny" takes away what it has
        $role = Role::find($data['role_id']);
        $data['extra_perms'] = $data['denied_perms'] = [];
        foreach ($data['access'] ?? [] as $perm => $choice) {
            if (! in_array($perm, $perms, true)) {
                continue;
            }
            $inRole = in_array($perm, $role->perms ?? [], true);
            if ($choice === 'allow' && ! $inRole) {
                $data['extra_perms'][] = $perm;
            } elseif ($choice === 'deny' && $inRole) {
                $data['denied_perms'][] = $perm;
            }
        }
        unset($data['access']);
        $data['languages'] = array_values(array_unique($data['languages'] ?? [])) ?: null;
        if (! $data['extra_perms'] && ! $data['denied_perms']) {
            $data['access_note'] = null;   // no exceptions, nothing to explain
        }
        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $data['password_changed_at'] = null;   // set by an administrator: they pick their own at next sign-in
        }

        return $data;
    }
}
