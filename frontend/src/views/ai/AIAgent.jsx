import { useId, useLayoutEffect, useRef, useState } from "react";
import { ArrowDown, ArrowUp, Bot, History, Plus } from "lucide-react";
import { Link } from "react-router-dom";
import RegistryForm from "./RegistryForm";
import ReportInsights from "./ReportInsights";
import PageHelp from "@/components/PageHelp";
import AgentReportInputs from "./AgentReportInputs";
import AgentBookingForm from "./AgentBookingForm";
import StatusBadge from "@/components/StatusBadge";
import { Button } from "@/components/ui/button";
import { Input, NativeSelect, Textarea } from "@/components/ui/input";
import { useWorkspaceTools } from "@/components/floating/workspace-tools-context";
import { formatMoney } from "@/lib/display-values.mjs";
import "./agent.css";

const starters = [
  ["customer_count", "How many customers are registered?"],
  ["active_rentals", "Show current active rentals"],
  ["revenue", "Summarise this month’s revenue"],
  ["brand_form", "Create a vehicle brand"],
];
const money = new Set(["Recognized Revenue", "Invoice Total", "Amount Paid", "Balance", "Tax", "Discount", "Additional Charges", "Rental Cash Received", "Deposit Received", "Deposit Applied", "Deposit Refunded"]);
const dates = new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Colombo" });
const calendarDates = new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeZone: "Asia/Colombo" });
const dateColumns = new Set(["Date", "Issued", "Pickup", "Expected Return", "Return", "Starts", "Completed", "Expires"]);
function formatBusinessDate(value) {
  if (!value || typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?)?$/.test(value)) return value;
  const asDate = value.length === 10;
  const inColombo = new Date((asDate ? value + "T00:00:00" : value.replace(" ", "T")) + "+05:30");
  return (asDate ? calendarDates : dates).format(inColombo);
}
const display = (column, value) => money.has(column) ? formatMoney(value) : (dateColumns.has(column) ? formatBusinessDate(value) : value) ?? "—";
const formName = tool => tool === "brand_form" ? "vehicle brand" : "customer";

function Report({ report, reportId, agent }) {
  return <section className="agent-report" aria-label={report.title}>
    <div className="agent-controls"><h3>{report.title}</h3>{report.can_export &&
      <Button type="button" variant="outline" size="sm" disabled={agent.busy} onClick={() => agent.download(reportId)}>Download CSV</Button>}</div>
    {!!Object.keys(report.totals).length && <dl className="agent-statistics">{Object.entries(report.totals).map(([name, value]) =>
      <div key={name}><dt>{name}</dt><dd>{display(name, value)}</dd></div>
    )}</dl>}
    {report.generated_at && <time className="agent-note" dateTime={report.generated_at}>Generated {dates.format(new Date(report.generated_at))} · Asia/Colombo</time>}
    {(report.filters?.from || report.filters?.pickup) && <p className="agent-note">
      <time dateTime={report.filters.from || report.filters.pickup}>{formatBusinessDate(report.filters.from || report.filters.pickup)}</time>
      {" to "}
      <time dateTime={report.filters.to || report.filters.return_at}>{formatBusinessDate(report.filters.to || report.filters.return_at)}</time> · Asia/Colombo
    </p>}
    {(report.filters?.status || report.filters?.payment_method) && <p className="agent-note">{[report.filters.status, { cash: "Cash", card: "Card", bank_transfer: "Bank transfer" }[report.filters.payment_method]].filter(Boolean).join(" · ")}</p>}
    <ReportInsights report={report} />
    {report.rows.length ? <div className="agent-report-table" tabIndex={0}><table>
      <thead><tr>{report.columns.map(column => <th key={column} scope="col">{column}</th>)}{!!Object.keys(report.drilldowns || {}).length && <th scope="col">Details</th>}</tr></thead>
      <tbody>{report.rows.map((row, index) => <tr key={index}>{report.columns.map(column => <td key={column}>
        {column.endsWith("status") || column === "Status" ? <StatusBadge value={row[column]} /> : report.money_columns?.includes(column) ? formatMoney(row[column]) : display(column, row[column])}
      </td>)}{!!Object.keys(report.drilldowns || {}).length && <td>{report.drilldowns[index] && <Button type="button" variant="outline" size="sm" disabled={agent.busy} onClick={() => agent.drilldown(report.drilldowns[index])}>Rental history</Button>}</td>}</tr>)}</tbody>
    </table></div> : <p>No matching records.</p>}
    <div className="agent-actions agent-note"><span>{report.total} {report.total === 1 ? "row" : "rows"} · Page {report.page}</span>
      {report.page > 1 && <Button variant="outline" size="sm" disabled={agent.busy} onClick={() => agent.page(reportId, report.page - 1)}>Previous</Button>}
      {report.page * 50 < report.total && <Button variant="outline" size="sm" disabled={agent.busy} onClick={() => agent.page(reportId, report.page + 1)}>Next</Button>}
    </div>
  </section>;
}

