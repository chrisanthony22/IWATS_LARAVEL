<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Which user types does this email have an account for?
     */
    public function userTypes(Request $request, DataService $data): JsonResponse
    {
        $email = $request->validate([
            'email' => ['required', 'email'],
        ])['email'];

        $ids = User::where('email', $email)
            ->pluck('usertype_id')
            ->map(fn ($v) => (int) $v)
            ->unique();

        $types = $data->getUserTypes()
            ->filter(fn ($t) => $ids->contains((int) $t->ID))
            ->map(fn ($t) => ['id' => (int) $t->ID, 'name' => $t->UserType])
            ->values();

        return response()->json(['types' => $types]);
    }

    /**
     * Email the password reset link.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email'       => ['required', 'email'],
            'usertype_id' => ['required', 'integer'],
        ]);

        $status = Password::sendResetLink(
            $request->only('email', 'usertype_id'),
            function (User $user, string $token) {
                $url = rtrim(config('app.url'), '/') . route('password.reset', [
                    'token'       => $token,
                    'email'       => $user->email,
                    'usertype_id' => $user->usertype_id,
                ], false);

                $minutes = config('auth.passwords.users.expire', 60);

                Mail::raw(
                    "Hello {$user->name},\n\n"
                    . "Use this link to continue with your IWATS account:\n{$url}\n\n"
                    . "The link expires in {$minutes} minutes. "
                    . "If you did not request it, you can ignore this message.",
                    fn ($m) => $m->to($user->email)->subject('IWATS account access link')
                );

                Log::info('Password reset email sent', [
                    'user_id' => $user->id,
                    'to'      => $user->email,
                ]);
            }
        );

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withInput($request->only('email', 'usertype_id'))
                ->withErrors(['email' => __($status)]);
    }
}