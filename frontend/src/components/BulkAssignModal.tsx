import React, { useState } from 'react';
import axios from 'axios';
import { useAuth } from '../context/AuthContext';
import { apiError } from '../utils/apiError';

const API = 'https://sosafe.onrender.com/api';

interface Plan { row: number; label: string; email: string; fno: string; person: string; role: string; scope: string; action: 'create' | 'reassign' | 'update_scope'; previous_fno?: string | null; }
interface Result {
  dry_run: boolean; created: number; plan: Plan[]; not_done: number;
  warnings: string[]; warnings_total: number; unchanged?: number;
  passwords: {fno: string; email: string; password: string }[];
}

const BulkAssignModal: React.FC<{ onClose: () => void; onDone: () => void }> = ({ onClose, onDone }) => {
  const { token } = useAuth();
  const [file, setFile] = useState<File | null>(null);
  const [generate, setGenerate] = useState(true);
  const [result, setResult] = useState<Result | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const send = async (dry: boolean) => {
    if (!file) return;
    setBusy(true); setError('');
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('dry_run', dry ? '1' : '0');
      fd.append('generate_passwords', generate ? '1' : '0');
      const r = await axios.post<Result>(`${API}/assign/bulk`, fd, { headers: { Authorization: `Bearer ${token}` } });
      setResult(r.data);
      if (!dry) onDone();
    } catch (e) { setError(apiError(e)); }
    finally { setBusy(false); }
  };

  const downloadPasswords = () => {
    const lines = ['fno,email,password', ...(result?.passwords ?? []).map(p => `${p.fno}, ${p.email},${p.password}`)];
    const url = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv' }));
    const a = document.createElement('a');
    a.href = url; a.download = 'new_admin_passwords.csv'; a.click();
    URL.revokeObjectURL(url);
  };

  const applied = !!result && !result.dry_run;

  const count = (a: string) => result?.plan.filter(p => p.action === a).length ?? 0;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <div className="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-lg bg-white p-6" onClick={e => e.stopPropagation()}>
        <h2 className="text-xl font-bold mb-1">Create admins from Excel</h2>
        <p className="text-xs text-gray-500 mb-4">
          Columns: B area · C email · D password · E form number · F status. Only rows marked “done” are created.
        </p>

        <input type="file" accept=".xlsx,.xls,.csv" className="mb-3 block w-full text-sm"
               onChange={e => { setFile(e.target.files?.[0] ?? null); setResult(null); setError(''); }} />

        <label className="mb-4 flex items-start gap-2 text-sm">
          <input type="checkbox" className="mt-1" checked={generate} onChange={e => { setGenerate(e.target.checked); setResult(null); }} />
          <span>Ignore the passwords in the sheet and generate a random one for each account (you get a one-time CSV)</span>
        </label>

        {error && <div className="mb-3 rounded border border-red-300 bg-red-50 p-3 text-sm text-red-700">{error}</div>}

        {result && (
          <div className="space-y-3 text-sm">
            <div className="rounded border border-green-200 bg-green-50 p-3">
              {/* <p className="font-semibold">{applied ? `${result.created} accounts created` : `Preview: ${result.plan.length} accounts will be created`}</p>
              <p className="text-gray-600">{result.not_done} rows not marked “done” were ignored</p> */}
                <p className="font-semibold">
                    {applied ? 'Applied' : 'Preview'}: {count('create')} new · {count('reassign')} reassigned · {count('update_scope')} scope changes
                </p>
                <p className="text-gray-600">
                    {result.unchanged ?? 0} unchanged · {result.not_done} rows not marked “done” were ignored
                </p>
            </div>

            {result.plan.length > 0 && (
              <div className="max-h-56 overflow-auto rounded border border-gray-200">
                <table className="w-full text-xs">
                  <thead className="bg-gray-50 text-left text-gray-500">
                    <tr><th className="p-2">Row</th><th className="p-2">Sheet name</th><th className="p-2">Email</th><th className="p-2">Form no</th><th className="p-2">Person</th><th className="p-2">Role</th><th className="p-2">Responsible for</th><th className="p-2">Action</th></tr>
                  </thead>
                  <tbody>
                    {result.plan.map(p => (
                    //   <tr key={p.email} className="border-t">
                    //     <td className="p-2">{p.row}</td><td className="p-2">{p.label}</td><td className="p-2">{p.email}</td>
                    //     <td className="p-2">{p.role === 'area_admin' ? 'Area admin' : 'Zonal admin'}</td><td className="p-2">{p.scope}</td>
                    //   </tr>
                        <tr key={p.email} className="border-t">
                            <td className="p-2">{p.row}</td>
                            <td className="p-2">{p.label}</td>
                            <td className="p-2">{p.email}</td>
                            <td className="p-2 font-mono">{p.fno}</td>
                            <td className="p-2">{p.person}</td>
                            <td className="p-2">{p.role === 'area_admin' ? 'Area admin' : 'Zonal admin'}</td>
                            <td className="p-2">{p.scope}</td>
                            <td className="p-2">
                                {p.action === 'create' ? 'New'
                                    : p.action === 'reassign' ? `Reassign (was ${p.previous_fno ?? '—'})`
                                    : 'Scope change'}
                            </td>
                        </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            {result.warnings_total > 0 && (
              <div className="rounded border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                <p className="mb-1 font-semibold">{result.warnings_total} rows skipped</p>
                <ul className="max-h-32 list-disc overflow-y-auto pl-4">{result.warnings.map((w, i) => <li key={i}>{w}</li>)}</ul>
              </div>
            )}

            {applied && result.passwords.length > 0 && (
              <div className="rounded border border-blue-200 bg-blue-50 p-3">
                <p className="mb-2 text-xs text-blue-800">These passwords are shown only once. Download them now.</p>
                <button onClick={downloadPasswords} className="rounded bg-blue-600 px-3 py-1.5 text-white">Download passwords (CSV)</button>
              </div>
            )}
          </div>
        )}

        <div className="mt-5 flex justify-end gap-2">
          <button onClick={onClose} className="rounded-lg border border-gray-300 px-4 py-2 text-sm">{applied ? 'Close' : 'Cancel'}</button>
          {!applied && (
            <>
              <button onClick={() => send(true)} disabled={!file || busy}
                      className="rounded-lg border border-green-700 px-4 py-2 text-sm font-semibold text-green-700 disabled:opacity-50">Preview</button>
              <button onClick={() => send(false)} disabled={!result || result.plan.length === 0 || busy}
                      className="rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Create accounts</button>
            </>
          )}
        </div>
      </div>
    </div>
  );
};

export default BulkAssignModal;