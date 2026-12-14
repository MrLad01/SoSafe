<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Jobs\ImportExcelFile;
use App\Models\NewBiodata;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

use App\Support\Audit;

class ExcelController extends Controller
{
    public function import(Request $request)
    {
        $request->validate([
            'raw_data' => 'required|file|mimes:xlsx,xls,csv|max:1048576'
        ]);

        // Generate a unique import ID so the client can poll progress
        $importId = (string) Str::uuid();

        // $path = $request->file('raw_data')->store('temp');
        $path = $request->file('raw_data')->storeAs(
            'temp',
            $importId . '_' . $request->file('raw_data')->getClientOriginalName()
        );

        // Initialise progress in cache before dispatching so the first poll
        // never returns 404
        Cache::put("import:{$importId}", [
            'status'    => 'queued',
            'total'     => 0,
            'processed' => 0,
            'chunks'    => 0,
            'done'      => 0,
            'errors'    => [],
            'started_at' => now()->toDateTimeString(),
            'finished_at' => null,
        ], now()->addHours(2));

        // FIX #3  — truncate happens inside the job, just before inserts start,
        //           so it targets the correct model (NewBiodata) at the right time.
        // FIX #4  — pass a plain string, not a Carbon instance, to avoid
        //           serialising a Carbon object into every job payload.
        ImportExcelFile::dispatch($path, now()->toDateTimeString(), $importId)
            ->onQueue('imports'); // FIX #6 — dedicated queue

        Audit::log('import.start', 'success', null, ['file' => $request->file('file')?->getClientOriginalName()]);

        return response()->json([
            'message'   => 'File received. Processing has started in the background.',
            'import_id' => $importId,
        ]);
    }

    /**
     * SSE endpoint — the browser calls this once and receives a stream of
     * progress events until the import finishes or the connection drops.
     *
     * GET /import/progress/{importId}
     */
    public function progress(string $importId)
    {
        if (!Cache::has("import:{$importId}")) {
            return response()->json(['error' => 'Import not found'], 404);
        }

        return response()->stream(function () use ($importId) {
            $lastProcessed = -1;

            while (true) {
                $data = Cache::get("import:{$importId}");

                if (!$data) {
                    $this->sendSseEvent('error', ['message' => 'Import data expired']);
                    break;
                }

                // Only send if there's actual progress change
                if ($data['processed'] !== $lastProcessed || in_array($data['status'], ['completed', 'failed'])) {
                    $this->sendSseEvent('progress', $data);
                    $lastProcessed = $data['processed'];
                }

                if (in_array($data['status'], ['completed', 'failed'])) {
                    break;
                }

                ob_flush();
                flush();

                usleep(400_000); // 400ms — much more responsive than 2 seconds
            }
        }, 200, [
            'Content-Type'      => 'text/event-stream',
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
        ]);
    }

    private function sendSseEvent(string $event, array $data): void
    {
        echo "event: {$event}\n";
        echo 'data: ' . json_encode($data) . "\n\n";
    }

    public function status(string $importId)
    {
        $data = Cache::get("import:{$importId}");

        if (!$data) {
            return response()->json(['error' => 'Import not found'], 404);
        }

        return response()->json([
            'status'      => $data['status']      ?? 'queued',
            'total'       => $data['total']        ?? 0,
            'processed'   => $data['processed']    ?? 0,
            'chunks'      => $data['chunks']       ?? 0,
            'done'        => $data['done']         ?? 0,
            'errors'      => $data['errors']       ?? [],
            'started_at'  => $data['started_at']   ?? null,
            'finished_at' => $data['finished_at']  ?? null,
        ]);
    }

}