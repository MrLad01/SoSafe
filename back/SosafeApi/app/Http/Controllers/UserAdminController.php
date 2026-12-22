<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\UserAdmin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;
use App\Support\Audit;

class UserAdminController extends Controller
{
   
    // User registration
    // public function register(Request $request)
    // {
    //     $validator = Validator::make($request->all(), [
    //         'name' => 'required|string|max:255',
    //         'email' => 'required|string|email|max:255|unique:user_admins',
    //         'password' => 'required|string|min:6|confirmed',
    //     ]);

    //     if($validator->fails()){
    //         return response()->json($validator->errors()->toJson(), 400);
    //     }

    //     $user = UserAdmin::create([
    //         'name' => $request->get('name'),
    //         'email' => $request->get('email'),
    //         'password' => Hash::make($request->get('password')),
    //     ]);

    //     $token = JWTAuth::fromUser($user);

    //     return response()->json(compact('user','token'), 201);
    // }

    // User login
    // public function login(Request $request)
    // {
    //     $credentials = $request->only('email', 'password');

    //     try {
    //         // if (! $token = auth()->guard('admin')->attempt($credentials)) {
    //         if (!auth()->guard('admin')->attempt($credentials)) {
    //             // auditTrail('login','invalid credential');
    //             // $user = UserAdmin::where('email', $request->email)->first();
    //             // $user->invalid_login_attempts +=1;
    //             // $user->save();
    //             // return response()->json(['error' => 'Invalid credentials'], 401);
    //             $user = UserAdmin::where('email', $request->email)->first();
    //             if ($user) {
    //                 $user->invalid_login_attempts += 1;
    //                 $user->save();
    //             }
    //             Audit::log('auth.login_failed', 'failed', null, ['email' => $request->email]);
    //             return response()->json(['error' => 'Invalid credentials'], 401);
    //         }

    //         // Get the authenticated user.
    //         $user = auth()->guard('admin')->user();
    //         $user->login_attempt +=1;
    //         $user->save();
    //         // (optional) Attach the role to the token.

    //         $user->forceFill(['last_seen' => now()])->save();
         
    //         // $token = JWTAuth::claims(['role' => $user->role])->fromUser($user);
    //         $token = JWTAuth::claims([
    //             'role'  => $user->role,
    //             'guard' => 'admin',
    //         ])->fromUser($user);
    //         // auditTrail('login','success');
    //         Audit::log('auth.login', 'success', null, [], $user);
    //         return response()->json(compact('token','user'));
    //     } catch (JWTException $e) {
    //         return response()->json(['error' => 'Could not create token'], 500);
    //     }
    // }

    // User login: form number + email (username) + password
    public function login(Request $request)
    {
        $request->validate([
            'fno'      => 'required|string',
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $fno = strtoupper(preg_replace('/\s+/', '', (string) $request->fno));

        try {
            $passwordOk = (bool) auth()->guard('admin')->attempt($request->only('email', 'password'));

            $user = $passwordOk
                ? auth()->guard('admin')->user()
                : UserAdmin::where('email', $request->email)->first();

            $fnoOk = $user && $user->fno
                && strtoupper(preg_replace('/\s+/', '', $user->fno)) === $fno;

            if (!$passwordOk || !$fnoOk) {
                if ($user) {
                    $user->invalid_login_attempts += 1;
                    $user->save();
                }
                Audit::log('auth.login_failed', 'failed', null, ['email' => $request->email, 'fno' => $fno]);
                return response()->json(['error' => 'Invalid form number, email or password'], 401);
            }

            $user->login_attempt += 1;
            $user->invalid_login_attempts = 0;
            $user->forceFill(['last_seen' => now()])->save();

            $token = JWTAuth::claims([
                'role'  => $user->role,
                'guard' => 'admin',
            ])->fromUser($user);

            Audit::log('auth.login', 'success', null, [], $user);
            return response()->json(compact('token', 'user'));
        } catch (JWTException $e) {
            report($e);
            return response()->json(['error' => 'Could not create token'], 500);
        }
    }

    // Get authenticated user
    public function getUser(Request $request)
    {
        try {
            if (! $user = JWTAuth::parseToken()->authenticate()) {
                return response()->json(['error' => 'User not found'], 404);
            }
        } catch (JWTException $e) {
            return response()->json(['error' => 'Invalid token'], 400);
        }

        // return response()->json(compact('user'));
        // return response()->json(JWTAuth::user()->email);
        return response()->json($request->user());
    }

    // User logout
    public function logout()
    {
        Audit::log('auth.logout', 'success'); 
        JWTAuth::invalidate(JWTAuth::getToken());
        return response()->json(['message' => 'Successfully logged out']);
    }
    public function imageUpload(Request $request){
        $file = $request->file('image');
        // Validate file
        $validator = Validator::make($request->all(), [
            
            'image' => 'required|file|mimes:jpg,png'
        ]);
        if($validator->fails()){
            return response()->json($validator->errors(), 400);
        }
        // return 'hi';
        $extension = $file->getClientOriginalExtension();
        $fileName = str_replace('.'.$extension, '', $file->getClientOriginalName()); //file name without extenstion
        $fileName .= '_' . md5(time()) . '.' . $extension; // a unique file name

        $path = $file->store('images');
        // $path = $disk->putFileAs('videos', $file, $fileName);
            return [
            'path' => asset('storage/' . $path),
            'filename' => $fileName
        ];
    
    }
}