function RecordForm({ form, agent }) {
  const { fields, tool } = form;
  const brand = tool === "brand_form";
  return <form className="agent-customer" onSubmit={event => {
    event.preventDefault();
    void agent.prepare(Object.fromEntries(new FormData(event.currentTarget)));
  }}>
    <h3>New {formName(tool)}</h3>
    {brand ? <>
      <label>Brand name<Input name="brand_name" required maxLength={100} defaultValue={fields.brand_name} error={agent.fieldErrors.brand_name} /></label>
      <label>Country<Input name="country" maxLength={100} defaultValue={fields.country} error={agent.fieldErrors.country} /></label>
      <label>Status<NativeSelect name="status" defaultValue="1"><option value="1">Active</option><option value="0">Inactive</option></NativeSelect></label>
      <Link to="/vehicle-brand-management/manage" state={{ agentCreate: true }}>Open the full brand form to attach a logo</Link>
    </> : <>
      <label>Full name<Input name="full_name" required maxLength={150} defaultValue={fields.full_name} error={agent.fieldErrors.full_name} /></label>
      <label>Mobile number<Input name="mobile" type="tel" required maxLength={30} defaultValue={fields.mobile} error={agent.fieldErrors.mobile} /></label>
      <label>Customer type<NativeSelect name="customer_type" required defaultValue={fields.customer_type || ""} error={agent.fieldErrors.customer_type}>
        <option value="">Choose a type</option><option value="Local">Local</option><option value="Tourist">Tourist</option>
      </NativeSelect></label>
      <label>Country for tourist customers<Input name="country" maxLength={100} defaultValue={fields.country} error={agent.fieldErrors.country} /></label>
    </>}
    <div className="agent-actions">
      <Button type="submit" disabled={agent.busy}>Review {brand ? "brand" : "customer"}</Button>
      <Button type="button" variant="ghost" disabled={agent.busy} onClick={() => agent.send("Cancel this action")}>Cancel form</Button>
    </div>
  </form>;
}

const labels = { customer: "Customer", vehicle: "Vehicle", package: "Rental package", pickup_at: "Pickup", expected_return_at: "Expected return", total: "Rental total", deposit: "Refundable deposit", brand_name: "Brand name", full_name: "Full name", mobile: "Mobile number", customer_type: "Customer type", country: "Country", status: "Status" };

