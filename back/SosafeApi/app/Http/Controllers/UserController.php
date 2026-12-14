<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\{Zone, Area, Division};
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\UserAdmin;
use App\Models\AuditTrail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use App\Models\NewBiodata;

class UserController extends Controller
{
    public function ResetAllLoginAttempt(){
        $users = UserAdmin::query();
        
        $users->update([
            'login_attempt' => 0
        ]);

        return response()->json('Login Attempt reset successful');
    }
    
    public function ResetLoginAttempt(Request $request){
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
        ]);
        if($validator->fails()){
            return response()->json($validator->errors()->toJson(), 400);
        }
        $user = UserAdmin::whereId($request->id)->update([
            'login_attempt' => 0,
            'invalid_login_attempts' => 0
        ]);

        return response()->json('Login Attempt reset successful for this user');
    }

    public function addAdmin(Request $request){
        
        
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'role' => 'required|string|max:255',
            'area' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:user_admins',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if($validator->fails()){
            return response()->json($validator->errors(), 400);
        }
        $user = UserAdmin::create([
            'name' => $request->get('name'),
            'email' => $request->get('email'),
            'role' => $request->get('role'),
            'area' => $request->get('area'),
            'password' => Hash::make($request->get('password')),
        ]);

        
        return response()->json('Record created successfully', 201);

    }

    public function getAdmins(){
        $admins = UserAdmin::all();
        // $status= $admins->UserOnline();
        return response()->json($admins, 200,);
    }

    public function editAdmin(Request $request){
        // $data = $this->validate($request);
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
            'name' => 'required|string|max:255',
            'role' => 'required|string|max:255',
            'area' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('user_admins')->ignore($request->id)],
            // 'email' => 'required|string|email|max:255'|Rule::unique('user_admins')->ignore($request->id),
        ]);

        if($validator->fails()){
            return response()->json($validator->errors()->toJson(), 400);
        }
        $user = UserAdmin::whereId($request->id)->update([
            'name' => $request->get('name'),
            'email' => $request->get('email'),
            'role' => $request->get('role'),
            'area' => $request->get('area'),
        ]);


        return response()->json('Record updated successfully', 200);

    }

    public function deleteAdmin(Request $request){
        // $data = $this->validate($request);

        $user = UserAdmin::whereId($request->id)->delete();

        return response()->json('Record deleted successfully', 200);

    }

    public function auditTrail(){
        $trails = AuditTrail::all();
        // $status= $admins->UserOnline();
        return response()->json($trails, 200,);

    }

    public function getAllRecords()
    {
        $biodata = NewBiodata::all();
        return response()->json([
            'data' => $biodata,
            'total' => $biodata->count()
        ]);
    }

    private const SCOPE_COLUMN = ['zonal_admin' => 'zone_id', 'area_admin' => 'area_id'];

    private function personnelRules(?int $ignoreId = null): array
    {
        return [
            'fno'     => ['required', 'string', 'exists:new_biodatas,fno', Rule::unique('user_admins', 'fno')->ignore($ignoreId)],
            'role'    => ['required', Rule::in(array_keys(self::SCOPE_COLUMN))],
            'zone_id' => 'required_if:role,zonal_admin|nullable|integer|exists:zones,id',
            'area_id' => 'required_if:role,area_admin|nullable|integer|exists:areas,id',
            'email'   => ['required', 'email', 'max:255', Rule::unique('user_admins')->ignore($ignoreId)],
        ];
    }

    private function scopeFields(Request $r): array
    {
        $col   = self::SCOPE_COLUMN[$r->role];
        $label = $col === 'zone_id' ? Zone::find($r->zone_id)?->name : Area::find($r->area_id)?->name;

        return [
            'zone_id' => null,
            'area_id' => null,
            $col      => (int) $r->input($col),
            'area'    => $label,   // keeps the old text column filled
        ];
    }

    public function assignPersonnel(Request $request)
    {
        $v = Validator::make($request->all(), $this->personnelRules() + [
            'password' => 'required|string|min:8|confirmed',
        ]);
        if ($v->fails()) {
            return response()->json(['message' => $v->errors()->first(), 'errors' => $v->errors()], 422);
        }

        $person = NewBiodata::where('fno', $request->fno)->firstOrFail();

        $admin = UserAdmin::create([
            'name'     => trim("{$person->fname} {$person->sname}"),
            'email'    => $request->email,
            'role'     => $request->role,
            'fno'      => $person->fno,
            'password' => Hash::make($request->password),
        ] + $this->scopeFields($request));

        return response()->json(['message' => 'Admin assigned successfully', 'id' => $admin->id], 201);
    }

    public function updatePersonnel(Request $request)
    {
        $v = Validator::make($request->all(), $this->personnelRules((int) $request->id) + [
            'id' => 'required|integer|exists:user_admins,id',
        ]);
        if ($v->fails()) {
            return response()->json(['message' => $v->errors()->first(), 'errors' => $v->errors()], 422);
        }

        $person = NewBiodata::where('fno', $request->fno)->firstOrFail();

        UserAdmin::whereId($request->id)->update([
            'name'  => trim("{$person->fname} {$person->sname}"),
            'email' => $request->email,
            'role'  => $request->role,
            'fno'   => $person->fno,
        ] + $this->scopeFields($request));

        return response()->json(['message' => 'Admin updated successfully']);
    }

}
