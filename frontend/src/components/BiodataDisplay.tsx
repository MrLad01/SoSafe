import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import * as XLSX from 'xlsx';
import { useNavigate } from 'react-router-dom';
import axios from 'axios';
import { apiError } from '../utils/apiError';
import { format, parseISO } from 'date-fns';
import { Search, ChevronLeft, ChevronRight, Loader2, Download, Lock, UserIcon } from 'lucide-react';
import PersonnelImportModal from '../components/PersonnelImportModal';

// The sentinel value the backend sends when DOB is restricted
const MASKED_DOB = '****-**-**';

// interface BiodataRecord {
//   id: number;
//   sno: string;
//   fno: string;
//   sname: string;
//   fname: string;
//   oname: string;
//   address: string;
//   phone: string;
//   nin: string;
//   dob: string;
//   sex: string;
//   // city: number | string;
//   // zone: number | string;
//   // area: number | string;
//   city: number | string | null;
//   zone: number | string | null;
//   area: number | string | null;
//   [key: string]: any;
//   servno: string;
//   position: string;
//   enlisted: string;
//   rank: string;
//   nok: string;
//   relation: string;
//   nokno: string;
//   captured: string;
//   qualification: string;
//   [key: string]: string | number;
// }
interface BiodataRecord {
  id: number;
  sno: string;
  fno: string;
  sname: string;
  fname: string;
  oname: string;
  address: string;
  phone: string;
  nin: string;
  dob: string;
  sex: string;
  city: number | string | null;
  zone: number | string | null;
  area: number | string | null;
  servno: string;
  position: string;
  enlisted: string;
  rank: string;
  nok: string;
  relation: string;
  nokno: string;
  captured: string;
  qualification: string;
  [key: string]: any;   // keep this one only
}

interface ApiResponse {
  data: BiodataRecord[];
  meta: {
    last_page: number;
    current_page: number;
    total: number;
    per_page: number;
  };
}

interface SingleRecordResponse {
  data: BiodataRecord;
}

interface AllRecordsResponse {
  data: BiodataRecord[];
  total: number;
}


const safeDateFormat = (dateStr: string | null | undefined, fmt = 'M/d/yyyy'): string => {
  if (!dateStr) return '';
  if (dateStr === MASKED_DOB) return MASKED_DOB;

  try {
    return format(parseISO(dateStr), fmt);
  } catch {
    return dateStr;
  }
};