function Confirmation({ agent }) {
  const { pending } = agent;
  const booking = pending.tool === "booking_form";
  const title = booking ? "Confirm draft booking" : "Confirm " + (pending.schema?.title.toLowerCase() || formName(pending.tool)) + " creation";
  const fieldLabels = pending.schema ? Object.fromEntries(pending.schema.fields.map(field => [field.name, field.label])) : labels;
  return <section className="agent-customer" aria-label={title}>
    <h3>{title}</h3>
    <dl>{Object.entries(pending.fields).filter(([key, value]) => fieldLabels[key] && value != null && value !== "").map(([key, value]) =>
      <div key={key}><dt>{fieldLabels[key]}</dt><dd>{key === "status" && (pending.tool === "brand_form" || pending.schema) ? (Number(value) ? "Active" : "Inactive") : ["total","deposit"].includes(key) ? formatMoney(value) : ["pickup_at","expected_return_at"].includes(key) ? formatBusinessDate(value) : value}</dd></div>
    )}</dl>
    <div className="agent-actions"><Button disabled={agent.busy} onClick={() => agent.resolve("confirm")}>{booking ? "Confirm and save draft" : "Confirm and create"}</Button>
      <Button variant="outline" disabled={agent.busy} onClick={() => agent.resolve("edit")}>Edit details</Button>
      <Button variant="ghost" disabled={agent.busy} onClick={() => agent.resolve("cancel")}>Cancel</Button></div>
  </section>;
}

function Entry({ entry, agent }) {
  const report = agent.reports[entry.report_id];
  const latest = entry.report_id && entry.report_id === agent.latest;
  return <article className={"agent-message " + entry.role + (entry.failed ? " failed" : "")}>
    <strong className="agent-author">{entry.role === "user" ? "You" : "IntelliRide Agent"}</strong>
    {entry.text && <p>{entry.text}</p>}
    {entry.filter && <AgentReportInputs card={entry} agent={agent} />}
    {entry.workflow && <Link to={entry.workflow.path} state={{ agentCreate: true }} className="agent-workflow">{entry.workflow.label}</Link>}
    {entry.action && <div className="agent-action-summary">{entry.action.title} · {entry.action.status}{entry.action.reference && " · " + entry.action.reference}</div>}
    {entry.report_id && (latest && report ? <Report report={report} reportId={entry.report_id} agent={agent} /> :
      <details onToggle={event => {
        if (event.currentTarget.open && !report && !agent.busy) void agent.page(entry.report_id);
      }}>
        <summary>{entry.title || "Previous report"}</summary>
        {report ? <Report report={report} reportId={entry.report_id} agent={agent} /> :
          <Button size="sm" variant="outline" disabled={agent.busy} onClick={() => agent.page(entry.report_id)}>Load report</Button>}
      </details>)}
  </article>;
}

function Composer({ agent, available, onSend }) {
  const id = useId();
  const input = useRef(null);
  const ready = available && !agent.busy && agent.draft.trim();
  useLayoutEffect(() => {
    const element = input.current;
    element.style.height = "auto";
    element.style.height = Math.min(element.scrollHeight + 2, 112) + "px";
  }, [agent.draft]);

  function submit() {
    if (!ready) return;
    onSend();
    void agent.send();
    input.current?.focus();
  }

  return <form className="agent-composer" onSubmit={event => { event.preventDefault(); submit(); }}>
    <label className="sr-only" htmlFor={id}>Ask the business agent</label>
    <Textarea ref={input} id={id} rows={1} value={agent.draft} maxLength={2500} onChange={event => agent.setDraft(event.target.value)}
      onKeyDown={event => {
        if (event.key !== "Enter" || event.shiftKey || event.nativeEvent.isComposing || event.keyCode === 229) return;
        event.preventDefault();
        submit();
      }} placeholder="Ask about your rental workspace…" />
    <Button type="submit" size="icon" disabled={!ready} aria-label="Send message"><ArrowUp size={17} /></Button>
  </form>;
}

