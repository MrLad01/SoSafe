import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { ChevronLeft, ChevronRight, Loader2 } from 'lucide-react';
import SideBar from '../components/SideBar';
import { useAuth } from '../context/AuthContext';
import { apiError } from '../utils/apiError';

const API = 'https://sosafe.onrender.com/api';

const ACTIONS: [string, string][] = [
  ['', 'All activity'], ['auth', 'Logins & logouts'], ['person.view', 'Viewed a person'],
  ['person.search', 'Searches'], ['person.list', 'List views'], ['person.edit_open', 'Opened edit form'],
  ['person.update', 'Edits'], ['person.bulk', 'Bulk assign'], ['person.export', 'Downloads'],
  ['person.create', 'New members'], ['person.delete', 'Deletions'], ['person.access_denied', 'Blocked access'],
  ['comment', 'Comments'], ['admin', 'Admin management'], ['import', 'Imports'], ['location', 'Zones / areas / divisions'], ['audit', 'Log exports / clean-ups']
];

interface LocationMaps {
  zoneMap: Record<number, string>;
  areaMap: Record<number, string>;
  divisionMap: Record<number, string>;
}

const buildLocationMaps = (zones: any[]): LocationMaps => {
  const zoneMap: Record<number, string> = {};
  const areaMap: Record<number, string> = {};
  const divisionMap: Record<number, string> = {};

  (zones ?? []).forEach(zone => {
    zoneMap[zone.id] = zone.name;
    (zone.areas ?? []).forEach((area: any) => {
      areaMap[area.id] = area.name;
      (area.divisions ?? []).forEach((division: any) => {
        divisionMap[division.id] = division.name;
      });
    });
  });

  return { zoneMap, areaMap, divisionMap };
};

const formatLocationValue = (field: string, value: any, maps: LocationMaps): string => {
  if (value === null || value === undefined || value === '') return '—';
  const id = Number(value);
  if (!Number.isNaN(id)) {
    if (field === 'zone') return maps.zoneMap[id] ?? String(value);
    if (field === 'area') return maps.areaMap[id] ?? String(value);
    if (field === 'city' || field === 'division') return maps.divisionMap[id] ?? String(value);
  }
  return String(value);
};

const FIELD_LABELS: Record<string, string> = {
  city: 'division',
};

const badge = (s: string) =>
  s === 'success' ? 'bg-green-100 text-green-800'
  : s === 'denied' ? 'bg-amber-100 text-amber-800'
  : 'bg-red-100 text-red-700';

const Details = ({ d, maps }: { d: any; maps: LocationMaps }) => {
  if (!d) return <span className="text-gray-400">No extra details</span>;
  const { changes, ids, ...rest } = d;

  // Resolve any zone / area / city / division IDs present in extra details
  const resolvedRest: Record<string, any> = {};
  Object.entries(rest).forEach(([k, v]) => {
    if (['zone', 'area', 'city', 'division'].includes(k)) {
      resolvedRest[FIELD_LABELS[k] ?? k] = formatLocationValue(k, v, maps);
    } else {
      resolvedRest[k] = v;
    }
  });

  return (
    <div className="space-y-1 text-xs">
      {changes && Object.entries(changes).map(([field, c]: any) => (
        <div key={field}>
          <b>{FIELD_LABELS[field] ?? field}</b>:{' '}
          <span className="text-red-600 line-through">
            {formatLocationValue(field, c.from, maps)}
          </span>
          {' → '}
          <span className="text-green-700">
            {formatLocationValue(field, c.to, maps)}
          </span>
        </div>
      ))}
      {ids && <div><b>{ids.length}</b> people affected</div>}
      {Object.keys(resolvedRest).length > 0 && (
        <pre className="whitespace-pre-wrap break-words text-[0.7rem] text-gray-600">
          {JSON.stringify(resolvedRest, null, 2)}
        </pre>
      )}
    </div>
  );
};

