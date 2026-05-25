import React, { useEffect, useState, useRef } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { employeesAPI, documentsAPI } from '../../services/api';
import LoadingSpinner from '../../components/Common/LoadingSpinner';

/* ── Document type configuration ───────────────────────────────────────────── */
const DOC_CONFIG = {
  driving_license: {
    label: 'Driving License', icon: '🪪',
    fields: [
      { key: 'document_number', label: 'License Number',  type: 'text', required: true },
      { key: 'expiry_date',     label: 'Expiry Date',     type: 'date', required: true },
    ],
    hasFile: true, hasExpiry: true, supportsNA: false,
  },
  passport: {
    label: 'Passport', icon: '📘',
    fields: [
      { key: 'document_number', label: 'Passport Number', type: 'text', required: true },
      { key: 'expiry_date',     label: 'Expiry Date',     type: 'date', required: true },
    ],
    hasFile: true, hasExpiry: true, supportsNA: false,
  },
  ssn_card: {
    label: 'SSN Card', icon: '🔢',
    fields: [
      { key: 'document_number', label: 'Last 4 digits of SSN', type: 'text',
        required: true, maxLength: 4, pattern: '[0-9]{4}', placeholder: 'e.g. 1234' },
    ],
    hasFile: true, hasExpiry: false, supportsNA: false, noAlert: true,
  },
  visa_copy: {
    label: 'Visa Copy', icon: '✈️',
    fields: [
      { key: 'document_number', label: 'Visa Type',   type: 'text', required: true, placeholder: 'e.g. F-1, H-1B' },
      { key: 'expiry_date',     label: 'Expiry Date', type: 'date', required: true },
    ],
    hasFile: true, hasExpiry: true, supportsNA: false,
  },
  i20_certificate: {
    label: 'I-20 Certificate', icon: '🎓',
    fields: [
      { key: 'document_number', label: 'SEVIS Number', type: 'text', required: true },
      // No expiry date for I-20
    ],
    hasFile: true, hasExpiry: false, supportsNA: false, noAlert: true,
  },
  i94: {
    label: 'I-94', icon: '📋',
    fields: [
      { key: 'document_number', label: 'I-94 Number', type: 'text', required: true },
      // No expiry date for I-94
    ],
    hasFile: true, hasExpiry: false, supportsNA: true, noAlert: true,
  },
  company_joining: {
    label: 'Company Joining', icon: '🏢',
    fields: [
      { key: 'expiry_date', label: 'Joining Date', type: 'date', required: true },
    ],
    hasFile: true, fileLabel: 'Offer Letter', hasExpiry: false, supportsNA: false, noAlert: true,
  },
};

const DOC_ORDER = ['driving_license','passport','ssn_card','visa_copy','i20_certificate','i94','company_joining'];

export default function EmployeeDocuments() {
  const { id }   = useParams();
  const navigate = useNavigate();

  const [employee, setEmployee] = useState(null);
  const [docs,     setDocs]     = useState({});
  const [loading,  setLoading]  = useState(true);
  const [error,    setError]    = useState('');

  useEffect(() => {
    Promise.all([employeesAPI.get(id), documentsAPI.list(id)])
      .then(([empRes, docRes]) => {
        setEmployee(empRes.data.data.employee);
        setDocs(docRes.data.data.documents);
      })
      .catch(() => setError('Failed to load employee data.'))
      .finally(() => setLoading(false));
  }, [id]);

  function handleDocSaved(docType, updatedGrouped) {
    setDocs((prev) => ({ ...prev, [docType]: updatedGrouped }));
  }

  if (loading) return <LoadingSpinner fullPage />;
  if (error)   return <div className="text-center py-16 text-red-600">{error}</div>;

  const totalDocs    = DOC_ORDER.length;
  const uploadedDocs = DOC_ORDER.filter((t) => {
    const d = docs[t];
    return d?.current?.status === 'uploaded' || d?.current?.is_not_applicable;
  }).length;
  const pct = Math.round((uploadedDocs / totalDocs) * 100);

  return (
    <div className="max-w-4xl mx-auto space-y-5">
      {/* Employee header */}
      <div className="bg-white rounded-xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center gap-4">
        <div className="flex items-center gap-3 flex-1">
          <div className="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center text-sm font-bold text-blue-700 shrink-0">
            {employee.first_name[0]}{employee.last_name[0]}
          </div>
          <div>
            <h2 className="font-semibold text-slate-800">{employee.first_name} {employee.last_name}</h2>
            <p className="text-xs text-slate-500">{employee.email} · {employee.category.replace('_',' ')}</p>
          </div>
        </div>
        <div className="flex items-center gap-4 shrink-0">
          <div className="text-right">
            <p className="text-2xl font-bold text-slate-800">{pct}%</p>
            <p className="text-xs text-slate-500">{uploadedDocs}/{totalDocs} complete</p>
          </div>
          <button onClick={() => navigate(`/employees/${id}`)}
            className="text-slate-500 hover:text-slate-700 text-sm">Profile →</button>
        </div>
      </div>

      {/* Progress bar */}
      <div className="h-2.5 bg-slate-200 rounded-full overflow-hidden">
        <div className={`h-full rounded-full progress-bar ${pct===100?'bg-green-500':pct>=50?'bg-yellow-500':'bg-red-400'}`}
          style={{ width: `${pct}%` }} />
      </div>

      {/* Document cards */}
      {DOC_ORDER.map((docType) => (
        <DocumentCard
          key={docType}
          employeeId={Number(id)}
          docType={docType}
          config={DOC_CONFIG[docType]}
          grouped={docs[docType] || { current: null, history: [] }}
          onSaved={(updated) => handleDocSaved(docType, updated)}
        />
      ))}

      {uploadedDocs === totalDocs && (
        <div className="bg-green-50 border border-green-200 text-green-700 rounded-xl p-5 text-center">
          <p className="text-xl mb-1">🎉</p>
          <p className="font-semibold">All documents complete!</p>
        </div>
      )}
    </div>
  );
}

