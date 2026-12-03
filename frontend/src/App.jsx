import { useEffect, useState } from 'react'
import { api } from './api.js'

export default function App() {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)
  const [view, setView] = useState('overview')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  async function loadUser() {
    try {
      const current = (await api.get('me.php')).user
      setUser(current)
      setView(current.role === 'it_staff' ? 'overview' : 'claim')
    } catch { setUser(null) }
    finally { setLoading(false) }
  }
  useEffect(() => { loadUser() }, [])

  async function logout() {
    await api.post('logout.php', {})
    setUser(null)
  }

  if (loading) return <div className="page-loading">Loading LibreWiFi...</div>
  if (!user) return <Auth onLogin={(u) => { setUser(u); setView(u.role === 'it_staff' ? 'overview' : 'claim') }} />

  const staff = user.role === 'it_staff'
  return (
    <div className="app">
      <aside className="sidebar">
        <Brand />
        <nav>
          {staff && <NavItem icon="▦" label="Overview" active={view === 'overview'} onClick={() => setView('overview')} />}
          <NavItem icon="◷" label="Daily voucher" active={view === 'claim'} onClick={() => setView('claim')} />
          {staff && <NavItem icon="⌖" label="Hotspots" active={view === 'hotspots'} onClick={() => setView('hotspots')} />}
          <NavItem icon="▤" label="Vouchers" active={view === 'vouchers'} onClick={() => setView('vouchers')} />
          <NavItem icon="⌁" label="Usage sessions" active={view === 'sessions'} onClick={() => setView('sessions')} />
        </nav>
        <div className="profile"><span>{user.full_name[0]}</span><div><strong>{user.full_name}</strong><small>{staff ? 'IT Staff' : 'Resident'}</small></div><button onClick={logout}>Logout</button></div>
      </aside>
      <main className="main">
        <div className="topbar"><div><span className="crumb">TANAW /</span><strong>{viewTitle(view)}</strong></div><div className="topbar-meta"><span className="live-dot" />LIVE DATA<span className="top-avatar">{user.full_name[0]}</span></div></div>
        {error && <button className="alert error" onClick={() => setError('')}>{error}</button>}
        {notice && <button className="alert success" onClick={() => setNotice('')}>{notice}</button>}
        {staff && view === 'overview' && <Overview setError={setError} />}
        {view === 'claim' && <Claim staff={staff} setError={setError} setNotice={setNotice} />}
        {staff && view === 'hotspots' && <Hotspots setError={setError} setNotice={setNotice} />}
        {view === 'vouchers' && <Vouchers staff={staff} setError={setError} setNotice={setNotice} />}
        {view === 'sessions' && <Sessions staff={staff} setError={setError} setNotice={setNotice} />}
      </main>
    </div>
  )
}

function Brand() {
  return <div className="brand"><span>W</span><div><strong>LibreWiFi</strong><small>Tanaw</small></div></div>
}
function NavItem({ icon, label, active, onClick }) {
  return <button className={active ? 'nav active' : 'nav'} onClick={onClick}><span>{icon}</span>{label}</button>
}
function viewTitle(view) {
  return { overview: 'Overview', claim: 'Daily voucher', hotspots: 'Hotspots', vouchers: 'Vouchers', sessions: 'Usage sessions' }[view]
}

function Auth({ onLogin }) {
  const [register, setRegister] = useState(false)
  const [error, setError] = useState('')
  const [form, setForm] = useState({ full_name: '', email: '', password: '' })
  const demoAccounts = [
    { role: 'IT Staff', email: 'staff@tanaw.test', password: 'demo1234' },
    { role: 'Resident', email: 'ana@tanaw.test', password: 'demo1234' },
  ]
  async function submit(e) {
    e.preventDefault()
    setError('')
    try {
      const data = await api.post(register ? 'register.php' : 'login.php', register ? form : { email: form.email, password: form.password })
      onLogin(data.user)
    } catch (e) { setError(e.message) }
  }
  return (
    <main className="auth-page"><section className="auth-card">
      <Brand /><h1>{register ? 'Create resident account' : 'Welcome back'}</h1>
      <p>{register ? 'Claim one free Wi-Fi voucher each day.' : 'Sign in to LibreWiFi Tanaw.'}</p>
      {error && <div className="alert error">{error}</div>}
      <form onSubmit={submit}>
        {register && <label>Full name<input value={form.full_name} onChange={(e) => setForm({ ...form, full_name: e.target.value })} required /></label>}
        <label>Email<input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} placeholder="ana@tanaw.test" required /></label>
        <label>Password<input type="password" minLength={register ? 8 : undefined} value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} placeholder="demo1234" required /></label>
        <button className="primary" type="submit">{register ? 'Create account' : 'Sign in'}</button>
        <button className="text" type="button" onClick={() => { setRegister(!register); setError('') }}>{register ? 'Back to sign in' : 'Create resident account'}</button>
      </form>
      {!register && <section className="demo-accounts" aria-label="Test accounts">
        <h2>Test accounts</h2>
        <p>Sample accounts for checking each role. Passwords are demo-only.</p>
        {demoAccounts.map((account) => <button className="demo-account" type="button" key={account.role} onClick={() => setForm({ ...form, email: account.email, password: account.password })}>
          <strong>{account.role}</strong><span>{account.email}</span><span>Password: {account.password}</span>
        </button>)}
      </section>}
    </section></main>
  )
}

