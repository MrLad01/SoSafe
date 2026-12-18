import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { X, Loader2 } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { apiError } from '../utils/apiError';

interface Props {
  kind: 'area' | 'division';
  item: { id: number; name: string };
  zones: any[];                 // the zones → areas → divisions tree
  onClose: () => void;
  onDone: () => void;           // reload the tree
}

const API = 'https://sosafe.onrender.com/api';

const MoveLocationModal: React.FC<Props> = ({ kind, item, zones, onClose, onDone }) => {
  const { token } = useAuth();
  const [target, setTarget] = useState('');
  const [preview, setPreview] = useState<any>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const url = kind === 'division' ? `${API}/zone-divisions/${item.id}/move` : `${API}/areas/${item.id}/move`;
  const key = kind === 'division' ? 'area_id' : 'zone_id';
  const hdr = { headers: { Authorization: `Bearer ${token}` } };

  useEffect(() => {
    setPreview(null); setError('');
    if (!target) return;
    let cancelled = false;
    axios.post(url, { [key]: Number(target), dry_run: true }, hdr)
      .then(r => { if (!cancelled) setPreview(r.data); })
      .catch(e => { if (!cancelled) setError(apiError(e)); });
    return () => { cancelled = true; };
  }, [target]);

  const confirmMove = async () => {
    setBusy(true); setError('');
    try {
      await axios.post(url, { [key]: Number(target) }, hdr);
      onDone(); onClose();
    } catch (e) { setError(apiError(e)); }
    finally { setBusy(false); }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="w-full max-w-md rounded-lg bg-white p-6">
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-lg font-bold">Move {kind}: {item.name}</h2>
          <button onClick={onClose} aria-label="Close"><X size={20} /></button>
        </div>

        <label className="mb-1 block text-sm font-medium text-gray-700">
          {kind === 'division' ? 'Move to area' : 'Move to zone'}
        </label>
        <select value={target} onChange={e => setTarget(e.target.value)}
                className="w-full rounded-lg border border-gray-300 px-3 py-2">
          <option value="">— Select —</option>
          {kind === 'division'
            ? zones.map(z => (
                <optgroup key={z.id} label={z.name}>
                  {(z.areas ?? []).map((a: any) => <option key={a.id} value={a.id}>{a.name}</option>)}
                </optgroup>
              ))
            : zones.map(z => <option key={z.id} value={z.id}>{z.name}</option>)}
        </select>

        {preview && <div className="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-900">{preview.summary}</div>}
        {error && <div className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</div>}

        <div className="mt-6 flex justify-end gap-2">
          <button onClick={onClose} className="rounded-lg border border-gray-300 px-4 py-2 text-sm">Cancel</button>
          <button onClick={confirmMove} disabled={!preview || busy}
                  className="flex items-center gap-2 rounded-lg bg-[#006838] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
            {busy && <Loader2 className="h-4 w-4 animate-spin" />} Move
          </button>
        </div>
      </div>
    </div>
  );
};

export default MoveLocationModal;