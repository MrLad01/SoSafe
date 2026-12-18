<?php
namespace App\Support;

use App\Models\{AuditLog, NewBiodata, UserAdmin, Zone, Area, Division};
use Illuminate\Database\Eloquent\Model;

class Audit
{
    public static function log(string $action, string $status = 'success', ?Model $target = null, array $details = [], $actor = null): void
    {
        try {
            // $u   = $actor ?? auth()->guard('admin')->user();
            $u   = $actor ?? auth()->guard('admin')->user() ?? auth()->user();
            $req = request();
            [$type, $id, $label] = self::describe($target);

            AuditLog::create([
                'user_id'      => $u?->id,
                'user_email'   => $u?->email,
                'user_name'    => $u?->name,
                'user_role'    => $u?->role,
                'user_scope'   => $u?->area,
                'action'       => $action,
                'status'       => $status,
                'target_type'  => $type,
                'target_id'    => $id,
                'target_label' => $label,
                'details'      => $details ?: null,
                // 'ip'           => $req?->ip(),
                'ip'           => getRealIP(),
                'ip_chain'     => substr((string) $req?->header('X-Forwarded-For'), 0, 255) ?: null,
                'user_agent'   => substr((string) $req?->userAgent(), 0, 255),
            ]);
        } catch (\Throwable $e) {
            report($e);   // auditing must never break the request
        }
    }

    private static function describe(?Model $m): array
    {
        if (!$m) return [null, null, null];
        if ($m instanceof NewBiodata) return ['person', (string) $m->id, trim("{$m->fno} · {$m->fname} {$m->sname}")];
        if ($m instanceof UserAdmin)  return ['admin', (string) $m->id, "{$m->name} <{$m->email}>"];
        return [class_basename($m), (string) $m->getKey(), null];
    }

    /** What would change if the model were saved now: ['field' => ['from' => .., 'to' => ..]] */
    public static function changes(Model $m): array
    {
        $norm = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        $out = [];
        foreach ($m->getDirty() as $field => $new) {
            $out[$field] = ['from' => $norm($m->getOriginal($field)), 'to' => $norm($new)];
        }
        return $out;
    }

    /** Replace zone/area/city ids with their names so the log reads naturally. */
    public static function nameLocations(array $changes): array
    {
        foreach (['zone' => Zone::class, 'area' => Area::class, 'city' => Division::class] as $field => $class) {
            foreach (['from', 'to'] as $side) {
                $v = $changes[$field][$side] ?? null;
                if ($v) $changes[$field][$side] = $class::find($v)?->name ?? $v;
            }
        }
        return $changes;
    }
}