const BiodataDisplay: React.FC = () => {
  const { token, user } = useAuth();
  const navigate = useNavigate();
  const isSuperAdmin = user?.role === 'superadmin';

  const [currentPage, setCurrentPage] = useState<number>(1);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState<boolean>(false);
  const [perPage] = useState<number>(100);
  const [records, setRecords] = useState<BiodataRecord[]>([]);
  const [search, setSearch] = useState<string>('');
  const [selectedRecord, setSelectedRecord] = useState<BiodataRecord | null>(null);
  const [totalPages, setTotalPages] = useState<number>(1);

  const [editForm, setEditForm] = useState<Partial<BiodataRecord>>({});
  const [filteredAreas, setFilteredAreas] = useState<any[]>([]);
  const [filteredDivisions, setFilteredDivisions] = useState<any[]>([]);
  const [isEditing, setIsEditing] = useState(false);
  const [saving, setSaving] = useState(false);
  const [zones, setZones] = useState<any[]>([]);

  const [areaMap, setAreaMap] = useState<Record<number, string>>({});
  const [divisionMap, setDivisionMap] = useState<Record<number, string>>({});
  const [zoneMap, setZoneMap] = useState<Record<number, string>>({});

  const [comments, setComments] = useState<any[]>([]);
  const [newComment, setNewComment] = useState('');
  const [newStatus, setNewStatus] = useState('');
  const api = 'https://sosafe.onrender.com/api/biodata2';
  const auth = { headers: { Authorization: `Bearer ${token}` } };

  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
  const [bulkArea, setBulkArea] = useState('');
  const [bulkStatus, setBulkStatus] = useState('');
  const [bulkComment, setBulkComment] = useState('');
  const [bulkBusy, setBulkBusy] = useState(false);

  const [filterZone, setFilterZone] = useState('');
  const [filterArea, setFilterArea] = useState('');
  const [filterDivision, setFilterDivision] = useState('');
  const [sortBy, setSortBy] = useState('');
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('asc');
  const [totalRecords, setTotalRecords] = useState(0);

  const [showImport, setShowImport] = useState(false);

  const canMoveAreas = user?.role !== 'area_admin';

  const hasFilters = !!(filterZone || filterArea || filterDivision);

  const areaOptions: any[] =
    filterZone && filterZone !== 'none'
      ? zones.find(z => z.id === Number(filterZone))?.areas ?? []
      : zones.flatMap(z => z.areas ?? []);

  const divisionOptions: any[] =
    filterArea && filterArea !== 'none'
      ? areaOptions.find(a => a.id === Number(filterArea))?.divisions ?? []
      : areaOptions.flatMap(a => a.divisions ?? []);

  const filterParams = () => ({
    search: search.toUpperCase() || undefined,
    zone: filterZone || undefined,
    area: filterArea || undefined,
    division: filterDivision || undefined,
    sort_by: sortBy || undefined,
    sort_direction: sortBy ? sortDir : undefined,
  });

  const onZoneFilter = (v: string) => { setFilterZone(v); setFilterArea(''); setFilterDivision(''); setCurrentPage(1); };
  const onAreaFilter = (v: string) => { setFilterArea(v); setFilterDivision(''); setCurrentPage(1); };
  const onDivisionFilter = (v: string) => { setFilterDivision(v); setCurrentPage(1); };
  const clearFilters = () => { setFilterZone(''); setFilterArea(''); setFilterDivision(''); setCurrentPage(1); };

  const toggleSort = (key: string) => {
    if (sortBy === key) setSortDir(d => (d === 'asc' ? 'desc' : 'asc'));
    else { setSortBy(key); setSortDir('asc'); }
    setCurrentPage(1);
  };

  const sortTh = (key: string, label: string) => (
    <th
      onClick={() => toggleSort(key)}
      className="px-3 py-3 text-left font-semibold border-b border-gray-200 whitespace-nowrap cursor-pointer select-none hover:text-gray-800"
    >
      {label}
      <span className="ml-1 text-[0.6rem]">{sortBy === key ? (sortDir === 'asc' ? '▲' : '▼') : '↕'}</span>
    </th>
  );
  

  const formatRecord = (record: any) => ({
    ...record,
    dob: safeDateFormat(record.dob),
    enlisted: safeDateFormat(record.enlisted),
  });

  const buildLocationMaps = (zones: any[]) => {
    const zoneMap: Record<number, string> = {};
    const areaMap: Record<number, string> = {};
    const divisionMap: Record<number, string> = {};

    zones.forEach(zone => {
      zoneMap[zone.id] = zone.name;
      zone.areas.forEach((area: any) => {
        areaMap[area.id] = area.name;
        area.divisions.forEach((division: any) => {
          divisionMap[division.id] = division.name;
        });
      });
    });

    return { zoneMap, areaMap, divisionMap };
  };

  const fetchRecords = async (): Promise<void> => {
    try {
      setLoading(true);
      setError(null);

      const [recordsRes, zonesRes] = await Promise.all([
        // axios.get<ApiResponse>('https://sosafe.onrender.com/api/biodata2', {
        //   params: {
        //     page: currentPage,
        //     per_page: perPage,
        //     search: search.toUpperCase() || undefined,
        //   },
        //   headers: { Authorization: `Bearer ${token}` },
        // }),
        axios.get<ApiResponse>('https://sosafe.onrender.com/api/biodata2', {
          params: { page: currentPage, per_page: perPage, ...filterParams() },
          headers: { Authorization: `Bearer ${token}` },
        }),
        axios.get('https://sosafe.onrender.com/api/locations', {
        // axios.get('https://sosafe.onrender.com/api/zones', {
          headers: { Authorization: `Bearer ${token}` },
        }),
      ]);

      setRecords(recordsRes.data.data);
      setTotalPages(recordsRes.data.meta.last_page);
      setTotalRecords(recordsRes.data.meta.total);

      setZones(zonesRes?.data);

      const maps = buildLocationMaps(zonesRes?.data);
      setAreaMap(maps.areaMap);
      setDivisionMap(maps.divisionMap);
      setZoneMap(maps.zoneMap);

    } catch {
      setError('Failed to fetch records. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  // useEffect(() => { fetchRecords(); }, [currentPage, search]);
  useEffect(() => { fetchRecords(); },
  [currentPage, search, filterZone, filterArea, filterDivision, sortBy, sortDir]);

  const fetchSingleRecord = async (id: number): Promise<void> => {
    try {
      setLoading(true);
      setIsEditing(false);

      const response = await axios.get<SingleRecordResponse>(
        `https://sosafe.onrender.com/api/biodata2/${id}`,
        { headers: { Authorization: `Bearer ${token}` } }
      );
      setSelectedRecord(formatRecord(response.data.data));
      await loadComments(id);
    } catch {
      setError('Failed to fetch record details. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  const fetchAllRecords = async (): Promise<void> => {
    try {
      setLoading(true);
      setError(null);

      // const [recordsRes, zonesRes] = await Promise.all([
      //   axios.get<AllRecordsResponse>('https://sosafe.onrender.com/api/old/records/all', {
      //     headers: { Authorization: `Bearer ${token}` },
      //   }),
      //   axios.get('https://sosafe.onrender.com/api/zones', {
      //     headers: { Authorization: `Bearer ${token}` },
      //   }),
      // ]);

      const [recordsRes, zonesRes] = await Promise.all([
        // axios.get<AllRecordsResponse>('https://sosafe.onrender.com/api/biodata2-export', {
        //   headers: { Authorization: `Bearer ${token}` },
        // }),
        axios.get<AllRecordsResponse>('https://sosafe.onrender.com/api/biodata2-export', {
          params: filterParams(),
          headers: { Authorization: `Bearer ${token}` },
        }),
        // axios.get('https://sosafe.onrender.com/api/zones', {
        axios.get('https://sosafe.onrender.com/api/locations', {
          headers: { Authorization: `Bearer ${token}` },
        }),
      ]);


      setZones(zonesRes?.data);

      const { zoneMap, areaMap, divisionMap } = buildLocationMaps(zonesRes?.data);

      const areaParent: Record<number, number> = {};
      const divisionParent: Record<number, { areaId: number; zoneId: number }> = {};
      (zonesRes?.data ?? []).forEach((z: any) =>
        (z.areas ?? []).forEach((a: any) => {
          areaParent[a.id] = z.id;
          (a.divisions ?? []).forEach((d: any) => {
            divisionParent[d.id] = { areaId: a.id, zoneId: z.id };
          });
        })
      );

      // const formatted = recordsRes.data.data
      //   .slice()
      //   .sort((a: any, b: any) => {
      //     return a.id - b.id;
      //   })
        // .map((row: any) => ({
        //   ...row,
        //   dob: safeDateFormat(row.dob),
        //   enlisted: safeDateFormat(row.enlisted),
        //   zone: zoneMap[row.zone] || row.zone || '',
        //   area: areaMap[row.area] || row.area || '',
        //   city: divisionMap[row.city] || row.city || '',
        //   created_at: safeDateFormat(row.created_at),
        //   updated_at: safeDateFormat(row.updated_at),
        // }));
        // .map(({ latest_status, ...row }: any) => ({
        //   ...row,
        //   dob: safeDateFormat(row.dob),
        //   enlisted: safeDateFormat(row.enlisted),
        //   zone: zoneMap[row.zone] || '',
        //   area: areaMap[row.area] || '',
        //   city: divisionMap[row.city] || '',
        //   status: latest_status ?? 'active',
        //   created_at: safeDateFormat(row.created_at),
        //   updated_at: safeDateFormat(row.updated_at),
        // }));

      const formatted = recordsRes.data.data
        .slice()
        .sort((a: any, b: any) => a.id - b.id)
        .map(({ latest_status, city, zone, area, ...row }: any) => {
          const divisionId = city ? Number(city) : null;
          const areaId = area ? Number(area) : (divisionId ? divisionParent[divisionId]?.areaId : null);
          const zoneId = zone ? Number(zone) : (areaId ? areaParent[areaId] : null);

          return {
            ...row,
            dob: safeDateFormat(row.dob),
            enlisted: safeDateFormat(row.enlisted),
            zone: zoneId ? zoneMap[zoneId] ?? '' : '',
            area: areaId ? areaMap[areaId] ?? '' : '',
            division: divisionId ? divisionMap[divisionId] ?? '' : '',
            status: latest_status ?? 'active',
            created_at: safeDateFormat(row.created_at),
            updated_at: safeDateFormat(row.updated_at),
          };
        });  

      const worksheet = XLSX.utils.json_to_sheet(formatted);
      const workbook = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(workbook, worksheet, 'Biodata Records');
      // XLSX.writeFile(workbook, 'biodata_records.xlsx');
      XLSX.writeFile(workbook, hasFilters ? 'biodata_filtered.xlsx' : 'biodata_records.xlsx');
    } catch {
      setError('Failed to fetch all records. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  const fieldLabels: Record<string, string> = {
    sno: 'S/N',
    fno: 'Form No',
    sname: 'Surname',
    fname: 'First Name',
    oname: 'Other Name',
    address: 'Address',
    phone: 'Phone',
    nin: 'NIN',
    dob: 'Date of Birth',
    sex: 'Sex',
    city: 'Division',
    zone: 'Zone',
    area: 'Area',
    servno: 'Service No',
    position: 'Position',
    enlisted: 'Date Enlisted',
    rank: 'Rank',
    nok: 'Next of Kin',
    relation: 'Relationship',
    nokno: 'NOK Phone',
    captured: 'Photo',
    qualification: 'Qualification',
  };

  const syncCascade = (form: Partial<BiodataRecord>, allZones: any[]) => {
    const zone = allZones.find(z => z.id === Number(form.zone));

    const areas = zone?.areas ?? [];
    setFilteredAreas(areas);

    const area = areas.find((a: any) => a.id === Number(form.area));
    setFilteredDivisions(area?.divisions ?? []);
  };

  const openEdit = () => {
    if (!selectedRecord) return;
    const form = { ...selectedRecord };

    axios.post('https://sosafe.onrender.com/api/audit/event',
    { action: 'person.edit_open', id: selectedRecord.id }, auth).catch(() => {});

    if (form.area && (!form.zone || form.zone === '' || form.zone === 0)) {
      const parentZone = zones.find(z =>
        z.areas?.some((a: any) => a.id === Number(form.area))
      );
      if (parentZone) {
        form.zone = parentZone.id;
      }
    }

    if (form.city && !form.area) {
      zones.forEach(z => {
        z.areas?.forEach((a: any) => {
          if (a.divisions?.some((d: any) => d.id === Number(form.city))) {
            form.zone = z.id;
            form.area = a.id;
          }
        });
      });
    }

    setEditForm(form);
    syncCascade(form, zones);
    setIsEditing(true);
  };

  const handleEditChange = (key: string, value: string) => {
    setEditForm(prev => {
      const updated = { ...prev, [key]: value };
      if (key === 'zone') { updated.area = ''; updated.city = ''; }
      if (key === 'area') { updated.city = ''; }
      syncCascade(updated, zones);

      return updated;
    });
  };

  const handleDeleteRecord = async () => {
    if (!selectedRecord) return;
    const who = `${selectedRecord.fname ?? ''} ${selectedRecord.sname ?? ''} (${selectedRecord.fno})`.trim();
    if (!window.confirm(`Permanently delete ${who}? This cannot be undone.`)) return;
    try {
      await axios.delete(`${api}/${selectedRecord.id}`, auth);
      setSelectedRecord(null); setIsEditing(false); setComments([]);
      await fetchRecords();
    } catch (e) {
      window.alert(apiError(e));
    }
  };

  const handleSave = async () => {
    if (!selectedRecord) return;
    setSaving(true);

    try {
      await axios.put(
        `https://sosafe.onrender.com/api/biodata2/${selectedRecord.id}`,
        editForm,
        { headers: { Authorization: `Bearer ${token}` } }
      );
      await fetchRecords();
      // Refresh the detail view with updated data
      await fetchSingleRecord(selectedRecord.id);
      setIsEditing(false);
    } catch {
      setError('Failed to save record. Please try again.');
    } finally {
      setSaving(false);
    }
  };

  const renderFieldValue = (key: string, record: BiodataRecord) => {
    const raw = record[key]?.toString() ?? '';

    if (raw === MASKED_DOB) {
      return (
        <span className="inline-flex items-center gap-1 text-gray-400 italic text-xs">
          <Lock className="h-3 w-3 shrink-0" />
          Restricted
        </span>
      );
    }

    // Resolve IDs to human-readable names
    if (key === 'zone') return <span className="text-gray-900"> {zoneMap[Number(raw)] || raw || '—'} </span>;
    if (key === 'area') return <span className="text-gray-900"> {areaMap[Number(raw)] || raw || '—'} </span>;
    if (key === 'city') return <span className="text-gray-900"> {divisionMap[Number(raw)] || raw || '—'} </span>;

    return <span className="text-gray-900"> {raw || '—'} </span>;
  };

  const handleAreaChange = async (record: BiodataRecord, areaId: string) => {
    const area = zones.flatMap(z => z.areas).find((a: any) => a.id === Number(areaId));
    const patch = {
      area: area ? area.id : null,
      zone: area ? area.zone_id : null,
      city: null, // reset division when area changes
    };

    // update the row instantly
    setRecords(rs => rs.map(r => (r.id === record.id ? { ...r, ...patch } : r)));

    try {
      await axios.put(`https://sosafe.onrender.com/api/biodata2/${record.id}`, patch, {
        headers: { Authorization: `Bearer ${token}` },
      });
    } catch {
      setError('Failed to save area. Please try again.');
      fetchRecords(); // roll back to server state
    }
  };


  const divisionsOf = (areaId: number | string | null) =>
    zones.flatMap(z => z.areas ?? []).find((a: any) => a.id === Number(areaId))?.divisions ?? [];

  const handleDivisionChange = async (record: BiodataRecord, divisionId: string) => {
    const patch = { city: divisionId ? Number(divisionId) : null };
    setRecords(rs => rs.map(r => (r.id === record.id ? { ...r, ...patch } : r)));
    try {
      await axios.put(`https://sosafe.onrender.com/api/biodata2/${record.id}`, patch, {
        headers: { Authorization: `Bearer ${token}` },
      });
    } catch {
      setError('Failed to save division. Please try again.');
      fetchRecords();
    }
  };

  const loadComments = async (id: number) =>
    setComments((await axios.get(`${api}/${id}/comments`, auth)).data);

  const addComment = async () => {
    if (!selectedRecord || !newComment.trim()) return;
    try {
      await axios.post(`${api}/${selectedRecord.id}/comments`,
        { body: newComment, status: newStatus || null }, auth);
      setNewComment(''); setNewStatus('');
      await loadComments(selectedRecord.id);
      fetchRecords(); // refresh the Status badge in the list
    } catch {
      setError('Failed to add comment.');
    }
  };

  const toggleOne = (id: number) =>
    setSelectedIds(prev => {
      const next = new Set(prev);
      next.has(id) ? next.delete(id) : next.add(id);
      return next;
    });

  const pageIds = records.map(r => r.id);
  const allOnPageSelected = pageIds.length > 0 && pageIds.every(id => selectedIds.has(id));

  const togglePage = () =>
    setSelectedIds(prev => {
      const next = new Set(prev);
      allOnPageSelected ? pageIds.forEach(id => next.delete(id)) : pageIds.forEach(id => next.add(id));
      return next;
    });

  const bulkAssignArea = async () => {
    if (!bulkArea || !selectedIds.size) return;
    setBulkBusy(true);
    try {
      await axios.post('https://sosafe.onrender.com/api/bulk-biodata/area',
        { ids: [...selectedIds], area: Number(bulkArea) },
        { headers: { Authorization: `Bearer ${token}` } });
      setSelectedIds(new Set()); setBulkArea('');
      await fetchRecords();
    } catch { setError('Bulk area update failed.'); }
    finally { setBulkBusy(false); }
  };

  const bulkAddComment = async () => {
    if (!bulkComment.trim() || !selectedIds.size) return;
    setBulkBusy(true);
    try {
      await axios.post('https://sosafe.onrender.com/api/bulk-biodata/comment',
        { ids: [...selectedIds], body: bulkComment, status: bulkStatus || null },
        { headers: { Authorization: `Bearer ${token}` } });
      setSelectedIds(new Set()); setBulkComment(''); setBulkStatus('');
      await fetchRecords();
    } catch { setError('Bulk comment failed.'); }
    finally { setBulkBusy(false); }
  };

  return (
    // <div className="w-full max-w-7xl mx-auto p-4 space-y-4">
    //   <div className="bg-white rounded-lg shadow-lg p-6">

    //     {/* Header */}
    //     <div className="flex justify-between items-center mb-6">
    //       <h2 className="text-2xl font-bold"> Biodata Records </h2>
    //       <button
    //         onClick={fetchAllRecords}
    //         className="flex items-center px-4 py-2 bg-[#006838] text-white rounded-lg hover:bg-green-600 transition-colors"
    //       >
    <div className="w-full max-w-7xl mx-auto p-2 sm:p-4 space-y-4">
      <div className="bg-white rounded-lg shadow-lg p-4 sm:p-6">
        <div className="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
          <h2 className="text-xl sm:text-2xl font-bold">Biodata Records</h2>
          {user?.role === 'superadmin' && (
            <div className='flex gap-2 items-center'>
              <button onClick={() => setShowImport(true)} className="px-4 py-2 border border-green-600 text-green-700 rounded-lg hover:bg-green-50">
                Bulk upload
              </button>
              <button onClick={fetchAllRecords} className="flex items-center justify-center px-4 py-2 bg-[#006838] text-white rounded-lg hover:bg-green-600 transition-colors">
                {/* <Download className="h-4 w-4 mr-2" />
                Download All Records */}
                <Download className="h-4 w-4 mr-2" />
                {hasFilters || search ? `Download Filtered (${totalRecords.toLocaleString()})` : 'Download All Records'}
              </button>
            </div>
          )}
        </div>

        {/* Search */}
        <div className="mb-6">
          <div className="relative">
            <Search className="absolute left-3 top-3 h-4 w-4 text-gray-400" />
            <input
              type="text"
              placeholder="Search by name, form number, service no..."
              value={search}
              onChange={e => { setSearch(e.target.value); setCurrentPage(1); }}
              className="w-full pl-9 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
            />
          </div>
        </div>

        
        <div className="mb-4 flex flex-wrap items-center gap-3 text-sm">
          <select value={filterZone} onChange={e => onZoneFilter(e.target.value)}
                  // className="border border-gray-300 rounded-lg px-3 py-2 bg-white"
                  className="w-full sm:w-auto border border-gray-300 rounded-lg px-3 py-2 bg-white"
                  >
            <option value="">All zones</option>
            <option value="none">Unassigned</option>
            {zones.map((z: any) => <option key={z.id} value={z.id}>{z.name}</option>)}
          </select>

          <select value={filterArea} onChange={e => onAreaFilter(e.target.value)}
                  // className="border border-gray-300 rounded-lg px-3 py-2 bg-white"
                  className="w-full sm:w-auto border border-gray-300 rounded-lg px-3 py-2 bg-white"
                  >
            <option value="">All areas</option>
            <option value="none">Unassigned</option>
            {areaOptions.map((a: any) => <option key={a.id} value={a.id}>{a.name}</option>)}
          </select>

          <select value={filterDivision} onChange={e => onDivisionFilter(e.target.value)}
                  // className="border border-gray-300 rounded-lg px-3 py-2 bg-white"
                  className="w-full sm:w-auto border border-gray-300 rounded-lg px-3 py-2 bg-white"
                  >
            <option value="">All divisions</option>
            <option value="none">Unassigned</option>
            {divisionOptions.map((d: any) => <option key={d.id} value={d.id}>{d.name}</option>)}
          </select>

          {hasFilters && (
            <button onClick={clearFilters} className="text-[#006838] underline">Clear filters</button>
          )}

          <span className="ml-auto text-gray-500">
            <b className="text-gray-900">{totalRecords.toLocaleString()}</b> people
          </span>
        </div>


        {loading ? (
          <div className="flex justify-center items-center h-64">
            <Loader2 className="h-8 w-8 animate-spin text-gray-500" />
          </div>
        ) :
          error ?
            (
              <div className="text-red-500 text-center p-4"> {error} </div>
            ) :
            (
              <>
                {selectedIds.size > 0 && (
                  <div className="mb-4 p-3 rounded-lg border border-green-200 bg-green-50 flex flex-wrap items-center gap-3 text-sm">
                    <span className="font-semibold">{selectedIds.size} selected</span>
                    <button onClick={() => setSelectedIds(new Set())} className="underline text-gray-600">Clear</button>

                    {canMoveAreas && (<div className="flex items-center gap-2">
                      <select value={bulkArea} onChange={e => setBulkArea(e.target.value)}
                              className="border rounded-md px-2 py-1">
                        <option value="">Assign to area…</option>
                        {zones.map((z: any) => (
                          <optgroup key={z.id} label={z.name}>
                            {z.areas.map((a: any) => <option key={a.id} value={a.id}>{a.name}</option>)}
                          </optgroup>
                        ))}
                      </select>
                      <button onClick={bulkAssignArea} disabled={!bulkArea || bulkBusy}
                              className="px-3 py-1 bg-[#006838] text-white rounded-md disabled:opacity-50">Assign</button>
                    </div>)}

                    <div className="flex items-center gap-2">
                      <select value={bulkStatus} onChange={e => setBulkStatus(e.target.value)}
                              className="border rounded-md px-2 py-1">
                        <option value="">No status change</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="retired">Retired</option>
                        <option value="deceased">Deceased</option>
                      </select>
                      <input value={bulkComment} onChange={e => setBulkComment(e.target.value)}
                            placeholder="Comment for all selected…" className="border rounded-md px-3 py-1 w-64" />
                      <button onClick={bulkAddComment} disabled={!bulkComment.trim() || bulkBusy}
                              className="px-3 py-1 bg-[#006838] text-white rounded-md disabled:opacity-50">Add comment</button>
                    </div>
                  </div>
                )}
                {/* <div className="overflow-x-auto h-[40vh] overflow-y-auto">
                  <table className="w-full border-collapse">
                    <thead>
                      <tr className="bg-gray-50">
                        <th className="p-2 text-left font-semibold"> Form No </th>
                        <th className="p-2 text-left font-semibold"> Service No </th>
                        <th className="p-2 text-left font-semibold"> Name </th>
                        <th className="p-2 text-left font-semibold"> Rank </th>
                        <th className="p-2 text-left font-semibold"> Sex </th>
                        <th className="p-2 text-left font-semibold">Zone</th>
                        <th className="p-2 text-left font-semibold">Area</th>
                        <th className="p-2 text-left font-semibold">Status</th>
                        <th className="p-2 text-left font-semibold"> Actions </th>
                      </tr>
                    </thead>
                    <tbody>
                      {records.map(record => (
                        <tr key={record.id} className="border-b hover:bg-gray-50 text-[0.82rem]">
                          <td className="p-2"> {record.fno} </td>
                          <td className="p-2"> {record.servno} </td>
                          <td className="p-2"> {`${record.fname} ${record.sname} ${record.oname ?? ''}`.trim()} </td>
                          <td className="p-2"> {record.rank} </td>
                          <td className="p-2"> {record.sex} </td>
                          <td className="p-2">{zoneMap[Number(record.zone)] ?? '—'}</td>
                          <td className="p-2">
                            <select
                              value={record.area ?? ''}
                              onChange={e => handleAreaChange(record, e.target.value)}
                              className="border border-gray-300 rounded-md px-2 py-1 text-xs"
                            >
                              <option value="">— Area —</option>
                              {zones.map((z: any) => (
                                <optgroup key={z.id} label={z.name}>
                                  {z.areas.map((a: any) => (
                                    <option key={a.id} value={a.id}>{a.name}</option>
                                  ))}
                                </optgroup>
                              ))}
                            </select>
                          </td>
                          <td className="p-2">
                            {record.latest_status && record.latest_status !== 'active' && (
                              <span className="px-2 py-0.5 rounded-full text-[0.7rem] bg-red-100 text-red-700 capitalize">
                                {record.latest_status}
                              </span>
                            )}
                          </td>
                          <td className="p-2">
                            <button
                              onClick={() => fetchSingleRecord(record.id)}
                              className="px-3 py-1 text-sm border border-gray-300 rounded-md hover:bg-gray-100 transition-colors"
                            >
                              View Details
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div> */}
                <div className="border border-gray-200 rounded-xl overflow-hidden">
                  <div className="overflow-auto max-h-[calc(100vh-22rem)] min-h-[320px]">
                    <table className="w-full text-sm border-separate border-spacing-0">
                      <thead className="sticky top-0 z-10">
                        <tr className="bg-gray-50 text-[0.7rem] uppercase tracking-wide text-gray-500">
                          <th className="w-10 px-3 py-3 border-b border-gray-200">
                            <input
                              type="checkbox"
                              checked={allOnPageSelected}
                              onChange={togglePage}
                              className="h-4 w-4 accent-[#006838] cursor-pointer"
                            />
                          </th>
                          {/* <th className="px-3 py-3 text-left font-semibold border-b border-gray-200 whitespace-nowrap">Form No</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200 whitespace-nowrap">Service No</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200">Name</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200">Rank</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200">Sex</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200">Zone</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200">Area</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200">Division</th>
                          <th className="px-3 py-3 text-left font-semibold border-b border-gray-200">Status</th> */}
                          {sortTh('fno', 'Form No')}
                          {sortTh('servno', 'Service No')}
                          {sortTh('sname', 'Name')}
                          {sortTh('rank', 'Rank')}
                          {sortTh('sex', 'Sex')}
                          {sortTh('zone', 'Zone')}
                          {sortTh('area', 'Area')}
                          {sortTh('city', 'Division')}
                          {sortTh('latest_status', 'Status')}
                          <th className="px-3 py-3 text-right font-semibold border-b border-gray-200">Actions</th>
                        </tr>
                      </thead>

                      <tbody>
                        {records.map(record => {
                          const selected = selectedIds.has(record.id);
                          const name = `${record.fname ?? ''} ${record.sname ?? ''} ${record.oname ?? ''}`
                            .replace(/\s+/g, ' ')
                            .trim();

                          return (
                            <tr
                              key={record.id}
                              className={`transition-colors ${selected ? 'bg-green-50' : 'hover:bg-gray-50'}`}
                            >
                              <td className="px-3 py-2.5 border-b border-gray-100">
                                <input
                                  type="checkbox"
                                  checked={selected}
                                  onChange={() => toggleOne(record.id)}
                                  className="h-4 w-4 accent-[#006838] cursor-pointer"
                                />
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 font-mono text-xs text-gray-700 whitespace-nowrap">
                                {record.fno || '—'}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 font-mono text-xs text-gray-500 whitespace-nowrap">
                                {record.servno || '—'}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 font-medium text-gray-900 min-w-[220px]">
                                {name || '—'}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap">
                                {record.rank ? (
                                  <span className="px-2 py-0.5 rounded-md bg-gray-100 text-gray-700 text-xs font-medium">
                                    {record.rank}
                                  </span>
                                ) : '—'}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 text-xs text-gray-600 whitespace-nowrap">
                                {record.sex ? record.sex.charAt(0) + record.sex.slice(1).toLowerCase() : '—'}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap">
                                {zoneMap[Number(record.zone)] ? (
                                  <span className="px-2 py-0.5 rounded-full bg-green-100 text-green-800 text-xs font-medium">
                                    {zoneMap[Number(record.zone)]}
                                  </span>
                                ) : (
                                  <span className="text-gray-300">Unassigned</span>
                                )}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100">
                                <select
                                  value={record.area ?? ''}
                                  onChange={e => handleAreaChange(record, e.target.value)}
                                  disabled={!canMoveAreas}
                                  className={`w-44 border rounded-lg px-2 py-1.5 text-xs outline-none bg-white
                                    focus:border-[#006838] focus:ring-2 focus:ring-green-100
                                    ${record.area ? 'border-gray-300 text-gray-900' : 'border-dashed border-gray-300 text-gray-400'}`}
                                >
                                  <option value="">Select area…</option>
                                  {zones.map((z: any) => (
                                    <optgroup key={z.id} label={z.name}>
                                      {z.areas.map((a: any) => (
                                        <option key={a.id} value={a.id}>{a.name}</option>
                                      ))}
                                    </optgroup>
                                  ))}
                                </select>
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100">
                                {divisionsOf(record.area).length > 0 ? (
                                  <select
                                    value={record.city ?? ''}
                                    onChange={e => handleDivisionChange(record, e.target.value)}
                                    disabled={!canMoveAreas}
                                    className={`w-40 border rounded-lg px-2 py-1.5 text-xs outline-none bg-white
                                      focus:border-[#006838] focus:ring-2 focus:ring-green-100
                                      ${record.city ? 'border-gray-300 text-gray-900' : 'border-dashed border-gray-300 text-gray-400'}`}
                                  >
                                    <option value="">Select division…</option>
                                    {divisionsOf(record.area).map((d: any) => (
                                      <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                  </select>
                                ) : (
                                  <span className="text-gray-300">—</span>
                                )}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap">
                                {record.latest_status === 'inactive' && (
                                  <span className="px-2 py-0.5 rounded-full bg-amber-100 text-red-400 text-xs font-medium">Inactive</span>
                                )}
                                {record.latest_status === 'deceased' && (
                                  <span className="px-2 py-0.5 rounded-full bg-red-100 text-red-700 text-xs font-medium">Deceased</span>
                                )}
                                {record.latest_status === 'retired' && (
                                  <span className="px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-xs font-medium">Retired</span>
                                )}
                                {(!record.latest_status || record.latest_status === 'active') && (
                                  <span className="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-xs font-medium">Active</span>
                                )}
                              </td>

                              <td className="px-3 py-2.5 border-b border-gray-100 text-right">
                                <button
                                  onClick={() => fetchSingleRecord(record.id)}
                                  className="px-3 py-1.5 text-xs font-medium whitespace-nowrap border border-gray-300 rounded-lg hover:bg-[#006838] hover:text-white hover:border-[#006838] transition-colors"
                                >
                                  View details
                                </button>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                </div>

                {/* Pagination */}
                {/* <div className="flex justify-between items-center mt-4">
                  <button
                    onClick={() => setCurrentPage(p => p - 1)}
                    disabled={currentPage === 1}
                    className="px-4 py-1 text-[0.8rem] border border-gray-300 rounded-md flex items-center disabled:opacity-50 disabled:cursor-not-allowed hover:bg-gray-100 transition-colors"
                  >
                    <ChevronLeft className="h-4 w-4 mr-2" /> Previous
                  </button>
                  <span className="text-[0.7rem]"> Page {currentPage} of {totalPages} </span>
                  <button
                    onClick={() => setCurrentPage(p => p + 1)}
                    disabled={currentPage === totalPages}
                    className="px-4 py-1 text-[0.8rem] border border-gray-300 rounded-md flex items-center disabled:opacity-50 disabled:cursor-not-allowed hover:bg-gray-100 transition-colors"
                  >
                    Next <ChevronRight className="h-4 w-4 ml-2" />
                  </button>
                </div> */}
                <div className="flex items-center justify-between mt-4">
                  <button
                    onClick={() => setCurrentPage(p => p - 1)}
                    disabled={currentPage === 1}
                    className="inline-flex items-center gap-1 px-4 py-2 text-xs font-medium border border-gray-300 rounded-lg
                              hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                  >
                    <ChevronLeft className="h-4 w-4" /> Previous
                  </button>

                  <span className="text-xs text-gray-500">
                    Page <b className="text-gray-900">{currentPage}</b> of {totalPages}
                  </span>

                  <button
                    onClick={() => setCurrentPage(p => p + 1)}
                    disabled={currentPage === totalPages}
                    className="inline-flex items-center gap-1 px-4 py-2 text-xs font-medium border border-gray-300 rounded-lg
                              hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                  >
                    Next <ChevronRight className="h-4 w-4" />
                  </button>
                </div>
              </>
            )}
      </div>

      {/* Detail view */}
      {selectedRecord && (
        <div className="bg-white rounded-lg shadow-lg p-6">

          {/* Detail/Edit header */}
          <div className="flex justify-between items-center mb-4">
            <div>
              <h2 className="text-xl font-bold">
                {isEditing ? 'Edit Record' : 'Record Details'}
              </h2>
              {
                isEditing &&
                !isSuperAdmin &&
                (
                  <p className="text-xs text-gray-400 mt-0.5 flex items-center gap-1">
                    <Lock className="h-3 w-3" /> Some fields are restricted to superadmin
                  </p>
                )
              }
            </div>
            <div className="flex gap-2">
              {!isEditing && isSuperAdmin && (
                <button
                  onClick={handleDeleteRecord}
                  className="px-4 py-2 text-sm font-medium text-red-600 border border-red-300 hover:bg-red-50 rounded-lg transition-colors"
                >
                  Delete
                </button>
              )}
              {!isEditing && (
                <button
                  onClick={openEdit}
                  className="px-4 py-2 text-sm font-medium text-white bg-[#006838] hover:bg-[#004d28] rounded-lg transition-colors"
                >
                  Edit Record
                </button>
              )}
              <button
                onClick={() => { setSelectedRecord(null); setIsEditing(false); setComments([]); }}
                className="px-4 py-2 text-sm border border-gray-300 rounded-md hover:bg-gray-100 transition-colors"
              >
                Close
              </button>
            </div>
          </div>

          {isEditing ? (
            /* ── Edit mode ── */
            <div>
              <div className="grid grid-cols-2 gap-4 text-[0.8rem]">

                {/* Restricted fields */}
                {([
                  { key: 'fno', label: 'Form No' },
                  { key: 'dob', label: 'Date of Birth' },
                  // { key: 'sname', label: 'Surname' },
                  // { key: 'nok', label: 'Next of Kin' },
                  // { key: 'relation', label: 'Relationship' },
                  // { key: 'nokno', label: 'NOK Phone' },
                ] as const).map(({ key, label }) => (
                  <div key={key} className="space-y-1">
                    <label className="font-medium text-gray-500 flex items-center gap-1">
                      {label}
                      {!isSuperAdmin && <Lock className="h-3 w-3 text-gray-400" />}
                    </label>
                    <input
                      value={editForm[key]?.toString() ?? ''}
                      disabled={!isSuperAdmin}
                      onChange={e => handleEditChange(key, e.target.value)}
                      className="w-full border border-gray-300 focus:border-[#006838] focus:ring-1 focus:ring-green-200 rounded-md px-3 py-1.5 text-sm outline-none transition-all disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed"
                    />
                  </div>
                ))}

                {/* Zone dropdown */}
                <div className="space-y-1">
                  <label className="font-medium text-gray-500"> Zone </label>
                  <select
                    value={editForm.zone ?? ''}
                    onChange={e => handleEditChange('zone', e.target.value)}
                    className="w-full border border-gray-300 focus:border-[#006838] rounded-md px-3 py-1.5 text-sm outline-none transition-all"
                  >
                    <option value=""> — Select Zone — </option>
                    {zones.map((z: any) => (
                      <option key={z.id} value={z.id}> {z.name} </option>
                    ))}
                  </select>
                </div>

                {/* Area dropdown */}
                <div className="space-y-1">
                  <label className="font-medium text-gray-500"> Area </label>
                  <select
                    value={editForm.area ?? ''}
                    onChange={e => handleEditChange('area', e.target.value)}
                    disabled={!filteredAreas.length}
                    className="w-full border border-gray-300 focus:border-[#006838] rounded-md px-3 py-1.5 text-sm outline-none transition-all disabled:bg-gray-100 disabled:cursor-not-allowed"
                  >
                    <option value="" > — Select Area — </option>
                    {filteredAreas.map((a: any) => (
                      <option key={a.id} value={a.id}> {a.name} </option>
                    ))}
                  </select>
                </div>

                {/* Division dropdown */}
                <div className="space-y-1">
                  <label className="font-medium text-gray-500"> Division </label>
                  <select
                    value={editForm.city ?? ''}
                    onChange={e => handleEditChange('city', e.target.value)}
                    disabled={!filteredDivisions.length}
                    className="w-full border border-gray-300 focus:border-[#006838] rounded-md px-3 py-1.5 text-sm outline-none transition-all disabled:bg-gray-100 disabled:cursor-not-allowed"
                  >
                    <option value=""> — Select Division — </option>
                    {filteredDivisions.map((d: any) => (
                      <option key={d.id} value={d.id}> {d.name} </option>
                    ))}
                  </select>
                </div>

                {/* Freely editable fields */}
                {([
                  { key: 'sname', label: 'Surname' },
                  { key: 'nok', label: 'Next of Kin' },
                  { key: 'relation', label: 'Relationship' },
                  { key: 'nokno', label: 'NOK Phone' },
                  { key: 'fname', label: 'First Name' },
                  { key: 'oname', label: 'Other Name' },
                  { key: 'address', label: 'Address' },
                  { key: 'phone', label: 'Phone' },
                  { key: 'nin', label: 'NIN' },
                  { key: 'sex', label: 'Sex' },
                  { key: 'servno', label: 'Service No' },
                  { key: 'position', label: 'Position' },
                  { key: 'enlisted', label: 'Date Enlisted' },
                  { key: 'rank', label: 'Rank' },
                  { key: 'qualification', label: 'Qualification' },
                ] as const).map(({ key, label }) => (
                  <div key={key} className="space-y-1">
                    <label className="font-medium text-gray-500"> {label} </label>
                    <input
                      value={editForm[key]?.toString() ?? ''}
                      onChange={e => handleEditChange(key, e.target.value)}
                      className="w-full border border-gray-300 focus:border-[#006838] focus:ring-1 focus:ring-green-200 rounded-md px-3 py-1.5 text-sm outline-none transition-all"
                    />
                  </div>
                ))}
              </div>
              {/* ── Biometrics inputs ── */}
              <div className="mt-6 pt-5 border-t border-gray-100">
                <div className="grid grid-cols-2 gap-4">

                  {/* Photo upload */}
                  <div className="space-y-2 cursor-not-allowed" aria-disabled={true}>
                    <label className="font-medium text-gray-500 text-[0.8rem]">Photo</label>
                    {(editForm as any).captured && (editForm as any).captured !== '' ? (
                      <div className="relative w-32 h-32 group">
                        <img
                          src={(editForm as any).captured}
                          alt="User photo"
                          className="w-32 h-32 object-cover rounded-lg border border-green-200"
                        />
                        <span
                          // onClick={ () => navigate('/admin/biometrics') }
                          className="absolute inset-0 flex items-center justify-center bg-black/40 opacity-0 group-hover:opacity-100 rounded-lg cursor-pointer transition-opacity"
                        >
                          <span className="text-white text-[11px] font-semibold">Change</span>
                        </span>
                      </div>
                    ) : (
                      <div
                        // onClick={ () => navigate('/admin/biometrics') }
                        className="flex flex-col items-center justify-center w-32 h-32 rounded-lg border-2 border-dashed border-gray-200 bg-gray-50 text-gray-400 gap-2 cursor-pointer hover:border-green-300 hover:bg-green-50 transition-colors"
                        aria-disabled={true}
                      >
                        <UserIcon className="w-10 h-10 opacity-30" />
                        <span className="text-[11px] text-center leading-tight">Click to upload photo</span>
                      </div>
                    )}
                  </div>

                  {/* Fingerprint scan */}
                  <div className="space-y-2 cursor-not-allowed" aria-disabled={true}>
                    <label className="font-medium text-gray-500 text-[0.8rem]">Fingerprint</label>
                    {(selectedRecord as any).fingerprint_template ? (
                      <div className="flex flex-col items-center justify-center w-32 h-32 rounded-lg border border-green-200 bg-green-50 gap-2">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" className="w-8 h-8 text-green-600">
                          <path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4" /><path d="M14 13.12c0 2.38 0 6.38-1 8.88" /><path d="M17.29 21.02c.12-.6.43-2.3.5-3.02" /><path d="M2 12a10 10 0 0 1 18-6" /><path d="M2 17c1 .5 2.5 1 4 1.5" /><path d="M20 13c.2 3-.3 6-2 8" /><path d="M7 13.87C6.37 17.64 5 19.96 5 22" /><path d="M7 7a5 5 0 0 1 9.33-2.5" /><path d="M12 6a6 6 0 0 1 6 6c0 .7-.04 1.37-.1 2" /><path d="M9 7.5A5.83 5.83 0 0 0 6.12 12" />
                        </svg>
                        <span className="text-[11px] font-semibold text-green-700">On record</span>
                        <button
                          type="button"
                          onClick={ () => navigate('/admin/biometrics') }
                          className="text-[10px] font-semibold text-[#006838] border border-green-300 hover:bg-green-100 px-2.5 py-0.5 rounded-md transition-colors"
                        >
                          Re-scan
                        </button>
                      </div>
                    ) : (
                      <div className="flex flex-col items-center justify-center w-32 h-32 rounded-lg border-2 border-dashed border-gray-200 bg-gray-50 text-gray-400 gap-2">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.5} strokeLinecap="round" strokeLinejoin="round" className="w-8 h-8 opacity-30">
                          <path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4" /><path d="M14 13.12c0 2.38 0 6.38-1 8.88" /><path d="M17.29 21.02c.12-.6.43-2.3.5-3.02" /><path d="M2 12a10 10 0 0 1 18-6" /><path d="M2 17c1 .5 2.5 1 4 1.5" /><path d="M20 13c.2 3-.3 6-2 8" /><path d="M7 13.87C6.37 17.64 5 19.96 5 22" /><path d="M7 7a5 5 0 0 1 9.33-2.5" /><path d="M12 6a6 6 0 0 1 6 6c0 .7-.04 1.37-.1 2" /><path d="M9 7.5A5.83 5.83 0 0 0 6.12 12" />
                        </svg>
                        <span className="text-[11px] text-center leading-tight">No fingerprint found</span>
                        <button
                          type="button"
                          onClick={ () => navigate('/admin/biometrics') }
                          className="text-[10px] font-semibold text-[#006838] border border-green-300 hover:bg-green-50 px-2.5 py-0.5 rounded-md transition-colors"
                        >
                          Scan
                        </button>
                      </div>
                    )}
                  </div>

                </div>
              </div>

              {/* Save / Cancel */}
              <div className="flex justify-end gap-3 mt-6">
                <button
                  onClick={() => setIsEditing(false)}
                  className="px-5 py-2 text-sm font-medium text-gray-700 border border-gray-300 hover:bg-gray-50 rounded-lg transition-colors"
                >
                  Cancel
                </button>
                <button
                  onClick={handleSave}
                  disabled={saving}
                  className="flex items-center gap-2 px-5 py-2 text-sm font-semibold text-white bg-[#006838] hover:bg-[#004d28] disabled:opacity-50 disabled:cursor-not-allowed rounded-lg transition-colors"
                >
                  {saving && <Loader2 className="h-4 w-4 animate-spin" />}
                  {saving ? 'Saving…' : 'Save Changes'}
                </button>
              </div>
            </div>
          ) : (
            /* ── Read-only mode ── */
            <>
              {/* ── Photo section ── */}
              <div className="mt-6 pt-5 mb-6 border-t border-gray-100">
                {selectedRecord.captured && selectedRecord.captured !== '' ? (
                  // <img
                  //   src={selectedRecord.captured}
                  //   alt="User photo"
                  //   className="w-32 h-32 object-cover rounded-lg border border-green-200"
                  // />
                  <div className="flex flex-col items-center justify-center w-32 h-32 rounded-lg border border-gray-200 bg-gray-50 text-gray-300">
                    <UserIcon className="w-14 h-14" />
                  </div>
                ) : (
                  <div className="flex flex-col items-center justify-center w-32 h-32 rounded-lg border border-gray-200 bg-gray-50 text-gray-300">
                    <UserIcon className="w-14 h-14" />
                  </div>
                )}
              </div>
              <div className="grid grid-cols-2 gap-4 text-[0.8rem]">
                {Object.entries(fieldLabels).map(([key, label]) => (
                  <div key={key} className="space-y-1">
                    <div className="font-medium text-gray-500"> {label} </div>
                    <div> {renderFieldValue(key, selectedRecord)} </div>
                  </div>
                ))}
              </div>

            </>
          )}

           <div className="mt-6 pt-5 border-t border-gray-100">
            <h3 className="font-semibold mb-3">Comments</h3>

            <div className="flex flex-wrap gap-2 mb-4">
              <select
                value={newStatus}
                onChange={e => setNewStatus(e.target.value)}
                className="border border-gray-300 rounded-md px-2 py-1.5 text-sm"
              >
                <option value="">No status change</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="retired">Retired</option>
                <option value="deceased">Deceased</option>
              </select>

              <input
                value={newComment}
                onChange={e => setNewComment(e.target.value)}
                onKeyDown={e => e.key === 'Enter' && addComment()}
                placeholder="Add a comment…"
                className="flex-1 min-w-[200px] border border-gray-300 rounded-md px-3 py-1.5 text-sm outline-none focus:border-[#006838]"
              />

              <button
                onClick={addComment}
                disabled={!newComment.trim()}
                className="px-4 py-1.5 bg-[#006838] text-white rounded-md text-sm disabled:opacity-50"
              >
                Add
              </button>
            </div>

            {comments.length === 0 ? (
              <p className="text-xs text-gray-400">No comments yet.</p>
            ) : (
              comments.map(c => (
                <div key={c.id} className="text-xs border-b border-gray-100 py-2">
                  <span className="font-medium">{c.author ?? 'Admin'}</span>
                  {c.status && (
                    <span className="ml-2 px-2 py-0.5 rounded-full bg-gray-100 capitalize">{c.status}</span>
                  )}
                  <span className="ml-2 text-gray-400">{new Date(c.created_at).toLocaleString()}</span>
                  <p className="mt-1 text-sm text-gray-800">{c.body}</p>
                </div>
              ))
            )}
          </div>
        </div>
      )}
      {showImport && <PersonnelImportModal onClose={() => setShowImport(false)} onDone={fetchRecords} />}
    </div>
  );
}

export default BiodataDisplay;