function Page({ title, subtitle, children }) {
  return <section className="page"><header><p className="eyebrow">LIBREWIFI TANAW</p><h1>{title}</h1>{subtitle && <p className="subtitle">{subtitle}</p>}</header>{children}</section>
}

function Overview({ setError }) {
  const [data, setData] = useState(null)
  const [failed, setFailed] = useState(false)
  useEffect(() => {
    Promise.all([
      api.get('dashboard.php'),
      api.get('hotspots.php?usage=1'),
      api.get('sessions.php?limit=5'),
    ]).then(([dashboard, usage, sessions]) => setData({ dashboard, usage: usage.data, sessions: sessions.data }))
      .catch((e) => { setFailed(true); setError(e.message) })
  }, [setError])
  if (!data && failed) return <Page title="Overview" subtitle="Could not load live dashboard data."><div className="card">Check the API connection and try again.</div></Page>
  if (!data) return <Page title="Overview"><div className="card">Loading dashboard...</div></Page>
  const maxMinutes = Math.max(1, ...data.usage.map((row) => Number(row.total_minutes)))
  return <Page title="Overview" subtitle="Performance, access, and hotspot activity">
    <div className="stats">
      {[
        ['RESIDENTS', data.dashboard.residents, 'Registered accounts', '↗'],
        ['ACTIVE HOTSPOTS', `${data.dashboard.active_hotspots}/${data.dashboard.hotspots}`, 'Locations online', '⌖'],
        ['VOUCHERS ISSUED', data.dashboard.vouchers, 'Daily access passes', '▤'],
        ['USAGE SESSIONS', data.dashboard.sessions, 'Recorded connections', '⌁'],
      ].map(([label, value, note, icon]) => <article className="stat" key={label}><div className="stat-top"><small>{label}</small><span>{icon}</span></div><strong>{value}</strong><p>{note}</p></article>)}
    </div>
    <div className="dashboard-grid">
      <section className="panel ledger">
        <div className="panel-heading"><div><h2>Signal ledger</h2><p>Current system activity</p></div><span className="panel-mark">+</span></div>
        <Metric label="Active hotspots" value={data.dashboard.active_hotspots} detail={`of ${data.dashboard.hotspots} locations`} />
        <Metric label="Total vouchers" value={data.dashboard.vouchers} detail="Issued to residents" />
        <Metric label="Usage sessions" value={data.dashboard.sessions} detail="Across all hotspots" />
        <Metric label="Recent activity" value={data.sessions.length} detail="Latest records loaded" />
      </section>
      <section className="panel usage-chart">
        <div className="panel-heading"><div><h2>Minutes by hotspot</h2><p>Accumulated recorded usage</p></div><span className="chart-period">ALL TIME⌄</span></div>
        <div className="bar-chart">
          {data.usage.map((row) => <div className="bar-column" key={row.id} title={`${row.name}: ${row.total_minutes} minutes`}>
            <div className="bar-value">{row.total_minutes}</div>
            <div className="bar-track"><div className="bar" style={{ height: `${Math.max(3, (Number(row.total_minutes) / maxMinutes) * 100)}%` }} /></div>
            <small>{row.name}</small>
          </div>)}
          {!data.usage.length && <p className="chart-empty">No hotspot data yet.</p>}
        </div>
        <div className="chart-foot"><span>Minutes</span><span>{data.usage.reduce((sum, row) => sum + Number(row.total_minutes), 0)} min total</span></div>
      </section>
      <section className="panel hotspot-panel">
        <div className="panel-heading"><div><h2>Hotspot status</h2><p>Location availability</p></div><span className="live-tag">LIVE</span></div>
        {data.usage.map((row) => <div className="hotspot-row" key={row.id}><span className={`status-light ${row.status}`} /><div><strong>{row.name}</strong><small>{row.location}</small></div><span className="status-text">{row.status}</span></div>)}
      </section>
      <section className="insight-card">
        <span className="insight-label">✦ DAILY FAIR-USE RULE</span>
        <h2>One voucher.<br />60 minutes.<br />Fair access for everyone.</h2>
        <p>Residents can claim one voucher each day. Sessions stop when their allowance runs out.</p>
        <div className="insight-meter"><i /><i /><i /><i /><i /><i /><i /></div>
      </section>
      <section className="panel recent-panel">
        <div className="panel-heading"><div><h2>Recent sessions</h2><p>Latest activity from the network</p></div></div>
        {data.sessions.map((session) => <div className="recent-row" key={session.id}><span className="recent-icon">⌁</span><div><strong>{session.hotspot_name}</strong><small>{session.resident_name} · {String(session.start_time).slice(0, 16)}</small></div><span className="recent-minutes">{session.minutes_used} min</span></div>)}
        {!data.sessions.length && <p className="chart-empty">No sessions recorded yet.</p>}
      </section>
    </div>
  </Page>
}

