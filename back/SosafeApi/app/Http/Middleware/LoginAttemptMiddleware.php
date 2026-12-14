<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use App\Models\UserAdmin;

class LoginAttemptMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // $email = $request->email;
        // $user = UserAdmin::where('email',$email)->firstOrFail();
        $user = UserAdmin::where('email', $request->email)->first();

        // Unknown email: let the controller return its normal 401
        if (!$user) {
            return $next($request);
        }

        // New day (Lagos time) = counters start from zero again
        $today = Carbon::now('Africa/Lagos')->toDateString();
        if ($user->login_attempt_date !== $today) {
            $user->forceFill([
                'login_attempt'          => 0,
                'invalid_login_attempts' => 0,
                'login_attempt_date'     => $today,
            ])->save();
        }
        if($user->login_attempt >=5  ){
            auditTrail('login attempt exceeded','failed',$user->name);
            return response()->json('Access Denied, Maximum Number of login reached',403);
        }
        if($user->invalid_login_attempts >=3  ){
            auditTrail('invalid login attempt exceeded','failed',$user->name);
            return response()->json('Access Denied, Maximum Number of incorrect login attempts reached',403);
        }
        if ($user->role =='divisional_command' || $user->role =='zonal_command') {
            $expireTime = Carbon::now()->addSeconds(30);
            Cache::put('user-is-online' . $user->id, true,$expireTime);
            UserAdmin::where('id',$user->id)->update(['last_seen' => Carbon::now()]);
         }
        return $next($request);
    }
}
