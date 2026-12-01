import PageHelp from "@/components/PageHelp";
import StatusBadge from "@/components/StatusBadge";
import { formatMoney as currency } from "@/lib/display-values.mjs";
import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from "react";
import { Link as RouterLink } from "react-router-dom";
import { useStateContext } from "@/contexts/ContextProvider";
import { useTheme } from "@/contexts/theme-context";
import { canVisit } from "@/lib/permissions";
function Link({ to, children, ...props }) {
  const { user } = useStateContext();
  return canVisit(user, to) ? <RouterLink to={to} {...props}>{children}</RouterLink> : <div {...props}>{children}</div>;
}
import { FormProvider, useForm } from "react-hook-form";
import { ResponsiveContainer, AreaChart, Area, XAxis, YAxis, CartesianGrid, Tooltip, BarChart, Bar } from "recharts";
import { Activity, ArrowDownLeft, ArrowUpRight, Banknote, CalendarDays, CarFront, ChevronRight, CreditCard, Landmark, CircleCheck, Clock3, FileClock, KeyRound, RefreshCw, ShieldCheck, Wallet, Wrench, TriangleAlert } from "lucide-react";
import axiosClient from "@/axios-client";
import DateRange from "@/components/forms/DateRange";
import "@/styles/operations-dashboard.css";
const refs = { rentals: "/active-rental-management/manage", bookings: "/booking-management/manage", returns: "/return-management/manage", finance: "/reports/financial", invoices: "/invoice-management/manage", deposits: "/deposit-refund-management/manage", fleet: "/register-vehicle-management/manage", maintenance: "/maintenance-management/manage", documents: "/vehicle-document-management/manage" };
function Empty({ children }) { return <div className="ops-empty"><CircleCheck size={24} strokeWidth={1.4} /><p>{children}</p></div>; }
function Panel({ title, subtitle, to, children, className = "" }) { return <section className={`ops-panel ${className}`}><div className="ops-panel-head"><div><h2>{title}</h2>{subtitle && <p>{subtitle}</p>}</div>{to && <Link to={to} className="ops-text-link">View all <ArrowUpRight size={14} /></Link>}</div>{children}</section>; }
function Sparkline({ values }) { const max = Math.max(...values, 1); return <svg className="ops-spark" viewBox="0 0 120 32" aria-hidden="true"><polyline points={values.map((v, i) => `${i * 120 / Math.max(1, values.length - 1)},${30 - v / max * 27}`).join(" ")} fill="none" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" /></svg>; }
function OperationalCard({ icon: Icon, label, value, detail, to, tone, children }) { return <Link to={to} className={`ops-kpi ${tone || ""}`}><div className="ops-kpi-top"><span className="ops-icon"><Icon size={18} /></span><ArrowUpRight size={15} className="ops-arrow" /></div><div className="ops-kpi-value">{value}</div><h2>{label}</h2><p>{detail}</p>{children}</Link>; }
function Queue({ rows, returns = false }) { return rows.length ? <div className="ops-queue">{rows.map(row => <Link key={row.id} to={`${returns ? refs.rentals : refs.bookings}?open=${row.id}`}><span className={`ops-queue-icon ${row.overdue ? "is-overdue" : ""}`}>{returns ? <ArrowDownLeft size={17} /> : <ArrowUpRight size={17} />}</span><div><strong>{row.customer}</strong><span>{row.vehicle} <i>·</i> {row.branch}</span><small>{returns ? row.rental_number : row.booking_code}{row.staff ? ` · ${row.staff}` : ""}</small></div><div className="ops-queue-time"><strong>{(row.expected_return_at || row.pickup_at).slice(11,16)}</strong><span>{(row.expected_return_at || row.pickup_at).slice(0,10)}</span>{row.overdue || !returns ? <StatusBadge value={row.overdue ? "Overdue" : row.status} /> : <small>Expected return</small>}</div><ChevronRight size={14} /></Link>)}</div> : <Empty>{returns ? "No vehicles currently out on rental." : "No upcoming confirmed pickups."}</Empty>; }
const motionQuery = "(prefers-reduced-motion: reduce)";
const getReducedMotion = () => window.matchMedia(motionQuery).matches;
function subscribeToMotion(callback) {
  const media = window.matchMedia(motionQuery);
  media.addEventListener("change", callback);
  return () => media.removeEventListener("change", callback);
}

function AnimatedCount({ value, enabled }) {
  const [display, setDisplay] = useState(enabled ? 0 : value);
  const latest = useRef(enabled ? 0 : value);
  useEffect(() => {
    if (!enabled) return;
    const from = latest.current;
    const started = performance.now();
    let frameId;
    const tick = now => {
      const progress = Math.min(1, (now - started) / 300);
      const current = Math.round(from + (value - from) * (1 - (1 - progress) ** 3));
      latest.current = current;
      setDisplay(current);
      if (progress < 1) frameId = requestAnimationFrame(tick);
    };
    frameId = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(frameId);
  }, [enabled, value]);
  return <><span className="sr-only">{value}</span><span aria-hidden="true">{enabled ? display : value}</span></>;
}

const paymentMethods = {
  cash: { label: "Cash", Icon: Banknote },
  card: { label: "Card", Icon: CreditCard },
  bank_transfer: { label: "Bank transfer", Icon: Landmark },
};

function DashboardShortcuts() {
  const { user } = useStateContext();
  const shortcuts = [
    [refs.bookings, CalendarDays, "Bookings & availability"],
    [refs.rentals, KeyRound, "Rental handover"],
    [refs.returns, ArrowDownLeft, "Vehicle returns"],
    ["/payment-management/manage", Wallet, "Payments"],
  ].filter(([path]) => canVisit(user, path));
  return shortcuts.length > 0 && <nav className="ops-quick-actions" aria-label="Quick actions">
    {shortcuts.map(([path, Icon, label]) => <RouterLink key={path} to={path}><Icon size={16} aria-hidden="true" />{label}<ArrowUpRight size={13} aria-hidden="true" /></RouterLink>)}
  </nav>;
}

export default function Dashboard() {
  const { preferences } = useTheme();
  const reducedMotion = useSyncExternalStore(subscribeToMotion, getReducedMotion);
  const animate = !reducedMotion && preferences.motion !== "reduced" && preferences.animationIntensity !== "none";
  const methods = useForm({ defaultValues: { from: "", to: "", branch_id: null } });
  const { reset } = methods;
  const [data,setData] = useState(null),[busy,setBusy]=useState(true),[error,setError]=useState("");
  const pending=useRef(null);
  const load=useCallback(async values=>{pending.current?.abort();const request=new AbortController();pending.current=request;setBusy(true);setError("");try{const{data:result}=await axiosClient.post('/dashboard_overview',values,{signal:request.signal});if(!request.signal.aborted){setData(result.data);reset({...result.data.filters,branch_id:result.data.filters.branch_id??null});}}catch(e){if(!request.signal.aborted)setError(e.response?.data?.message||'Unable to refresh the dashboard.');}finally{if(!request.signal.aborted)setBusy(false);}},[reset]);
  useEffect(()=>{const request=new AbortController();pending.current=request;axiosClient.post('/dashboard_overview',{}, {signal:request.signal}).then(({data:result})=>{if(!request.signal.aborted){setData(result.data);reset({...result.data.filters,branch_id:result.data.filters.branch_id??null});}}).catch(e=>{if(!request.signal.aborted)setError(e.response?.data?.message||'Unable to load the dashboard.');}).finally(()=>{if(!request.signal.aborted)setBusy(false);});return()=>{request.abort();pending.current?.abort();};},[reset]);
  const c=data?.current,p=data?.period,a=data?.analytics;
  const financial=p?[["Invoice revenue",p['Recognized Revenue'],a.previous?.revenue,"Issued invoices, excluding tax",KeyRound,"revenue"],["Rental collections",p['Rental Cash Received'],a.previous?.cash,"Booking advances + invoice payments",Wallet,"cash"],["Outstanding balance",c.outstanding_balance,null,`${c.outstanding_invoices} invoices awaiting settlement`,FileClock,"balance"]]:[];
  const statusColors=['var(--primary)','var(--chart-2)','var(--chart-3)','var(--chart-4)','var(--chart-5)'];
  const ring=data?.fleet_status?.map((s,i)=>{const start=data.fleet_status.slice(0,i).reduce((sum,item)=>sum+Number(item.value),0);return `${statusColors[i%5]} ${c.fleet_total?start/c.fleet_total*100:0}% ${c.fleet_total?(start+Number(s.value))/c.fleet_total*100:0}%`;}).join(',');
  const rented = Number(data?.fleet_status?.find(status => status.name === "Rented")?.value ?? 0);
  const utilisation = c?.fleet_total ? Math.round(100 * rented / c.fleet_total) : null;
  const attention=c && data?.visibility?.operations !== false ?[["Overdue rentals",c.overdue_rentals,refs.returns,true],["Returns pending review",a.pending_reviews,refs.returns,false],["Vehicles need inspection",a.inspection_vehicles,refs.fleet,false],["Expired documents",c.expired_documents,refs.documents,true],["Documents expire in 30 days",c.expiring_documents,refs.documents,false],["Maintenance scheduled",c.scheduled_maintenance,refs.maintenance,false]]:[];
  return <div className="ops-dashboard" aria-busy={busy}>
    <div className="ops-breadcrumb">Overview <ChevronRight size={12} /> Operations dashboard</div>
    <header className="ops-heading"><div><div className="ops-eyebrow"><span /> LIVE OPERATIONS</div><div className="page-title-with-help"><h1>Operations dashboard</h1><PageHelp /></div><p>A clear view of your rentals, fleet and financial position.</p></div></header>
    <DashboardShortcuts />
    <FormProvider {...methods}><form className="ops-filter" onSubmit={event=>{void methods.handleSubmit(values=>load(values))(event);}}><div className="ops-filter-title"><CalendarDays size={18}/><span>Reporting period<small>Financial charts & rental analytics</small></span></div><div className="ops-period"><label htmlFor="dashboard_period">Date range</label><DateRange id="dashboard_period" aria-label="Reporting date range" disabled={busy}/></div><button type="submit" className="ops-refresh" disabled={busy} title="Refresh dashboard" aria-label="Refresh dashboard"><RefreshCw size={17} className={busy?'animate-spin':''}/><span>Refresh</span></button></form></FormProvider>
    {error&&<div role="alert" className="form-alert p-4 mb-5">{error} {data&&'Previously loaded figures are shown below.'}</div>}
    {!data&&busy&&<div className="ops-skeleton" role="status" aria-label="Loading dashboard"><div/><div/><div/><div/><div className="ops-skeleton-wide"/></div>}
    {data&&<>{data.visibility && !data.visibility.operations && !data.visibility.finance && <Empty>No dashboard sections have been assigned to your account. Contact your administrator.</Empty>}<div className="ops-summary-line"><span><Clock3 size={13}/> As of {data.installation_branch ? `${data.installation_branch} · ` : ""}{data.as_of} · {data.timezone}</span><span>Operational figures are current; financial figures follow your selected period.</span></div>
      {data.visibility?.operations !== false && (<div className="ops-kpis"><OperationalCard icon={KeyRound} label="Active rentals" value={<AnimatedCount value={c.active_rentals} enabled={animate} />} detail="Vehicles currently with customers" to={refs.rentals}><div className="ops-kpi-footer"><span className="ops-dot"/> {c.active_rentals ? 'Live availability blocks in place' : 'Ready for your next handover'}</div></OperationalCard>
      <OperationalCard icon={CalendarDays} label="Today’s bookings" value={<AnimatedCount value={a.today_bookings} enabled={animate} />} detail="Confirmed pickups scheduled today" to={refs.bookings}><div className="ops-kpi-footer"><strong>{c.confirmed_bookings}</strong> confirmed reservations still open</div></OperationalCard>
      <OperationalCard icon={CarFront} label="Vehicles available" value={<><AnimatedCount value={c.available_vehicles} enabled={animate} /><small> / {c.fleet_total}</small></>} detail="Operational & calendar availability" to={refs.fleet}><div className="ops-availability"><span style={{width:`${c.fleet_total?c.available_vehicles/c.fleet_total*100:0}%`}}/></div><div className="ops-kpi-footer">{c.fleet_total-c.available_vehicles} reserved or operationally unavailable</div></OperationalCard>
      <OperationalCard icon={Clock3} label="Returns due today" value={<AnimatedCount value={a.today_returns} enabled={animate} />} detail={`${c.upcoming_returns} expected in the next 7 days`} to={refs.returns} tone={c.overdue_rentals?'is-urgent':''}><div className="ops-kpi-footer">{c.overdue_rentals?<><TriangleAlert size={13}/><strong>{c.overdue_rentals} overdue</strong> · needs follow-up</>:<><CircleCheck size={13}/> No overdue rentals</>}</div></OperationalCard></div>)}
      {data.visibility?.finance !== false && (<div className="ops-financial-kpis">{financial.map(([label,value,previous,detail,Icon,key])=>{const delta=previous>0&&value!=null&&Number.isFinite(Number(value))?(Number(value)-Number(previous))/Number(previous)*100:null;return <Link to={key==='balance'?refs.invoices:refs.finance} key={key} className="ops-money-card"><div className="ops-money-heading"><span>{label}</span><Icon size={17}/></div><strong>{currency(value)}</strong><p>{detail}</p><div className="ops-money-foot">{previous!==null?<><span className={delta!==null?'ops-comparison':''}>{delta!==null?`${delta>0?'+':''}${delta.toFixed(1)}% vs previous period`:'No previous-period activity'}</span><Sparkline values={data.daily.map(d=>Number(d[key]||0))}/></>:<span className="ops-badge">Current receivable · all issued dates</span>}</div></Link>;})}</div>)}
      <div className="ops-analytics-grid">{data.visibility?.finance !== false && (<Panel title="Revenue & collections" subtitle={`${data.filters.from} — ${data.filters.to} · LKR`} to={refs.finance} className="ops-revenue-panel"><div className="ops-chart-legend"><span><i/>Invoice revenue</span><span><i/>Rental cash collected</span></div>{data.daily.some(d=>d.revenue||d.cash)?<div className="ops-revenue-chart" role="img" aria-label="Actual daily invoice revenue and rental collections"><ResponsiveContainer width="100%" height="100%" initialDimension={{width:640,height:265}}><AreaChart data={data.daily} margin={{left:-10,right:12,top:15,bottom:0}}><defs><linearGradient id="ops-revenue-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="var(--primary)" stopOpacity={.2}/><stop offset="100%" stopColor="var(--primary)" stopOpacity={.01}/></linearGradient></defs><CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="3 5"/><XAxis dataKey="date" tickFormatter={v=>v.slice(5)} tick={{fontSize:10,fill:'var(--muted-foreground)'}} axisLine={false} tickLine={false} minTickGap={32}/><YAxis tickFormatter={v=>v>=1000?`${v/1000}k`:v} tick={{fontSize:10,fill:'var(--muted-foreground)'}} axisLine={false} tickLine={false}/><Tooltip formatter={v=>currency(v)} contentStyle={{background:'var(--popover)',border:'1px solid var(--border)',borderRadius:10,color:'var(--foreground)'}}/><Area name="Invoice revenue" type="monotone" dataKey="revenue" stroke="var(--primary)" strokeWidth={2.5} fill="url(#ops-revenue-fill)" isAnimationActive={animate ? "auto" : false} animationDuration={320}/><Area name="Rental collections" type="monotone" dataKey="cash" stroke="var(--chart-2)" strokeWidth={2} fill="none" isAnimationActive={animate ? "auto" : false} animationDuration={320}/></AreaChart></ResponsiveContainer></div>:<Empty>No invoices or rental receipts in this period.</Empty>}<div className="ops-chart-foot"><span><strong>{p.invoices_issued}</strong> issued invoices</span><span>Tax {currency(p.Tax)}</span><span>Deposits excluded</span></div></Panel>)}
      {data.visibility?.operations !== false && (<Panel title="Fleet at a glance" subtitle="Current operational status" to={refs.fleet}><div className="ops-donut-wrap"><div className="ops-donut" style={{background:ring?`conic-gradient(${ring})`:'var(--muted)'}} role="img" aria-label={`${c.fleet_total} vehicles by operational status`}><div><strong>{c.fleet_total}</strong><span>Total fleet</span></div></div></div><ul className="ops-fleet-legend">{data.fleet_status.map((s,i)=><li key={s.name}><span><i style={{background:statusColors[i%5]}}/><StatusBadge value={s.name} /></span><strong>{s.value}</strong></li>)}</ul><p className="ops-panel-note">Available now additionally excludes reservations and active calendar blocks.</p>{utilisation !== null && <p className="ops-panel-note"><strong>{utilisation}% currently rented</strong> · {rented} of {c.fleet_total} registered vehicles</p>}</Panel>)}</div>
      <div className="ops-secondary-grid">{data.visibility?.operations !== false && (<Panel title="Booking rhythm" subtitle="Scheduled pickups in the selected period" to={refs.bookings}>{a.booking_trend.length?<div className="ops-bar-chart" role="img" aria-label="Bookings by scheduled pickup date"><ResponsiveContainer width="100%" height="100%" initialDimension={{width:400,height:150}}><BarChart data={a.booking_trend}><XAxis dataKey="date" tickFormatter={v=>v.slice(5)} axisLine={false} tickLine={false} tick={{fontSize:10,fill:'var(--muted-foreground)'}}/><Tooltip contentStyle={{background:'var(--popover)',borderColor:'var(--border)',borderRadius:8}}/><Bar dataKey="bookings" fill="var(--primary)" radius={[4,4,0,0]} maxBarSize={28} isAnimationActive={animate ? "auto" : false} animationDuration={320}/></BarChart></ResponsiveContainer></div>:<Empty>No scheduled pickups in this period.</Empty>}<div className="ops-chart-foot">{a.rental_status.length?a.rental_status.map(s=><span key={s.name}>{s.value} {s.name.toLowerCase()} rentals started</span>):'No rental starts recorded in this period.'}</div></Panel>)}
      {data.visibility?.operations !== false && (<Panel title="Attention required" subtitle="Prioritized operational follow-up"><div className="ops-attention">{attention.filter(([,count])=>count>0).map(([label,count,to,urgent])=><Link key={label} to={to}><span className={urgent?'ops-attention-icon danger':'ops-attention-icon'}>{urgent?<TriangleAlert size={15}/>:<FileClock size={15}/>}</span><span>{label}</span><strong>{count}</strong><ChevronRight size={13}/></Link>)}{!attention.some(([,count])=>count>0)&&<Empty>No operational alerts at the moment.</Empty>}</div></Panel>)}
      {data.visibility?.finance !== false && (<Panel title="Security deposits" subtitle="Customer funds · separate liability" to={refs.deposits}><div className="ops-deposit"><span className="ops-icon"><ShieldCheck size={20}/></span><strong>{currency(c.deposit_held)}</strong><p>Currently held across rentals</p><div><span>Held on completed rentals</span><strong>{currency(c.completed_deposit_unsettled)}</strong></div><small>{c.completed_deposit_count} completed rentals await settlement review. Refunds are never automatic.</small></div></Panel>)}</div>
      <div className="ops-queues-grid">{data.visibility?.operations !== false && (<Panel title="Upcoming pickups" subtitle="Next confirmed reservations" to={refs.bookings}><Queue rows={a.pickups}/></Panel>)}{data.visibility?.operations !== false && (<Panel title="Expected returns" subtitle="Earliest active returns · overdue first" to={refs.returns}><Queue rows={a.returns} returns/></Panel>)}</div>
      <div className="ops-bottom-grid">{data.visibility?.operations !== false && (<Panel title="Recent activity" subtitle="Latest recorded operations · branch scope" to="/reports/rental_history"><div className="ops-activity">{a.activity.length?a.activity.map((item,i)=><Link to={item.path} key={`${item.reference}-${item.kind}`}><span className="ops-activity-marker"><Activity size={14}/></span><div><strong>{item.kind}<small>{item.reference}</small></strong><p>{item.description}</p><time>{item.at||'Timestamp unavailable'}</time></div>{i===0&&<span className="ops-badge">Latest</span>}<ChevronRight size={13}/></Link>):<Empty>No operational activity recorded yet.</Empty>}</div></Panel>)}
      {data.visibility?.operations !== false && (<Panel title="Most rented vehicles" subtitle="Rental starts in the selected period" to="/reports/vehicle_utilization"><div className="ops-top-vehicles">{a.top_vehicles.length?a.top_vehicles.map((v,i)=><Link to={refs.fleet} key={v.id}><span className="ops-rank">{String(i+1).padStart(2,'0')}</span><CarFront size={20}/><div><strong>{v.vehicle}</strong><div className="ops-vehicle-bar"><span style={{width:`${v.trips/a.top_vehicles[0].trips*100}%`}}/></div></div><span><strong>{v.trips}</strong> trips</span></Link>):<Empty>Rental history will appear here as vehicles go out.</Empty>}</div><div className="ops-maintenance-note"><Wrench size={17}/><div><strong>{c.active_maintenance} active maintenance jobs</strong><p>{c.scheduled_maintenance} scheduled · inspection and cleaning statuses remain separate.</p></div></div></Panel>)}</div>
      <div className="ops-queues-grid">
        {data.visibility?.operations !== false && <Panel title="Booking status" subtitle="By scheduled pickup in the selected period" to={refs.bookings}>
          {a.booking_status?.length ? <ul className="ops-metric-list">{a.booking_status.map(status => <li key={status.name}><StatusBadge value={status.name} /><strong>{status.total}</strong></li>)}</ul> : <Empty>No bookings in this period.</Empty>}
        </Panel>}
        {data.visibility?.finance !== false && <Panel title="Payment methods" subtitle="Rental collections in the selected period" to="/payment-management/manage">
          {data.payment_methods?.length ? <ul className="ops-metric-list">{data.payment_methods.map(row => {
            const { label, Icon } = paymentMethods[row.method] ?? { label: row.method, Icon: Wallet };
            return <li key={row.method}><span><Icon size={15} aria-hidden="true" />{label}</span><strong>{currency(row.amount)}</strong></li>;
          })}</ul> : <Empty>No rental payments in this period.</Empty>}
        </Panel>}
      </div>
      <footer className="ops-dashboard-footer"><ShieldCheck size={13}/> Financial records use stored pricing. Deposits are never counted as rental income.<span>Last refresh {data.as_of.slice(11)}</span></footer>
    </>}
  </div>;
}