export function BusinessAgentWorkspace({ compact = false }) {
  const { agent } = useWorkspaceTools();
  const thread = useRef(null);
  const following = useRef(true);
  const [showJump, setShowJump] = useState(false);
  const [showHistory, setShowHistory] = useState(false);
  const available = !agent.restoring && agent.capabilities?.available;
  const title = agent.messages.find(message => message.role === "user")?.text;

  function jump() {
    const element = thread.current;
    following.current = true;
    setShowJump(false);
    if (element) element.scrollTop = element.scrollHeight;
  }
  useLayoutEffect(() => {
    if (following.current && thread.current) thread.current.scrollTop = thread.current.scrollHeight;
  }, [agent.messages, agent.form, agent.pending, agent.phase]);

  return <section className={"agent-workspace" + (compact ? " compact" : "")} aria-label="AI Agent">
    <header className="agent-header">
      <div className="agent-identity"><Bot size={22} aria-hidden="true" /><div><h1>AI Agent</h1><p role="status">
        {agent.restoring ? "Reopening conversation…" : agent.capabilities ? (available ? "Agent ready" : "Agent service unavailable") : "Checking agent connection…"}
      </p></div></div>
      {!compact && <PageHelp />}
      {title && <p className="agent-conversation-title" title={title}>{title}</p>}
      <div className="agent-actions">
        {!available && !agent.restoring && agent.capabilities && <Button type="button" variant="outline" size="sm" onClick={agent.check}>Check connection</Button>}
        <Button type="button" variant="ghost" size="icon-sm" aria-label="Conversation history" aria-expanded={showHistory} disabled={agent.busy} onClick={() => {
          const open = !showHistory;
          setShowHistory(open);
          if (open) void agent.history();
        }}><History size={17} /></Button>
        <Button type="button" variant="outline" size="icon-sm" aria-label="New conversation" disabled={agent.busy || !!agent.pending} onClick={() => { agent.restart(); jump(); }}><Plus size={17} /></Button>
      </div>
    </header>
    {showHistory && <section className="agent-history" aria-label="Conversation history">
      <strong>Recent conversations</strong>
      {agent.threads.length === 0 && !agent.busy && <p>No conversations yet.</p>}
      {agent.threads.map(item => <Button key={item.id} data-conversation={item.id} variant="ghost" size="sm" onClick={() => {
        agent.open(item.id);
        following.current = true;
        setShowHistory(false);
      }}>{item.title}</Button>)}
    </section>}
    <div className="agent-scroll">
      <div className="agent-thread" aria-label="Agent conversation" tabIndex={0} ref={thread} onScroll={() => {
        const element = thread.current;
        const nearBottom = element.scrollHeight - element.clientHeight - element.scrollTop < 64;
        following.current = nearBottom;
        setShowJump(!nearBottom);
      }}>
        <div className="agent-timeline" role="log">
          {available && !agent.messages.length && <div className="agent-empty">
            <h2>How can I help with your workspace?</h2>
            <div className="agent-prompts">{starters.filter(([tool]) => agent.capabilities.tools.includes(tool)).map(([tool, text]) =>
              <Button variant="outline" size="sm" key={tool} disabled={agent.busy} onClick={() => agent.send(text)}>{text}</Button>
            )}</div>
          </div>}
          {agent.messages.map(entry => <Entry entry={entry} agent={agent} key={entry.id} />)}
          {agent.reports.latest && agent.latest === "latest" && <Report report={agent.reports.latest} reportId="latest" agent={agent} />}
          {agent.form && (agent.form.schema ? <RegistryForm key={JSON.stringify(agent.form)} form={agent.form} agent={agent} /> : agent.form.tool === "booking_form" ? <AgentBookingForm key={JSON.stringify(agent.form)} form={agent.form} agent={agent} /> :
            <RecordForm key={JSON.stringify(agent.form)} form={agent.form} agent={agent} />)}
          {agent.pending && <Confirmation agent={agent} />}
          {agent.phase && <p className="agent-progress" role="status">{agent.phase}…</p>}
          {agent.error && <p role="alert" className="form-alert">{agent.error}</p>}
        </div>
      </div>
      {showJump && <Button type="button" size="sm" variant="outline" className="agent-jump" onClick={jump}><ArrowDown size={16} /> Jump to latest</Button>}
    </div>
    <Composer agent={agent} available={available} onSend={jump} />
  </section>;
}

export default function AIAgent() {
  return <div className="agent-route"><BusinessAgentWorkspace /></div>;
}