/* ── Individual document card ──────────────────────────────────────────────── */
function DocumentCard({ employeeId, docType, config, grouped, onSaved }) {
  const current   = grouped?.current  || null;
  const history   = grouped?.history  || [];
  const isUploaded   = current?.status === 'uploaded' || current?.is_not_applicable;
  const isNA         = !!current?.is_not_applicable;
  const expStatus    = current?.expiry_status || 'no_expiry';

  const [expanded,   setExpanded]   = useState(false);
  const [showHistory, setShowHistory] = useState(false);
  const [formData,   setFormData]   = useState({});
  const [markNA,     setMarkNA]     = useState(false);
  const [file,       setFile]       = useState(null);
  const [loading,    setLoading]    = useState(false);
  const [success,    setSuccess]    = useState('');
  const [formErrors, setFormErrors] = useState({});
  const [saveError,  setSaveError]  = useState('');
  const fileRef = useRef();

  // Populate form from current doc
  useEffect(() => {
    if (!current) return;
    const init = {};
    config.fields.forEach((f) => { init[f.key] = current[f.key] || (f.key === 'expiry_date' ? current.expiry_date : current.document_number) || ''; });
    // Fix: map expiry_date from doc
    if (config.fields.find(f => f.key === 'expiry_date')) init['expiry_date'] = current.expiry_date || '';
    if (config.fields.find(f => f.key === 'document_number')) init['document_number'] = current.document_number || '';
    setFormData(init);
    setMarkNA(!!current.is_not_applicable);
  }, [current, config]);

  function validateForm() {
    if (markNA) return {};
    const errs = {};
    config.fields.forEach((f) => {
      if (f.required && !formData[f.key]?.trim()) {
        errs[f.key] = `${f.label} is required.`;
      }
      if (f.key === 'document_number' && docType === 'ssn_card') {
        const val = formData[f.key] || '';
        if (!/^\d{4}$/.test(val)) errs[f.key] = 'Enter exactly the last 4 digits.';
      }
    });
    if (config.hasFile && !file && !current?.file_path) {
      errs['file'] = `${config.fileLabel || 'Document file'} is required.`;
    }
    return errs;
  }

  async function handleSave(e) {
    e.preventDefault();
    setSaveError('');
    setSuccess('');

    const errs = validateForm();
    if (Object.keys(errs).length) { setFormErrors(errs); return; }

    setLoading(true);
    try {
      const fd = new FormData();
      fd.append('employee_id',      String(employeeId));
      fd.append('document_type',    docType);
      fd.append('is_not_applicable', markNA ? '1' : '0');

      if (!markNA) {
        const numField = config.fields.find((f) => f.key === 'document_number');
        const expField = config.fields.find((f) => f.key === 'expiry_date');
        if (numField) fd.append('document_number', formData['document_number'] || '');
        if (expField) fd.append('expiry_date',     formData['expiry_date']     || '');
        if (file)     fd.append('document_file',   file);
      }

      await documentsAPI.upload(fd);

      // Re-fetch the grouped docs for this type
      const { data } = await import('../../services/api').then(m =>
        m.documentsAPI.list(employeeId)
      );
      onSaved(data.data.documents[docType] || { current: null, history: [] });

      setSuccess('Saved successfully!');
      setFile(null);
      setFormErrors({});
      if (fileRef.current) fileRef.current.value = '';
      setTimeout(() => { setSuccess(''); setExpanded(false); }, 2000);
    } catch (err) {
      setSaveError(err.response?.data?.message || 'Failed to save. Please try again.');
    } finally {
      setLoading(false);
    }
  }

  // Status colors
  let borderColor = 'border-slate-200';
  let statusIcon  = '⏳'; let statusText = 'Pending'; let statusCls = 'bg-red-100 text-red-700';

  if (isNA) {
    borderColor = 'border-slate-300'; statusIcon = 'N/A'; statusText = 'Not Applicable'; statusCls = 'bg-slate-100 text-slate-600';
  } else if (isUploaded) {
    if (expStatus === 'expired')       { borderColor = 'border-red-300';    statusIcon = '✗'; statusText = 'Expired';      statusCls = 'bg-red-100 text-red-700'; }
    else if (expStatus === 'critical') { borderColor = 'border-orange-300'; statusIcon = '⚠'; statusText = 'Expiring Soon'; statusCls = 'bg-orange-100 text-orange-700'; }
    else if (expStatus === 'warning')  { borderColor = 'border-yellow-300'; statusIcon = '⚠'; statusText = 'Expiring 60d'; statusCls = 'bg-yellow-100 text-yellow-700'; }
    else                               { borderColor = 'border-green-300';  statusIcon = '✓'; statusText = 'Valid';        statusCls = 'bg-green-100 text-green-700'; }
  }

  return (
    <div className={`bg-white rounded-xl border-2 ${borderColor} overflow-hidden`}>
      {/* Header row */}
      <div className="flex items-center gap-3 px-5 py-4 cursor-pointer hover:bg-slate-50"
        onClick={() => setExpanded(!expanded)}>
        <span className="text-xl shrink-0">{config.icon}</span>
        <div className="flex-1 min-w-0">
          <p className="font-medium text-slate-800">{config.label}</p>
          {current?.document_number && !isNA && (
            <p className="text-xs text-slate-500 mt-0.5">
              {docType === 'ssn_card' ? `SSN: ****${current.document_number}` : current.document_number}
            </p>
          )}
          {current?.expiry_date && !config.noAlert && !isNA && (
            <p className={`text-xs mt-0.5 ${expStatus==='expired'?'text-red-600':expStatus==='critical'?'text-orange-600':'text-slate-500'}`}>
              {docType === 'company_joining' ? `Joined: ${current.expiry_date}` : `Expires: ${current.expiry_date}`}
            </p>
          )}
          {docType === 'company_joining' && current?.expiry_date && (
            <p className="text-xs text-slate-500 mt-0.5">Joined: {current.expiry_date}</p>
          )}
        </div>
        <div className="flex items-center gap-2 shrink-0">
          {/* Preview button */}
          {current?.file_path && (
            <a href={documentsAPI.previewUrl(current.id)} target="_blank" rel="noreferrer"
              onClick={(e) => e.stopPropagation()}
              className="text-xs text-blue-600 hover:text-blue-800 font-medium px-2 py-1 rounded hover:bg-blue-50">
              Preview
            </a>
          )}
          {/* History badge */}
          {history.length > 0 && (
            <button onClick={(e) => { e.stopPropagation(); setShowHistory(!showHistory); }}
              className="text-xs text-slate-500 hover:text-slate-700 px-2 py-1 rounded hover:bg-slate-100">
              History ({history.length})
            </button>
          )}
          <span className={`px-2.5 py-1 rounded-full text-xs font-semibold ${statusCls}`}>
            {statusIcon} {statusText}
          </span>
          <span className="text-slate-400 text-sm">{expanded ? '▲' : '▼'}</span>
        </div>
      </div>

      {/* History timeline */}
      {showHistory && history.length > 0 && (
        <div className="px-5 pb-3 border-t border-slate-100 bg-slate-50">
          <p className="text-xs font-semibold text-slate-500 uppercase tracking-wider pt-3 mb-2">Document History</p>
          <div className="space-y-2">
            {history.map((h) => (
              <div key={h.id} className="flex items-center gap-3 text-xs text-slate-600 bg-white rounded-lg px-3 py-2 border border-slate-200">
                <span className="text-slate-400">v{h.version}</span>
                {h.document_number && <span>{docType==='ssn_card' ? `****${h.document_number}` : h.document_number}</span>}
                {h.expiry_date && !DOC_CONFIG[docType]?.noAlert && (
                  <span className="text-slate-400">Exp: {h.expiry_date}</span>
                )}
                <span className="text-slate-400 ml-auto">{h.created_at?.split('T')[0] || h.created_at?.split(' ')[0]}</span>
                {h.file_path && (
                  <a href={documentsAPI.previewUrl(h.id)} target="_blank" rel="noreferrer"
                    className="text-blue-600 hover:underline">Preview</a>
                )}
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Upload / edit form */}
      {expanded && (
        <form onSubmit={handleSave} className="px-5 pb-5 pt-1 border-t border-slate-100 space-y-4">

          {/* N/A toggle */}
          {config.supportsNA && (
            <div className="flex items-center gap-2 mt-4">
              <input id={`na-${docType}`} type="checkbox" checked={markNA}
                onChange={(e) => { setMarkNA(e.target.checked); setFormErrors({}); }}
                className="w-4 h-4 accent-blue-600" />
              <label htmlFor={`na-${docType}`} className="text-sm text-slate-700">
                Mark as <strong>Not Applicable</strong>
              </label>
            </div>
          )}

          {!markNA && (
            <>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
                {config.fields.map((field) => (
                  <div key={field.key}>
                    <label className="block text-xs font-medium text-slate-600 mb-1">
                      {field.label} {field.required && <span className="text-red-500">*</span>}
                    </label>
                    <input
                      type={field.type}
                      value={formData[field.key] || ''}
                      onChange={(e) => {
                        let val = e.target.value;
                        if (docType === 'ssn_card' && field.key === 'document_number') {
                          val = val.replace(/\D/g, '').slice(0, 4);
                        }
                        setFormData((p) => ({ ...p, [field.key]: val }));
                        setFormErrors((p) => ({ ...p, [field.key]: '' }));
                      }}
                      placeholder={field.placeholder || ''}
                      maxLength={field.maxLength}
                      className={`w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500
                        ${formErrors[field.key] ? 'border-red-400 bg-red-50' : 'border-slate-300'}`}
                    />
                    {formErrors[field.key] && (
                      <p className="text-red-600 text-xs mt-1">{formErrors[field.key]}</p>
                    )}
                  </div>
                ))}
              </div>

              {/* File upload */}
              {config.hasFile && (
                <div>
                  <label className="block text-xs font-medium text-slate-600 mb-1">
                    {config.fileLabel || 'Document File'}
                    {!current?.file_path && <span className="text-red-500 ml-1">*</span>}
                    <span className="text-slate-400 ml-1">(PDF / JPG / PNG, max 20 MB)</span>
                  </label>

                  {/* Existing file */}
                  {current?.file_path && (
                    <div className="flex items-center gap-3 text-xs bg-green-50 border border-green-200 text-green-700 rounded-lg px-3 py-2 mb-2">
                      <span>✓ {current.file_name || 'Uploaded file'}</span>
                      <a href={documentsAPI.previewUrl(current.id)} target="_blank" rel="noreferrer"
                        className="underline hover:text-green-900">Preview</a>
                      <a href={documentsAPI.downloadUrl(current.id)} target="_blank" rel="noreferrer"
                        className="underline hover:text-green-900">Download</a>
                      <span className="ml-auto text-green-600 font-medium">Re-upload below to update →</span>
                    </div>
                  )}

                  <div className="drop-zone rounded-lg p-4 text-center cursor-pointer"
                    onClick={() => fileRef.current?.click()}>
                    {file
                      ? <p className="text-sm text-blue-600 font-medium">{file.name} <span className="text-slate-400 font-normal">({(file.size/1024/1024).toFixed(1)} MB)</span></p>
                      : <p className="text-sm text-slate-400">Click to select or drag & drop</p>}
                  </div>
                  <input ref={fileRef} type="file" accept=".pdf,.jpg,.jpeg,.png"
                    className="hidden"
                    onChange={(e) => {
                      const f = e.target.files[0] || null;
                      if (f && f.size > 20 * 1024 * 1024) {
                        setFormErrors((p) => ({ ...p, file: `File too large (${(f.size/1024/1024).toFixed(1)} MB). Maximum allowed size is 20 MB.` }));
                        e.target.value = '';
                      } else {
                        setFile(f);
                        setFormErrors((p) => ({ ...p, file: '' }));
                      }
                    }} />
                  {formErrors.file && <p className="text-red-600 text-xs mt-1">{formErrors.file}</p>}
                </div>
              )}
            </>
          )}

          {saveError && <p className="text-red-600 text-sm bg-red-50 px-3 py-2 rounded-lg">{saveError}</p>}
          {success   && <p className="text-green-600 text-sm bg-green-50 px-3 py-2 rounded-lg">{success}</p>}

          <div className="flex gap-3">
            <button type="button" onClick={() => { setExpanded(false); setFormErrors({}); setSaveError(''); }}
              className="flex-1 border border-slate-300 text-slate-600 py-2 rounded-lg text-sm hover:bg-slate-50">
              Cancel
            </button>
            <button type="submit" disabled={loading}
              className="flex-1 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2">
              {loading
                ? <><div className="w-4 h-4 border-2 border-white border-t-transparent rounded-full spinner"/>Saving…</>
                : isUploaded ? 'Re-upload / Update' : 'Save Document'}
            </button>
          </div>
        </form>
      )}
    </div>
  );
}
