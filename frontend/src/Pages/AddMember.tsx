import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { Link } from 'react-router-dom';
import { CheckCircle, Loader2 } from 'lucide-react';
import SideBar from '../components/SideBar';
import { useAuth } from '../context/AuthContext';

const BASE = 'https://sosafe.onrender.com/api';

const empty = {
  sname: '', fname: '', oname: '', sex: '', dob: '', phone: '', nin: '', address: '',
  rank: '', position: '', servno: '', enlisted: '', qualification: '',
  area: '', city: '',
  nok: '', relation: '', nokno: '',
};
type Form = typeof empty;

  const Section = ({ title, children }: { title: string; children: React.ReactNode }) => (
    <section className="bg-white rounded-xl border border-gray-200 p-4 sm:p-6">
      <h3 className="font-semibold text-gray-800 mb-4">{title}</h3>
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">{children}</div>
    </section>
  );

const AddMember: React.FC = () => {
  const { token } = useAuth();
  const headers = { Authorization: `Bearer ${token}` };

  const [form, setForm] = useState<Form>(empty);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [topError, setTopError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [createdFno, setCreatedFno] = useState<string | null>(null);
  const [zones, setZones] = useState<any[]>([]);

  useEffect(() => {
    // axios.get(`${BASE}/zones`, { headers })
    axios.get(`${BASE}/locations`, { headers })
      .then(r => setZones(r.data.data ?? r.data))
      .catch(() => setTopError('Could not load zones and areas.'));
  }, []);

  const areas = zones.flatMap(z => (z.areas ?? []).map((a: any) => ({ ...a, zoneName: z.name })));
  const selectedArea = areas.find(a => a.id === Number(form.area));
  const divisions: any[] = selectedArea?.divisions ?? [];

  const set = (key: keyof Form, value: string) => {
    setForm(f => ({ ...f, [key]: value, ...(key === 'area' ? { city: '' } : {}) }));
    setErrors(e => ({ ...e, [key]: '' }));
  };

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true); setErrors({}); setTopError(null); setCreatedFno(null);

    try {
      const res = await axios.post(`${BASE}/members`, {
        ...form,
        area: form.area ? Number(form.area) : null,
        city: form.city ? Number(form.city) : null,
      }, { headers });

      setCreatedFno(res.data.data.fno);
      setForm(empty);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (err) {
      if (axios.isAxiosError(err) && err.response?.status === 422) {
        const mapped: Record<string, string> = {};
        Object.entries(err.response.data.errors ?? {}).forEach(([k, v]) => { mapped[k] = (v as string[])[0]; });
        setErrors(mapped);
        setTopError('Please fix the highlighted fields.');
      } else {
        setTopError('Could not save the member. Please try again.');
      }
    } finally {
      setSaving(false);
    }
  };

  const base = 'w-full border rounded-lg px-3 py-2 text-base sm:text-sm outline-none bg-white focus:border-[#006838] focus:ring-2 focus:ring-green-100';
  const cls = (k: string) => `${base} ${errors[k] ? 'border-red-400' : 'border-gray-300'}`;

  const Field = ({ k, label, type = 'text', required = false }: { k: keyof Form; label: string; type?: string; required?: boolean }) => (
    <div>
      <label className="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">
        {label}{required && <span className="text-red-500"> *</span>}
      </label>
      <input type={type} value={form[k]} onChange={e => set(k, e.target.value)} className={cls(k)} />
      {errors[k] && <p className="text-red-500 text-xs mt-1">{errors[k]}</p>}
    </div>
  );

//   const Section = ({ title, children }: { title: string; children: React.ReactNode }) => (
//     <section className="bg-white rounded-xl border border-gray-200 p-4 sm:p-6">
//       <h3 className="font-semibold text-gray-800 mb-4">{title}</h3>
//       <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">{children}</div>
//     </section>
//   );

  return (
    <div className="flex flex-col md:flex-row h-screen overflow-hidden bg-gray-100">
      <SideBar />

      <div className="flex-1 min-w-0 overflow-y-auto p-3 sm:p-6">
        <form onSubmit={submit} className="max-w-3xl mx-auto space-y-4 pb-24">
          <div>
            <h1 className="text-xl sm:text-2xl font-bold text-gray-900">Add New Member</h1>
            <p className="text-sm text-gray-500 mt-1">
              A unique Form No (P000001, P000002 …) is generated automatically when you save.
            </p>
          </div>

          {createdFno && (
            <div className="flex flex-wrap items-center gap-3 rounded-xl border border-green-200 bg-green-50 p-4">
              <CheckCircle className="text-green-600 shrink-0" />
              <div className="flex-1 min-w-0">
                <p className="font-semibold text-green-900">Member registered</p>
                <p className="text-sm text-green-800">Form No: <b className="font-mono text-base">{createdFno}</b></p>
              </div>
              <Link to="/admin/biometrics" className="text-sm font-medium text-[#006838] underline">
                Capture photo / fingerprint
              </Link>
            </div>
          )}

          {topError && <div className="rounded-lg border border-red-200 bg-red-50 text-red-700 text-sm px-4 py-3">{topError}</div>}

          <Section title="Personal details">
            {Field({ k: 'sname', label: 'Surname', required: true })}
            {Field({ k: 'fname', label: 'First name', required: true })}
            {Field({ k: 'oname', label: 'Other name' })}
            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">
                Sex<span className="text-red-500"> *</span>
              </label>
              <select value={form.sex} onChange={e => set('sex', e.target.value)} className={cls('sex')}>
                <option value="">Select…</option>
                <option value="MALE">Male</option>
                <option value="FEMALE">Female</option>
              </select>
              {errors.sex && <p className="text-red-500 text-xs mt-1">{errors.sex}</p>}
            </div>
            {Field({ k: 'dob', label: 'Date of birth', type: 'date' })}
            {Field({ k: 'phone', label: 'Phone' })}
            {Field({ k: 'nin', label: 'NIN (11 digits)' })}
            {Field({ k: 'address', label: 'Address' })}
          </Section>

          <Section title="Service details">
            {Field({ k: 'rank', label: 'Rank' })}
            {Field({ k: 'position', label: 'Position' })}
            {Field({ k: 'servno', label: 'Service number' })}
            {Field({ k: 'enlisted', label: 'Date enlisted', type: 'date' })}
            {Field({ k: 'qualification', label: 'Qualification' })}
          </Section>

          <Section title="Posting">
            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">Area</label>
              <select value={form.area} onChange={e => set('area', e.target.value)} className={cls('area')}>
                <option value="">Select area…</option>
                {zones.map(z => (
                  <optgroup key={z.id} label={z.name}>
                    {(z.areas ?? []).map((a: any) => <option key={a.id} value={a.id}>{a.name}</option>)}
                  </optgroup>
                ))}
              </select>
              {errors.area && <p className="text-red-500 text-xs mt-1">{errors.area}</p>}
            </div>

            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">Zone</label>
              <div className="px-3 py-2 rounded-lg border border-gray-200 bg-gray-50 text-sm text-gray-700 min-h-[40px]">
                {selectedArea?.zoneName ?? <span className="text-gray-400">Set automatically from the area</span>}
              </div>
            </div>

            {divisions.length > 0 && (
              <div>
                <label className="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">Division</label>
                <select value={form.city} onChange={e => set('city', e.target.value)} className={cls('city')}>
                  <option value="">Select division…</option>
                  {divisions.map((d: any) => <option key={d.id} value={d.id}>{d.name}</option>)}
                </select>
                {errors.city && <p className="text-red-500 text-xs mt-1">{errors.city}</p>}
              </div>
            )}
          </Section>

          <Section title="Next of kin">
            {Field({ k: 'nok', label: 'Name' })}
            {Field({ k: 'relation', label: 'Relationship' })}
            {Field({ k: 'nokno', label: 'Phone' })}
          </Section>

          <div className="flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
            <button type="button" onClick={() => { setForm(empty); setErrors({}); setTopError(null); }}
                    className="px-5 py-2.5 text-sm font-medium border border-gray-300 rounded-lg hover:bg-gray-50">
              Clear form
            </button>
            <button type="submit" disabled={saving}
                    className="flex items-center justify-center gap-2 px-6 py-2.5 text-sm font-semibold text-white bg-[#006838] hover:bg-[#004d28] disabled:opacity-50 rounded-lg">
              {saving && <Loader2 className="h-4 w-4 animate-spin" />}
              {saving ? 'Saving…' : 'Register member'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};

export default AddMember;