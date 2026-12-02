<?php

namespace App\Http\Controllers;

use App\Actions\Accounts\RegisterAccount;
use App\Actions\Accounts\ResetAccountPassword;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Resources\SessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class SessionController extends Controller
{
    public function register(RegisterRequest $request, RegisterAccount $register): JsonResponse
    {
        $user = $register->handle($request->validated());
        Auth::guard('web')->login($user);
        $user->guild->loadSummary();

        return (new SessionResource($user))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        if (! Auth::guard('web')->attempt($request->validated())) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        return $this->show($request);
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->guild->loadSummary();

        return (new SessionResource($user))->response()->setStatusCode(200);
    }

    public function forgotPassword(ForgotPasswordRequest $request): Response
    {
        try {
            Password::sendResetLink(['email' => $request->email()]);
        } catch (TransportExceptionInterface $exception) {
            report($exception);
        }

        return response()->noContent();
    }

    public function resetPassword(ResetPasswordRequest $request, ResetAccountPassword $reset): Response
    {
        $reset->handle($request->validated());

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
