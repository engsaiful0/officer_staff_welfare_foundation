<?php

namespace App\Http\Controllers\authentications;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginBasic extends Controller
{
    public function index()
    {
        $pageConfigs = ['myLayout' => 'blank'];
        return view('content.authentications.auth-login-basic', ['pageConfigs' => $pageConfigs]);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email-username' => 'required|string',
            'password' => 'required|string',
        ]);

        $loginInput = $request->input('email-username');
        $password = $request->input('password');
        $throttleKey = 'login|'.Str::lower($loginInput).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ], 429);
        }

        // Accounts have no username column; email is the only login name
        if (Auth::attempt(['email' => $loginInput, 'password' => $password])) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            return response()->json([
                'status' => 'success',
                'message' => 'Login successful.',
                'redirect_url' =>route('dashboard-analytics') // or route('dashboard') if you have a dashboard route
                
            ]);
        }

        RateLimiter::hit($throttleKey, 60);

        return response()->json(['status' => 'error', 'message' => 'Invalid credentials.'], 401);
    }
    
    public function logout(Request $request)
    {
        Auth::logout();
        
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        
        return redirect()->route('auth-login-basic');
    }
}