const AuditLog: React.FC = () => {
  const { token } = useAuth();
  const [rows, setRows] = useState<any[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [open, setOpen] = useState<number | null>(null);
  const [f, setF] = useState({ search: '', action: '', status: '', user: '', person: '', person_id: '', from: '', to: '' });
  const [personLabel, setPersonLabel] = useState('');
  const [actors, setActors] = useState<any[]>([]);
  const [locationMaps, setLocationMaps] = useState<LocationMaps>({
    zoneMap: {},
    areaMap: {},
    divisionMap: {},
  });
  const [working, setWorking] = useState(false);
  const [purge, setPurge] = useState<{ max_id: number; count: number; oldest: string; newest: string } | null>(null);
  const [confirmText, setConfirmText] = useState('');

  useEffect(() => {
    const t = setTimeout(async () => {
      setLoading(true); setError('');
      try {
        const r = await axios.get(`${API}/audit-logs`, {
          params: { page, ...Object.fromEntries(Object.entries(f).filter(([, v]) => v)) },
          headers: { Authorization: `Bearer ${token}` },
        });
        setRows(r.data.data); setLastPage(r.data.meta.last_page); setTotal(r.data.meta.total);
      } catch (e) { setError(apiError(e)); }
      finally { setLoading(false); }
    }, 300);
    return () => clearTimeout(t);
  }, [page, f, token]);

  useEffect(() => {
    const auth = { headers: { Authorization: `Bearer ${token}` } };

    Promise.all([
      axios.get(`${API}/audit-logs/actors`, auth).catch(() => ({ data: [] })),
      axios.get(`${API}/locations`, auth).catch(() => ({ data: [] })),
    ]).then(([actorsRes, locationsRes]) => {
      setActors(actorsRes.data);
      setLocationMaps(buildLocationMaps(locationsRes.data));
    });
  }, [token]);

  const set = (k: string, v: string) => { setPage(1); setF(p => ({ ...p, [k]: v })); };

  const hdr = { Authorization: `Bearer ${token}` };

  const saveBlob = (blob: Blob) => {
    if (!blob || blob.size === 0) throw new Error('empty file');
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `audit_log_${new Date().toISOString().slice(0, 10)}.xlsx`;
    a.click();
    URL.revokeObjectURL(url);
  };

  const fetchSummary = async () => (await axios.get(`${API}/audit-logs/summary`, { headers: hdr })).data;
  const fetchFile = (upTo: number) =>
    axios.get(`${API}/audit-logs/export`, { params: { up_to_id: upTo }, headers: hdr, responseType: 'blob' });

  const exportOnly = async () => {
    setWorking(true); setError('');
    try {
      const s = await fetchSummary();
      if (!s.count) { setError('The audit log is empty.'); return; }
      saveBlob((await fetchFile(s.max_id)).data);
    } catch { setError('Export failed. Please try again.'); }
    finally { setWorking(false); }
  };

  const startPurge = async () => {
    setError('');
    try {
      const s = await fetchSummary();
      if (!s.count) { setError('The audit log is already empty.'); return; }
      setConfirmText(''); setPurge(s);
    } catch (e) { setError(apiError(e)); }
  };

  const exportAndEmpty = async () => {
    if (!purge) return;
    setWorking(true); setError('');
    try {
      saveBlob((await fetchFile(purge.max_id)).data);          // throws if the file didn't arrive
      await axios.post(`${API}/audit-logs/purge`,
        { up_to_id: purge.max_id, expected_count: purge.count }, { headers: hdr });
      setPurge(null); setPage(1); setF(p => ({ ...p }));        // reload the list
    } catch {
      setError('Export or clean-up failed. Nothing is deleted unless the file downloaded.');
      setPurge(null);
    } finally { setWorking(false); }
  };

  return (
    <div className="flex flex-col md:flex-row h-screen overflow-hidden bg-gray-100">
      <SideBar />
      <div className="flex-1 min-w-0 overflow-auto p-4 md:p-8">
        <div className="flex items-center justify-between mb-4">
          <h1 className="text-xl md:text-2xl font-bold text-gray-800">Audit Trail</h1>
          <div className="flex items-center gap-2">
            <button onClick={exportOnly} disabled={working} className="px-3 py-1.5 text-xs border border-gray-300 rounded-lg bg-white disabled:opacity-50">
              Export to Excel
            </button>
            <button onClick={startPurge} disabled={working} className="px-3 py-1.5 text-xs border border-red-300 text-red-700 rounded-lg bg-white disabled:opacity-50">
              Export &amp; empty log
            </button>
            <span className="text-sm text-gray-500"><b className="text-gray-900">{total.toLocaleString()}</b> events</span>
          </div>
        </div>

        <div className="mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 text-sm">
          <input value={f.search} onChange={e => set('search', e.target.value)} placeholder="Search user, person, action…"
                 className="border border-gray-300 rounded-lg px-3 py-2 lg:col-span-2" />
          <select value={f.action} onChange={e => set('action', e.target.value)} className="border border-gray-300 rounded-lg px-3 py-2 bg-white">
            {ACTIONS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </select>
          <select value={f.status} onChange={e => set('status', e.target.value)} className="border border-gray-300 rounded-lg px-3 py-2 bg-white">
            <option value="">Any result</option><option value="success">Success</option>
            <option value="denied">Denied</option><option value="failed">Failed</option>
          </select>
          <div className="flex gap-2">
            <input type="date" value={f.from} onChange={e => set('from', e.target.value)} className="border border-gray-300 rounded-lg px-2 py-2 w-full" />
            <input type="date" value={f.to} onChange={e => set('to', e.target.value)} className="border border-gray-300 rounded-lg px-2 py-2 w-full" />
          </div>
          <select value={f.user} onChange={e => set('user', e.target.value)} className="border border-gray-300 rounded-lg px-3 py-2 bg-white">
            <option value="">Any admin</option>
            {actors.map(a => <option key={a.user_email} value={a.user_email}>{a.user_name} ({a.user_role})</option>)}
          </select>
          <input value={f.person} onChange={e => set('person', e.target.value)} placeholder="Person: name or form no" className="border border-gray-300 rounded-lg px-3 py-2" />
        </div>

        {f.person_id && (
          <div className="mb-3 inline-flex items-center gap-2 rounded-full bg-green-50 px-3 py-1 text-sm text-green-800">
            Everything that happened to <b>{personLabel}</b>
            <button onClick={() => { set('person_id', ''); setPersonLabel(''); }} className="underline">Clear</button>
          </div>
        )}

        {error && <div className="mb-4 p-3 bg-red-100 text-red-700 rounded">{error}</div>}

        <div className="bg-white rounded-lg shadow overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-gray-50 text-xs uppercase text-gray-500">
              <tr>
                {['When', 'Who', 'Action', 'Person / target', 'Result', 'IP'].map(h =>
                  <th key={h} className="px-4 py-3 text-left font-medium whitespace-nowrap">{h}</th>)}
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {loading && (
                <tr><td colSpan={6} className="p-6 text-center"><Loader2 className="inline h-5 w-5 animate-spin" /></td></tr>
              )}

              {!loading && rows.map(r => (
                <React.Fragment key={r.id}>
                  <tr onClick={() => setOpen(open === r.id ? null : r.id)}
                      className={`cursor-pointer hover:bg-gray-50 ${open === r.id ? 'bg-gray-50' : ''}`}>
                    <td className="px-4 py-2.5 whitespace-nowrap text-gray-600">{new Date(r.created_at).toLocaleString()}</td>
                    <td className="px-4 py-2.5">
                      <div className="font-medium text-gray-900">{r.user_name ?? '—'}</div>
                      <div className="text-xs text-gray-500">{[r.user_role, r.user_scope].filter(Boolean).join(' · ')}</div>
                    </td>
                    <td className="px-4 py-2.5 font-mono text-xs whitespace-nowrap">{r.action}</td>
                    <td className="px-4 py-2.5">
                      {r.target_type === 'person' ? (
                        <button className="text-left text-[#006838] underline"
                                onClick={e => { e.stopPropagation(); setPersonLabel(r.target_label); set('person_id', r.target_id); }}>
                          {r.target_label}
                        </button>
                      ) : (r.target_label ?? '—')}
                    </td>
                    <td className="px-4 py-2.5">
                      <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${badge(r.status)}`}>{r.status}</span>
                    </td>
                    <td className="px-4 py-2.5 text-xs text-gray-500 whitespace-nowrap">{r.ip ?? '—'}</td>
                  </tr>

                  {open === r.id && (
                    <tr className="bg-gray-50">
                      <td colSpan={6} className="px-4 py-3">
                        <Details d={r.details} maps={locationMaps} />
                        <div className="mt-2 break-words text-[0.7rem] text-gray-400">
                          IP {r.ip ?? '—'}{r.ip_chain ? ` · forwarded: ${r.ip_chain}` : ''} · {r.user_agent}
                        </div>
                      </td>
                    </tr>
                  )}
                </React.Fragment>
              ))}

              {!loading && rows.length === 0 && (
                <tr><td colSpan={6} className="p-6 text-center text-gray-400">No activity found.</td></tr>
              )}
            </tbody>
          </table>
        </div>

        <div className="flex items-center justify-between mt-4">
          <button onClick={() => setPage(p => p - 1)} disabled={page === 1}
                  className="inline-flex items-center gap-1 px-4 py-2 text-xs border border-gray-300 rounded-lg bg-white disabled:opacity-40">
            <ChevronLeft className="h-4 w-4" /> Previous
          </button>
          <span className="text-xs text-gray-500">Page <b className="text-gray-900">{page}</b> of {lastPage}</span>
          <button onClick={() => setPage(p => p + 1)} disabled={page >= lastPage}
                  className="inline-flex items-center gap-1 px-4 py-2 text-xs border border-gray-300 rounded-lg bg-white disabled:opacity-40">
            Next <ChevronRight className="h-4 w-4" />
          </button>
        </div>
      </div>

      {purge && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" onClick={() => !working && setPurge(null)}>
          <div className="w-full max-w-md rounded-lg bg-white p-6" onClick={e => e.stopPropagation()}>
            <h2 className="text-lg font-bold text-red-700 mb-2">Export and empty the audit log</h2>
            <p className="text-sm text-gray-700 mb-3">
              <b>{purge.count.toLocaleString()}</b> events ({new Date(purge.oldest).toLocaleDateString()} to {new Date(purge.newest).toLocaleDateString()})
              will be downloaded to Excel, then <b>permanently deleted</b> from the system. Keep the file safe.
            </p>
            <p className="text-xs text-gray-500 mb-2">Type EMPTY to confirm.</p>
            <input value={confirmText} onChange={e => setConfirmText(e.target.value)}
                  className="w-full border border-gray-300 rounded-lg px-3 py-2 mb-4" />
            <div className="flex justify-end gap-2">
              <button onClick={() => setPurge(null)} disabled={working} className="px-4 py-2 text-sm border border-gray-300 rounded-lg">Cancel</button>
              <button onClick={exportAndEmpty} disabled={confirmText !== 'EMPTY' || working}
                      className="px-4 py-2 text-sm font-semibold text-white bg-red-600 rounded-lg disabled:opacity-50">
                {working ? 'Working…' : 'Export & empty'}
              </button>
            </div>
          </div>
        </div>
      )}        

    </div>
  );
};

export default AuditLog;