function Metric({ label, value, detail }) {
  return <div className="metric"><span className="metric-dot" /><div><small>{label}</small><strong>{value}</strong><span>{detail}</span></div></div>
}

function Claim({ staff, setError, setNotice }) {
  const [claim, setClaim] = useState(null)
  async function load() { try { setClaim(await api.get('claim.php')) } catch (e) { setError(e.message) } }
  useEffect(() => { if (!staff) load() }, [staff])
  async function claimVoucher() { setError(''); try { await api.post('claim.php', {}); setNotice('Voucher claimed successfully.'); load() } catch (e) { setError(e.message); load() } }
  if (staff) return <Page title="Daily voucher" subtitle="Residents claim vouchers from their own accounts." />
  if (!claim) return <Page title="Daily voucher"><div className="card">Loading voucher status...</div></Page>
  return <Page title="Daily voucher" subtitle={`Allowance for ${claim.date}`}>
    {claim.voucher ? <div className="voucher-card"><small>YOUR VOUCHER</small><strong>{claim.voucher.code}</strong><div><span>{claim.voucher.minutes_left} minutes left</span><span>Expires {String(claim.voucher.expiry).slice(0, 16)}</span></div></div>
      : <div className="card empty"><h2>No voucher claimed today</h2><p>Your daily allowance is 60 minutes.</p><button className="primary" onClick={claimVoucher}>Claim today's voucher</button></div>}
  </Page>
}

function Hotspots({ setError, setNotice }) {
  const [rows, setRows] = useState([])
  const [form, setForm] = useState({ name: '', location: '', status: 'active' })
  const [editing, setEditing] = useState(null)
  async function load() { try { setRows((await api.get('hotspots.php?limit=100')).data || []) } catch (e) { setError(e.message) } }
  useEffect(() => { load() }, [])
  async function submit(e) { e.preventDefault(); setError(''); try { if (editing) await api.put(`hotspots.php?id=${editing}`, form); else await api.post('hotspots.php', form); setEditing(null); setForm({ name: '', location: '', status: 'active' }); setNotice(editing ? 'Hotspot updated.' : 'Hotspot created.'); load() } catch (e) { setError(e.message) } }
  async function remove(id) { if (!confirm('Delete this hotspot?')) return; try { await api.del(`hotspots.php?id=${id}`); setNotice('Hotspot deleted.'); load() } catch (e) { setError(e.message) } }
  function edit(row) { setEditing(row.id); setForm({ name: row.name, location: row.location, status: row.status }) }
  return <Page title="Hotspots" subtitle="Manage public Wi-Fi locations">
    <form className="inline-form" onSubmit={submit}><input required placeholder="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /><input required placeholder="Location" value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} /><select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}><option>active</option><option>inactive</option><option>maintenance</option></select><button className="primary">{editing ? 'Save' : 'Add'}</button>{editing && <button type="button" className="secondary" onClick={() => { setEditing(null); setForm({ name: '', location: '', status: 'active' }) }}>Cancel</button>}</form>
    <Table columns={['Name', 'Location', 'Status', 'Actions']} rows={rows.map((r) => [r.name, r.location, <Status key={r.id} value={r.status} />, <span className="actions" key={r.id}><button onClick={() => edit(r)}>Edit</button><button onClick={() => remove(r.id)}>Delete</button></span>])} />
  </Page>
}

function Vouchers({ staff, setError, setNotice }) {
  const [rows, setRows] = useState([])
  const [residents, setResidents] = useState([])
  const [form, setForm] = useState({ resident_id: '', minutes: 60, expiry: '', status: 'active' })
  async function load() { try { setRows((await api.get('vouchers.php?limit=100')).data || []); if (staff) setResidents((await api.get('residents.php?limit=100')).data || []) } catch (e) { setError(e.message) } }
  useEffect(() => { load() }, [staff])
  async function submit(e) { e.preventDefault(); setError(''); try { await api.post('vouchers.php', { ...form, resident_id: Number(form.resident_id), minutes: Number(form.minutes) }); setNotice('Voucher created.'); setForm({ resident_id: '', minutes: 60, expiry: '', status: 'active' }); load() } catch (e) { setError(e.message) } }
  async function remove(id) { if (!confirm('Delete this voucher?')) return; try { await api.del(`vouchers.php?id=${id}`); setNotice('Voucher deleted.'); load() } catch (e) { setError(e.message) } }
  return <Page title="Vouchers" subtitle="Daily vouchers and remaining allowance">
    {staff && <form className="inline-form" onSubmit={submit}><select required value={form.resident_id} onChange={(e) => setForm({ ...form, resident_id: e.target.value })}><option value="">Resident</option>{residents.map((r) => <option key={r.id} value={r.id}>{r.full_name}</option>)}</select><input type="number" min="1" max="1440" value={form.minutes} onChange={(e) => setForm({ ...form, minutes: e.target.value })} /><input type="datetime-local" value={form.expiry} onChange={(e) => setForm({ ...form, expiry: e.target.value ? e.target.value.replace('T', ' ') + ':00' : '' })} /><select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}><option>active</option><option>expired</option><option>revoked</option></select><button className="primary">Create</button></form>}
    <Table columns={['Code', 'Resident', 'Claim date', 'Used', 'Left', 'Status', ...(staff ? ['Actions'] : [])]} rows={rows.map((r) => [r.code, r.resident_name, r.claim_date, `${r.used_minutes}/${r.minutes}`, r.minutes_left, <Status key={r.id} value={r.status} />, ...(staff ? [<button key={r.id} onClick={() => remove(r.id)}>Delete</button>] : [])])} />
  </Page>
}

