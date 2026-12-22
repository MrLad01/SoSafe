<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Rap2hpoutre\FastExcel\FastExcel;

class AuditExportController extends Controller
{
    /** How much is in the log right now (used to fix the cut-off before exporting). */
    public function summary()
    {
        $s = DB::table('audit_logs')
            ->selectRaw('count(*) as count, max(id) as max_id, min(created_at) as oldest, max(created_at) as newest')
            ->first();

        return response()->json([
            'count'  => (int) $s->count,
            'max_id' => (int) $s->max_id,
            'oldest' => $s->oldest,
            'newest' => $s->newest,
        ]);
    }

    /** Excel of every event up to (and including) up_to_id. */
    public function export(Request $request)
    {
        $max   = (int) $request->validate(['up_to_id' => 'required|integer|min:1'])['up_to_id'];
        $count = DB::table('audit_logs')->where('id', '<=', $max)->count();
        $tz    = config('app.timezone');

        $rows = function () use ($max, $tz) {
            foreach (DB::table('audit_logs')->where('id', '<=', $max)->orderBy('id')->cursor() as $r) {
                $details = is_string($r->details) ? $r->details : json_encode($r->details);
                yield [
                    'ID'           => $r->id,
                    'When (Lagos)' => Carbon::parse($r->created_at, $tz)->setTimezone('Africa/Lagos')->format('Y-m-d H:i:s'),
                    'Admin'        => $r->user_name,
                    'Email'        => $r->user_email,
                    'Role'         => $r->user_role,
                    'Scope'        => $r->user_scope,
                    'Action'       => $r->action,
                    'Result'       => $r->status,
                    'Target'       => $r->target_label,
                    'Target ID'    => $r->target_id,
                    'IP'           => $r->ip,
                    'IP chain'     => $r->ip_chain,
                    'Browser'      => $r->user_agent,
                    'Details'      => mb_substr((string) $details, 0, 32000),   // Excel cell limit
                ];
            }
        };

        Audit::log('audit.export', 'success', null, ['up_to_id' => $max, 'rows' => $count]);

        return (new FastExcel($rows()))->download('audit_log_' . now('Africa/Lagos')->format('Y-m-d_His') . '.xlsx');
    }

    /** Delete exactly the rows that were exported. Call this only after the download. */
    public function purge(Request $request)
    {
        $data = $request->validate([
            'up_to_id'       => 'required|integer|min:1',
            'expected_count' => 'required|integer|min:1',
        ]);

        $q     = DB::table('audit_logs')->where('id', '<=', $data['up_to_id']);
        $count = (clone $q)->count();

        // rows are never edited, so a different count means a purge already ran
        if ($count !== (int) $data['expected_count']) {
            return response()->json(['message' => 'The log changed since the export. Nothing was deleted - export again.'], 409);
        }

        $range = (clone $q)->selectRaw('min(created_at) as first, max(created_at) as last')->first();

        $q->delete();

        Audit::log('audit.purge', 'success', null, [
            'deleted'  => $count,
            'up_to_id' => (int) $data['up_to_id'],
            'from'     => $range->first,
            'to'       => $range->last,
            'exported' => true,
        ]);

        return response()->json(['deleted' => $count]);
    }
}