<?php

namespace App\Http\Controllers;

use App\Mail\UserCredentialsMail;
use App\Models\User;
use App\Services\Audit;
use App\Services\DataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserAccountController extends Controller
{
    /** IWMS_UserTypes: 1 = Admin. Administrators are always active and cannot be deactivated. */
    private const ADMIN_TYPE_ID = 1;

    /**
     * User types that must be linked to an AgentGroup, and which
     * AgentGroup.category they may choose from.
     * 5 = Ticketing, 6 = OIC, 7 = OIC2 (IDs from IWMS_UserTypes).
     */
    private const AGENT_LINKED_TYPES = [
        5 => ['category' => 'Agent',    'label' => 'Agent'],
        6 => ['category' => 'Terminal', 'label' => 'Terminal'],
        7 => ['category' => 'Terminal', 'label' => 'Terminal'],
    ];

    public function __construct(private DataService $data) {}

    public function index(Request $request): View
    {
        $q    = trim((string) $request->query('q', ''));
        $type = (int) $request->query('type', 0);

        $users = $this->data->getUserAccounts($q, $type)->withQueryString();

        // attach agent_group_id and is_active to each row, whatever columns DataService selected
        $extra = DB::table('users')
            ->whereIn('id', $users->pluck('id'))
            ->get(['id', 'agent_group_id', 'is_active'])
            ->keyBy('id');

        $users->getCollection()->transform(function ($u) use ($extra) {
            $u->agent_group_id = $extra[$u->id]->agent_group_id ?? null;
            // administrators are always active, whatever the column says
            $u->is_active = (int) $u->usertype_id === self::ADMIN_TYPE_ID
                ? true
                : (bool) ($extra[$u->id]->is_active ?? true);
            return $u;
        });

        return view('users.index', [
            'users'       => $users,
            'userTypes'   => $this->data->getUserTypes(),
            'agentGroups' => $this->agentGroupsByType(),
            'q'           => $q,
            'type'        => $type,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        set_time_limit(120);   // sending the email can be slow; the DB round trips are slow too

        $d       = $request->validate($this->rules(), $this->messages());
        $agentId = $this->agentIdFor($d);
        $core    = Arr::except($d, ['agent_group_id']);   // DataService only sees the fields it already knows

        try {
            $user = $this->data->createUserAccount($core, fn (User $u, string $plain) =>
                Mail::to($u->email)->send(new UserCredentialsMail($u, $plain, userType: $this->typeName($u->usertype_id))));
        } catch (\Throwable $e) {
            report($e);

            // nothing was saved (rolled back), so there is no record id: log against the table name only
            Audit::log('email_failed',
                "Could not create user account for {$d['email']}: the credentials email failed to send, so nothing was saved.",
                'users', null, $this->snapshot($d));

            return back()->withInput()->with('error', 'The email could not be sent, so the account was not created. Check the mail settings and try again.');
        }

        // link the account to its agent / terminal (new accounts start active: the column defaults to 1)
        $user->forceFill(['agent_group_id' => $agentId])->save();

        Audit::log('created',
            "Created user account {$user->name} <{$user->email}>. Temporary password emailed.",
            $user, null, $this->snapshot($user->only(['name', 'email', 'usertype_id', 'agent_group_id'])));

        return redirect()->route('users.index')
            ->with('success', "Account created. A temporary password was emailed to {$user->email}.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $d       = $request->validate($this->rules($user->id), $this->messages());
        $agentId = $this->agentIdFor($d);
        $core    = Arr::except($d, ['agent_group_id']);

        $before = $this->snapshot($user->only(['name', 'email', 'usertype_id', 'agent_group_id']));

        $this->data->updateUserAccount($user, $core);
        $user->forceFill(['agent_group_id' => $agentId])->save();   // is_active is never changed here, only by toggleStatus()

        $after = $this->snapshot($user->only(['name', 'email', 'usertype_id', 'agent_group_id']));

        // keep only the fields that really changed, so the "What changed" popup stays clean
        $old = $new = [];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $old[$field] = $before[$field];
                $new[$field] = $value;
            }
        }

        if ($new) {
            Audit::log('updated',
                "Updated user account {$user->name} <{$user->email}> (changed: " . implode(', ', array_keys($new)) . ').',
                $user, $old, $new);
        }

        return back()->with('success', "{$user->name} was updated.");
    }

    /** Activate / deactivate an account. Administrators and your own account can never be deactivated. */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        if ((int) $user->usertype_id === self::ADMIN_TYPE_ID) {
            return back()->with('error', 'Administrator accounts are always active.');
        }
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $new = ! (bool) $user->is_active;
        $user->forceFill(['is_active' => $new])->save();

        Audit::log('updated',
            ($new ? 'Activated' : 'Deactivated') . " user account {$user->name} <{$user->email}>.",
            $user, ['status' => $new ? 'Inactive' : 'Active'], ['status' => $new ? 'Active' : 'Inactive']);

        return back()->with('success', $new
            ? "{$user->name} is now active."
            : "{$user->name} was deactivated and will be signed out on their next request.");
    }

    public function resetPassword(User $user): RedirectResponse
    {
        set_time_limit(120);

        try {
            $this->data->resetUserPassword($user, fn (User $u, string $plain) =>
                Mail::to($u->email)->send(new UserCredentialsMail($u, $plain, isReset: true, userType: $this->typeName($u->usertype_id))));
        } catch (\Throwable $e) {
            report($e);

            Audit::log('email_failed',
                "Could not reset the password of {$user->name} <{$user->email}>: the email failed to send, so the password was not changed.",
                $user);

            return back()->with('error', 'The email could not be sent, so the password was not changed. Try again.');
        }

        // Audit stores the key "password" as [hidden]: it records that it changed, never the value
        Audit::log('password_reset',
            "Admin reset the password of {$user->name} <{$user->email}>. New temporary password emailed.",
            $user, null, ['password' => 'changed']);

        return back()->with('success', "A new temporary password was emailed to {$user->email}.");
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $old  = $this->snapshot($user->only(['name', 'email', 'usertype_id', 'agent_group_id']));   // read before the row is gone
        $name = "{$user->name} <{$user->email}>";

        $this->data->deleteUserAccount($user);

        Audit::log('deleted', "Deleted user account {$name}.", $user, $old);

        return back()->with('success', "{$user->name} was deleted.");
    }

    /**
     * Log-friendly copy of the editable fields: the user type and agent show names instead of ids.
     * Never includes the password.
     */
    private function snapshot(array $d): array
    {
        return [
            'name'      => $d['name'] ?? null,
            'email'     => $d['email'] ?? null,
            'user_type' => $this->typeName($d['usertype_id'] ?? null),
            'agent'     => $this->agentName($d['agent_group_id'] ?? null),
        ];
    }

    private function typeName(int|string|null $id): string
    {
        if (! $id) {
            return 'Not assigned';
        }

        return $this->data->getUserTypes()->firstWhere('ID', (int) $id)?->UserType ?? "#{$id}";
    }

    private function agentName(int|string|null $id): ?string
    {
        if (! $id) {
            return null;
        }

        return DB::table('AgentGroup')->where('ID', (int) $id)->value('AgentGroupName') ?? "#{$id}";
    }

    /** The agent id to store: only for user types that need one, otherwise null. */
    private function agentIdFor(array $d): ?int
    {
        return isset(self::AGENT_LINKED_TYPES[(int) $d['usertype_id']])
            ? (int) $d['agent_group_id']
            : null;
    }

    /**
     * Options for the Agent / Terminal select, keyed by user type id:
     * [5 => ['label' => 'Agent', 'items' => [['id' => 143, 'name' => '...'], ...]], 6 => [...]]
     */
    private function agentGroupsByType(): array
    {
        $rows = DB::table('AgentGroup')
            ->whereIn('category', array_column(self::AGENT_LINKED_TYPES, 'category'))
            ->orderBy('AgentGroupName')
            ->get(['ID', 'AgentGroupName', 'category']);

        $out = [];
        foreach (self::AGENT_LINKED_TYPES as $typeId => $cfg) {
            $out[$typeId] = [
                'label' => $cfg['label'],
                'items' => $rows->where('category', $cfg['category'])
                    ->map(fn ($r) => ['id' => (int) $r->ID, 'name' => $r->AgentGroupName])
                    ->values()
                    ->all(),
            ];
        }

        return $out;
    }

    /** The same email may have several accounts, but only one per user type. */
    private function rules(?int $ignoreId = null): array
    {
        $typeId   = request()->integer('usertype_id');
        $category = self::AGENT_LINKED_TYPES[$typeId]['category'] ?? null;

        return [
            'name'        => ['required', 'string', 'max:255'],
            'email'       => ['required', 'string', 'email', 'max:255',
                              Rule::unique('users', 'email')
                                  ->where(fn ($q) => $q->where('usertype_id', $typeId))
                                  ->ignore($ignoreId)],
            'usertype_id' => ['required', 'integer', Rule::exists('IWMS_UserTypes', 'ID')],

            // required for Ticketing (Agent) and OIC / OIC2 (Terminal), and must be of the matching category
            'agent_group_id' => $category
                ? ['required', 'integer', Rule::exists('AgentGroup', 'ID')->where('category', $category)]
                : ['nullable'],
        ];
    }

    private function messages(): array
    {
        return [
            'email.unique'            => 'This email already has an account with that user type. Pick a different user type or email.',
            'agent_group_id.required' => 'Choose the agent or terminal this account belongs to.',
            'agent_group_id.exists'   => 'That choice is not valid for this user type.',
        ];
    }
}