function Sessions({ staff, setError, setNotice }) {
  const [rows, setRows] = useState([])
  const [hotspots, setHotspots] = useState([])
  const [vouchers, setVouchers] = useState([])
  const [form, setForm] = useState({ voucher_id: '', hotspot_id: '', minutes_used: 0, status: 'ended' })
  async function load() { try { setRows((await api.get('sessions.php?limit=100')).data || []); setHotspots((await api.get('hotspots.php?limit=100')).data || []); setVouchers((await api.get('vouchers.php?limit=100')).data || []) } catch (e) { setError(e.message) } }
  useEffect(() => { load() }, [])
  async function submit(e) { e.preventDefault(); setError(''); try { await api.post('sessions.php', { ...form, voucher_id: Number(form.voucher_id), hotspot_id: Number(form.hotspot_id), minutes_used: Number(form.minutes_used) }); setNotice('Session recorded.'); load() } catch (e) { setError(e.message) } }
  async function remove(id) { if (!confirm('Delete this session?')) return; try { await api.del(`sessions.php?id=${id}`); setNotice('Session deleted.'); load() } catch (e) { setError(e.message) } }
  return <Page title="Usage sessions" subtitle="Record and review Wi-Fi sessions">
    <form className="inline-form" onSubmit={submit}><select required value={form.voucher_id} onChange={(e) => setForm({ ...form, voucher_id: e.target.value })}><option value="">Voucher</option>{vouchers.map((v) => <option key={v.id} value={v.id}>{v.code}</option>)}</select><select required value={form.hotspot_id} onChange={(e) => setForm({ ...form, hotspot_id: e.target.value })}><option value="">Hotspot</option>{hotspots.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}</select><input type="number" min="0" max="1440" value={form.minutes_used} onChange={(e) => setForm({ ...form, minutes_used: e.target.value })} /><select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}><option>ended</option><option>active</option></select><button className="primary">Record</button></form>
    <Table columns={['Voucher', 'Resident', 'Hotspot', 'Minutes', 'Started', 'Status', ...(staff ? ['Actions'] : [])]} rows={rows.map((r) => [r.voucher_code, r.resident_name, r.hotspot_name, r.minutes_used, r.start_time, <Status key={r.id} value={r.status} />, ...(staff ? [<button key={r.id} onClick={() => remove(r.id)}>Delete</button>] : [])])} />
  </Page>
}

function Status({ value }) { return <span className={`status ${value}`}>{value}</span> }
function Table({ columns, rows }) {
  return <div className="table-wrap"><table><thead><tr>{columns.map((c) => <th key={c}>{c}</th>)}</tr></thead><tbody>{rows.length ? rows.map((row, i) => <tr key={i}>{row.map((cell, j) => <td key={j}>{cell}</td>)}</tr>) : <tr><td className="empty-row" colSpan={columns.length}>No records found</td></tr>}</tbody></table></div>
}
