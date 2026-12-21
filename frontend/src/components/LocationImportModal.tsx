import React, { useState } from 'react';
import axios from 'axios';
import { useAuth } from '../context/AuthContext';
import { apiError } from '../utils/apiError';

const BASE = 'https://sosafe.onrender.com/api';

interface Result {
  dry_run: boolean;
  rows: number;
  created: { zones: number; areas: number; divisions: number };
  renamed: { type: string; id: number; from: string; to: string }[];
  renamed_total: number;
  warnings: string[];
  warnings_total: number;
}

const LocationImportModal: React.FC<{ onClose: () => void; onDone: () => void }> = ({ onClose, onDone }) => {
  const { token } = useAuth();
  const [file, setFile] = useState<File | null>(null);
  const [result, setResult] = useState<Result | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [restore, setRestore] = useState(false);

  const send = async (dry: boolean) => {
    if (!file) return;
    setBusy(true); setError('');
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('dry_run', dry ? '1' : '0');
      fd.append('restore_ids', restore ? '1' : '0');
      const r = await axios.post<Result>(`${BASE}/locations/import`, fd, {
        headers: { Authorization: `Bearer ${token}` },
      });
      setResult(r.data);
      if (!dry) onDone();
    } catch (e) {
      setError(apiError(e));
    } finally {
      setBusy(false);
    }
  };

  const created = result ? result.created.zones + result.created.areas + result.created.divisions : 0;
  const nothingToDo = !!result && created === 0 && result.renamed_total === 0;
  const applied = !!result && !result.dry_run;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onClick={onClose}>
      <div className="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl bg-white shadow-2xl" onClick={e => e.stopPropagation()}>
        <div className="bg-gradient-to-r from-[#004d28] to-[#006838] px-6 py-4 text-white">
          <h3 className="font-bold">Import zones, areas &amp; divisions</h3>
          <p className="text-xs text-white/70 mt-0.5">
            Use the file from “Export to Excel”. Keep the ID columns to rename; leave them empty to add new ones.
          </p>
        </div>

        <div className="space-y-4 px-6 py-5 text-sm">
          <input
            type="file"
            accept=".xlsx,.xls,.csv"
            onChange={e => { setFile(e.target.files?.[0] ?? null); setResult(null); setError(''); }}
            className="block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-green-50 file:px-3 file:py-2 file:text-[#006838]"
          />

          <label className="flex items-center gap-2 text-xs text-gray-600">
            <input type="checkbox" checked={restore} onChange={e => { setRestore(e.target.checked); setResult(null); }} />
            Restore mode: keep the IDs from the file (only for empty tables)
          </label>

          {error && <div className="rounded-lg border border-red-200 bg-red-50 p-3 text-red-700">{error}</div>}

          {result && (
            <div className="space-y-3">
              <div className="rounded-lg border border-green-200 bg-green-50 p-3 text-green-900">
                <p className="font-semibold">{applied ? 'Import applied' : 'Preview (nothing saved yet)'}</p>
                <p>{result.rows} rows read</p>
                <p>
                  New: {result.created.zones} zones, {result.created.areas} areas, {result.created.divisions} divisions
                </p>
                <p>Renamed: {result.renamed_total}</p>
              </div>

              {result.renamed.length > 0 && (
                <ul className="max-h-32 overflow-y-auto rounded-lg border border-gray-200 p-2 text-xs">
                  {result.renamed.map(r => (
                    <li key={`${r.type}${r.id}`}>
                      {r.type} #{r.id}: <s className="text-red-600">{r.from}</s> → <b className="text-green-700">{r.to}</b>
                    </li>
                  ))}
                </ul>
              )}

              {result.warnings_total > 0 && (
                <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                  <p className="font-semibold mb-1">{result.warnings_total} warning(s), those rows were skipped</p>
                  <ul className="max-h-32 list-disc overflow-y-auto pl-4">
                    {result.warnings.map((w, i) => <li key={i}>{w}</li>)}
                  </ul>
                </div>
              )}

              {nothingToDo && !applied && <p className="text-gray-500">Nothing to change in this file.</p>}
            </div>
          )}
        </div>

        <div className="flex justify-end gap-2 border-t border-gray-100 px-6 py-4">
          <button onClick={onClose} className="rounded-lg border border-gray-300 px-4 py-2 text-sm">
            {applied ? 'Close' : 'Cancel'}
          </button>
          {!applied && (
            <>
              <button
                onClick={() => send(true)}
                disabled={!file || busy}
                className="rounded-lg border border-[#006838] px-4 py-2 text-sm font-semibold text-[#006838] disabled:opacity-50"
              >
                {busy && !result ? 'Checking…' : 'Preview'}
              </button>
              <button
                onClick={() => send(false)}
                disabled={!result || nothingToDo || busy}
                className="rounded-lg bg-[#006838] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
              >
                {busy && result ? 'Applying…' : 'Apply'}
              </button>
            </>
          )}
        </div>
      </div>
    </div>
  );
};

export default LocationImportModal;