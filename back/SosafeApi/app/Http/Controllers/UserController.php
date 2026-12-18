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
use App\Models\AuditLog;
use App\Support\Audit;


class UserController extends Controller
{
    public function ResetAllLoginAttempt(){
        $users = UserAdmin::query();
        
        $users->update([
            'login_attempt' => 0
        ]);

        Audit::log('admin.reset_all_logins');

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

        Audit::log('admin.reset_login', 'success', UserAdmin::find($request->id));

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
        $u = UserAdmin::find($request->id);

        $user = UserAdmin::whereId($request->id)->delete();

        Audit::log('admin.delete', 'success', $u, ['email' => $u?->email, 'role' => $u?->role]);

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

        Audit::log('admin.create', 'success', $admin, ['role' => $request->role, 'scope' => $admin->area, 'fno' => $person->fno]);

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

        $before = UserAdmin::find($request->id)?->only(['email','role','area']);

        UserAdmin::whereId($request->id)->update([
            'name'  => trim("{$person->fname} {$person->sname}"),
            'email' => $request->email,
            'role'  => $request->role,
            'fno'   => $person->fno,
        ] + $this->scopeFields($request));

        Audit::log('admin.update', 'success', UserAdmin::find($request->id), ['from' => $before, 'to' => ['email' => $request->email, 'role' => $request->role, 'scope' => $this->scopeFields($request)['area']]]);

        return response()->json(['message' => 'Admin updated successfully']);
    }

    public function auditLogs(Request $request)
    {
        if (auth()->guard('admin')->user()?->role !== 'superadmin') {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $logs = AuditLog::query()
            ->when($request->action, fn ($q, $v) => $q->where('action', 'like', $v . '%'))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->from,   fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($request->to,     fn ($q, $v) => $q->where('created_at', '<', \Carbon\Carbon::parse($v)->addDay()))
            ->when($request->input('user'), fn ($q, $v) => $q->where('user_email', $v))
            ->when($request->input('person'), fn ($q, $v) => $q->where('target_label', 'ilike', "%{$v}%"))
            ->when($request->input('person_id'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->where(fn ($t) => $t->where('target_type', 'person')->where('target_id', (string) $v))
                ->orWhereJsonContains('details->ids', (int) $v)))
            ->when($request->search, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('user_name', 'ilike', "%{$v}%")
                ->orWhere('user_email', 'ilike', "%{$v}%")
                ->orWhere('target_label', 'ilike', "%{$v}%")
                ->orWhere('action', 'ilike', "%{$v}%")))
            ->orderByDesc('id')
            ->paginate(50);

        return response()->json([
            'data' => $logs->items(),
            'meta' => ['current_page' => $logs->currentPage(), 'last_page' => $logs->lastPage(), 'total' => $logs->total()],
        ]);
    }

    public function auditActors()
    {
        if (auth()->guard('admin')->user()?->role !== 'superadmin') {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        return response()->json(
            AuditLog::query()->whereNotNull('user_email')
                ->select('user_email', 'user_name', 'user_role')->distinct()->orderBy('user_name')->get()
        );
    }

}
