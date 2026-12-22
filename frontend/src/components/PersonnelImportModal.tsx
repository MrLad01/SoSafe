import React, { useState } from 'react';
import axios from 'axios';
import { Loader2 } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { apiError } from '../utils/apiError';

const badge: Record<string, string> = {
  new: 'bg-emerald-100 text-emerald-700',
  exists: 'bg-gray-100 text-gray-600',
  review: 'bg-amber-100 text-amber-700',
  invalid: 'bg-red-100 text-red-700',
};

const PersonnelImportModal: React.FC<{ onClose: () => void; onDone: () => void }> = ({ onClose, onDone }) => {
  const { token } = useAuth();
  const [file, setFile] = useState<File | null>(null);
  const [withReview, setWithReview] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [res, setRes] = useState<any>(null);
  const [show, setShow] = useState<'all' | 'new' | 'exists' | 'review' | 'invalid'>('all');
  const [picked, setPicked] = useState<Set<number>>(new Set());

  const run = async (dry: boolean) => {
    if (!file) return;
    setBusy(true); setError('');
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('dry_run', dry ? '1' : '0');
      fd.append('with_review', withReview ? '1' : '0');
      picked.forEach(r => fd.append('add_rows[]', String(r)));
      const { data } = await axios.post('https://sosafe.onrender.com/api/personnel/bulk-import', fd,
        { headers: { Authorization: `Bearer ${token}` }, timeout: 300000 });
      setRes(data);
      if (!dry) onDone();
    } catch (e) { setError(apiError(e)); }
    finally { setBusy(false); }
  };

  const s = res?.summary;
  const toAdd = s ? s.new + (withReview ? s.review : picked.size) : 0;
  const rows = (res?.rows ?? []).filter((r: any) => show === 'all' || r.status === show);

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" onClick={() => !busy && onClose()}>
      <div className="w-full max-w-5xl max-h-[90vh] overflow-auto rounded-lg bg-white p-6" onClick={e => e.stopPropagation()}>
        <h2 className="text-lg font-bold mb-1">Bulk upload personnel</h2>
        <p className="text-xs text-gray-500 mb-4">
          Every row is checked against the database and the rest of the file. Only people who are not found are added.
        </p>

        <div className="flex flex-wrap items-center gap-3 mb-4">
          <input type="file" accept=".xlsx,.xls,.csv" onChange={e => { setFile(e.target.files?.[0] ?? null); setRes(null); setPicked(new Set()); }} />
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={withReview} onChange={e => { setWithReview(e.target.checked); }} />
            Also add possible duplicates (name-only matches)
          </label>
          <button onClick={() => run(true)} disabled={!file || busy}
                  className="px-4 py-2 text-sm border border-gray-300 rounded-lg disabled:opacity-50">
            {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : 'Preview'}
          </button>
        </div>

        {error && <div className="mb-3 text-sm text-red-600">{error}</div>}

        {s && (
          <>
            <div className="flex flex-wrap gap-2 mb-3 text-xs">
              {(['all', 'new', 'exists', 'review', 'invalid'] as const).map(k => (
                <button key={k} onClick={() => setShow(k)}
                        className={`px-3 py-1 rounded-full border ${show === k ? 'border-[#006838] bg-green-50' : 'border-gray-200'}`}>
                  {k === 'all' ? `All rows ${s.rows}` : `${k === 'new' ? 'New' : k === 'exists' ? 'Already exist' : k === 'review' ? 'Need review' : 'Invalid'} ${s[k]}`}
                </button>
              ))}
            </div>

            {res.created > 0 && (
              <div className="mb-3 p-3 rounded-lg bg-green-50 text-sm text-green-800">
                Added {res.created} new people. Skipped the rest.
              </div>
            )}

            <div className="border border-gray-200 rounded-lg overflow-auto max-h-[45vh]">
              <table className="w-full text-xs">
                <thead className="sticky top-0 bg-gray-50 text-left text-gray-500">
                  <tr><th className="p-2">Row</th><th className="p-2">Name</th><th className="p-2">Department</th>
                      <th className="p-2">Result</th><th className="p-2">Why</th><th className="p-2">Matches</th><th className="p-2">Add?</th></tr>
                </thead>
                <tbody>
                  {rows.map((r: any) => (
                    <tr key={r.row} className="border-t border-gray-100">
                      <td className="p-2">{r.row}</td>
                      <td className="p-2 font-medium">{r.name}</td>
                      <td className="p-2 text-gray-500">{r.dept ?? '—'}</td>
                      <td className="p-2"><span className={`px-2 py-0.5 rounded-full ${badge[r.status]}`}>{r.status}</span></td>
                      <td className="p-2">{r.reason}</td>
                      <td className="p-2 text-gray-500">{r.matched ?? '—'}</td>
                      <td className="p-2">
                        {r.status === 'review' && !withReview && (
                            <input type="checkbox" checked={picked.has(r.row)}
                                onChange={() => setPicked(p => { const n = new Set(p); n.has(r.row) ? n.delete(r.row) : n.add(r.row); return n; })} />
                        )}
                        </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {res.truncated && <p className="text-xs text-gray-400 mt-1">Only the first 3,000 rows are listed; the counts above cover the whole file.</p>}
          </>
        )}

        <div className="flex justify-end gap-2 mt-4">
          <button onClick={onClose} disabled={busy} className="px-4 py-2 text-sm border border-gray-300 rounded-lg">Close</button>
          {s && res.dry_run && toAdd > 0 && (
            <button onClick={() => run(false)} disabled={busy}
                    className="px-4 py-2 text-sm font-semibold text-white bg-[#006838] rounded-lg disabled:opacity-50">
              Add {toAdd} new {toAdd === 1 ? 'person' : 'people'}
            </button>
          )}
        </div>
      </div>
    </div>
  );
};

export default PersonnelImportModal;