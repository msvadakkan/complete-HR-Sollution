/* hr-portal/js/api.js — Frontend API client */
const API = (() => {
  const BASE = 'api/index.php';

  async function call(action, data = null) {
    const url  = `${BASE}?action=${action}`;
    const opts = { credentials: 'same-origin' };
    if (data !== null) {
      opts.method  = 'POST';
      opts.headers = { 'Content-Type': 'application/json' };
      opts.body    = JSON.stringify(data);
    }
    let res, json;
    try {
      res  = await fetch(url, opts);
      json = await res.json();
    } catch (e) {
      throw new Error('Network error. Is the server running?');
    }
    if (!json.ok) throw new Error(json.error || 'Request failed');
    return json;
  }

  // ── Auth ────────────────────────────────────────────────────
  const getSession    = ()         => call('session');
  const loginEmployee = (id, pw)   => call('login_employee', { id, password: pw });
  const loginAdmin    = (pw)       => call('login_admin',    { password: pw });
  const logout        = ()         => call('logout', {});

  // ── Facilities ──────────────────────────────────────────────
  const getFacilities   = ()           => call('get_facilities');
  const addFacility     = (name, lic)  => call('add_facility',    { name, license: lic });
  const updateFacility  = (id, n, l)   => call('update_facility', { id, name: n, license: l });
  const deleteFacility  = (id)         => call('delete_facility', { id });

  // ── Employees ───────────────────────────────────────────────
  const getEmployees   = ()           => call('get_employees');
  const getMe          = ()           => call('get_me');
  const addEmployee    = (d)          => call('add_employee',    d);
  const updateEmployee = (id, d)      => call('update_employee', { id, ...d });
  const deleteEmployee = (id)         => call('delete_employee', { id });
  const resignEmployee = (id)         => call('resign_employee', { id });

  // ── Leaves ──────────────────────────────────────────────────
  const getLeaves    = (empId = null) => call('get_leaves',    empId ? { employee_id: empId } : {});
  const addLeave     = (d)            => call('add_leave',     d);
  const approveLeave = (id)           => call('approve_leave', { id });
  const declineLeave = (id)           => call('decline_leave', { id });

  // ── Onboarding ──────────────────────────────────────────────
  const getOnboardings       = ()          => call('get_onboardings');
  const createOnboarding     = (d)         => call('create_onboarding',      d);
  const updateOnboarding     = (id, d)     => call('update_onboarding',      { id, ...d });
  const deleteOnboarding     = (id)        => call('delete_onboarding',      { id });
  const getOnboardingTasks   = (recId)     => call('get_onboarding_tasks',   { record_id: recId });
  const toggleOnboardingTask = (id, done)  => call('toggle_onboarding_task', { id, done });
  const addOnboardingTask    = (d)         => call('add_onboarding_task',    d);
  const deleteOnboardingTask = (id)        => call('delete_onboarding_task', { id });

  // ── Offboarding ──────────────────────────────────────────────
  const getOffboardings       = ()         => call('get_offboardings');
  const createOffboarding     = (d)        => call('create_offboarding',      d);
  const updateOffboarding     = (id, d)    => call('update_offboarding',      { id, ...d });
  const deleteOffboarding     = (id)       => call('delete_offboarding',      { id });
  const getOffboardingTasks   = (recId)    => call('get_offboarding_tasks',   { record_id: recId });
  const toggleOffboardingTask = (id, done) => call('toggle_offboarding_task', { id, done });
  const addOffboardingTask    = (d)        => call('add_offboarding_task',    d);
  const deleteOffboardingTask = (id)       => call('delete_offboarding_task', { id });

  // UAE Gratuity Calculator (Federal Decree-Law No. 33 of 2021)
  function calcGratuity(joinDateStr, lastDayStr, basicSalary) {
    if (!joinDateStr || !lastDayStr || !basicSalary) return 0;
    const join    = new Date(joinDateStr + 'T00:00:00');
    const last    = new Date(lastDayStr  + 'T00:00:00');
    const days    = (last - join) / 86400000;
    if (days < 365) return 0;
    const years   = days / 365;
    const daily   = parseFloat(basicSalary) / 30;
    let gratuity;
    if (years <= 5) {
      gratuity = 21 * daily * years;
    } else {
      gratuity = (21 * daily * 5) + (30 * daily * (years - 5));
    }
    const cap = parseFloat(basicSalary) * 24;
    return Math.min(Math.round(gratuity * 100) / 100, cap);
  }

  // ── Payroll ─────────────────────────────────────────────────
  const getPayroll    = (empId = null) => call('get_payroll',    empId ? { employee_id: empId } : {});
  const addPayroll    = (d)            => call('add_payroll',    d);
  const updatePayroll = (id, d)        => call('update_payroll', { id, ...d });
  const deletePayroll = (id)           => call('delete_payroll', { id });

  // ── Company Documents ────────────────────────────────────────
  const getCompanyDocs   = ()      => call('get_company_docs');
  const addCompanyDoc    = (d)     => call('add_company_doc',    d);
  const updateCompanyDoc = (id, d) => call('update_company_doc', { id, ...d });
  const deleteCompanyDoc = (id)    => call('delete_company_doc', { id });
  async function uploadCompanyDoc(docId, file) {
    const fd = new FormData();
    fd.append('doc_id', docId);
    fd.append('file', file);
    const res  = await fetch(`${BASE}?action=upload_company_doc`, { method: 'POST', credentials: 'same-origin', body: fd });
    const json = await res.json();
    if (!json.ok) throw new Error(json.error || 'Upload failed');
    return json;
  }

  // ── Expiry & Stats ──────────────────────────────────────────
  const getExpiringDocs = (days = 90) => call('get_expiring_docs', { days });
  const getStats        = ()          => call('get_stats');

  // ── Utilities ───────────────────────────────────────────────
  function fmtDate(str) {
    if (!str) return '—';
    const d = new Date(str.length === 10 ? str + 'T00:00:00' : str);
    return isNaN(d) ? str : d.toLocaleDateString('en-GB', { day:'2-digit', month:'short', year:'numeric' });
  }
  function fmtDateTime(str) {
    if (!str) return '—';
    const d = new Date(str);
    return isNaN(d) ? str : d.toLocaleDateString('en-GB', { day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit' });
  }
  function initials(name) {
    return (name || '?').split(' ').map(w => w[0]).join('').slice(0, 2).toUpperCase();
  }
  function calcLeaveBalance(joinDateStr, leaves) {
    let entitlement = 0, monthsService = 0;
    if (joinDateStr) {
      const join  = new Date(joinDateStr + 'T00:00:00');
      const today = new Date();
      if (today > join) {
        const totalMonths = (today.getFullYear() - join.getFullYear()) * 12 + (today.getMonth() - join.getMonth());
        monthsService = Math.max(0, totalMonths);
        const years = Math.floor(monthsService / 12);
        const remM  = monthsService % 12;
        entitlement  = years >= 1 ? years * 30 + Math.floor(remM * 2.5) : Math.floor(monthsService * 2.5);
      }
    }
    const taken = (leaves || []).filter(l => l.status === 'approved').reduce((s, l) => {
      if (!l.start_date || !l.rejoin_date) return s;
      const d = Math.round((new Date(l.rejoin_date + 'T00:00:00') - new Date(l.start_date + 'T00:00:00')) / 86400000);
      return s + (d > 0 ? d : 0);
    }, 0);
    return { entitlement, taken, remaining: Math.max(0, entitlement - taken), monthsService };
  }

  function fmtAED(n) {
    return 'AED ' + parseFloat(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function fmtPeriod(str) {
    if (!str) return '—';
    const [y, m] = str.split('-');
    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    return (months[+m - 1] || m) + ' ' + y;
  }

  function showToast(msg, type = 'error') {
    let t = document.getElementById('_toast');
    if (!t) {
      t = document.createElement('div');
      t.id = '_toast';
      t.style.cssText = 'position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:10px;font-size:13.5px;font-weight:600;z-index:9999;box-shadow:0 6px 24px rgba(0,0,0,0.15);transition:opacity .3s;max-width:320px';
      document.body.appendChild(t);
    }
    t.textContent = msg;
    t.style.background = type === 'success' ? '#27ae60' : type === 'warning' ? '#e67e22' : '#e74c3c';
    t.style.color = '#fff';
    t.style.opacity = '1';
    clearTimeout(t._timer);
    t._timer = setTimeout(() => { t.style.opacity = '0'; }, 3500);
  }

  // ── Generic wrappers (used by new Scheduling pages) ─────────────
  // Returns {success:true, ...fields} or {success:false, error:msg} — never throws.
  const get = async (action, params = '') => {
    try {
      let json;
      if (params) {
        const res = await fetch(`${BASE}?action=${action}&${params}`, { credentials: 'same-origin' });
        json = await res.json();
        if (!json.ok) throw new Error(json.error || 'Request failed');
      } else {
        json = await call(action);
      }
      return { success: true, ...json };
    } catch(e) { return { success: false, error: e.message }; }
  };
  const post = async (action, data = {}) => {
    try { const json = await call(action, data); return { success: true, ...json }; }
    catch(e) { return { success: false, error: e.message }; }
  };
  const checkAuth = async () => {
    try { const r = await call('session'); return r.session || null; }
    catch { return null; }
  };

  return {
    getSession, loginEmployee, loginAdmin, logout,
    getFacilities, addFacility, updateFacility, deleteFacility,
    getEmployees, getMe, addEmployee, updateEmployee, deleteEmployee, resignEmployee,
    getLeaves, addLeave, approveLeave, declineLeave,
    getOnboardings, createOnboarding, updateOnboarding, deleteOnboarding,
    getOnboardingTasks, toggleOnboardingTask, addOnboardingTask, deleteOnboardingTask,
    getOffboardings, createOffboarding, updateOffboarding, deleteOffboarding,
    getOffboardingTasks, toggleOffboardingTask, addOffboardingTask, deleteOffboardingTask,
    getPayroll, addPayroll, updatePayroll, deletePayroll,
    getCompanyDocs, addCompanyDoc, updateCompanyDoc, deleteCompanyDoc, uploadCompanyDoc,
    getExpiringDocs, getStats,
    get, post, checkAuth,
    fmtDate, fmtDateTime, fmtAED, fmtPeriod, initials, showToast, calcLeaveBalance, calcGratuity,
  };
})();
