<?php

namespace App\Http\Controllers\Backend\Sheriff;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\AdminApps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Which apps and rights each role has. Administrator always has everything. */
class RoleController extends Controller
{
    public static function perms(): array
    {
        return collect(AdminApps::all())->map(fn ($a) => $a['name'])
            ->merge(config('admin.permissions'))->all();
    }

    public function index(): View
    {
        return view('backend.sheriff.roles', ['roles' => Role::withCount('users')->orderBy('id')->get(), 'perms' => self::perms()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $valid = array_keys(self::perms());
        $data = $request->validate(['perms' => ['array'], 'perms.*' => ['array'], 'perms.*.*' => ['in:'.implode(',', $valid)], 'two_step' => ['array'],
            'credit_limit' => ['array'], 'credit_limit.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'idle_minutes' => ['array'], 'idle_minutes.*' => ['nullable', 'integer', 'min:5', 'max:720']], ['idle_minutes.*.min' => 'Idle sign-out must be at least 5 minutes.', 'idle_minutes.*.max' => 'Idle sign-out can be at most 720 minutes (12 hours).']);

        foreach (Role::all() as $role) {
            // Two-Step Required: everyone in the role sets up two-step sign-in before using the admin (Administrator included)
            $role->update(['require_two_step' => isset($data['two_step'][$role->id]),
                'credit_limit' => isset($data['credit_limit'][$role->id]) && $data['credit_limit'][$role->id] !== '' ? $data['credit_limit'][$role->id] : null,
                'idle_minutes' => ($data['idle_minutes'][$role->id] ?? '') !== '' ? (int) $data['idle_minutes'][$role->id] : null]);
            if ($role->isAdministrator()) {
                continue;
            }
            // Read-Only: people in the role can look but not change anything (the Administrator role never is)
            $role->update(['perms' => array_values(array_intersect($valid, $data['perms'][$role->id] ?? [])), 'read_only' => $request->boolean('read_only.'.$role->id)]);
        }

        return back()->with('status', 'Roles saved');
    }
}
