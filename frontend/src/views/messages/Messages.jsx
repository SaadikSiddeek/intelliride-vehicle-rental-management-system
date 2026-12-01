import { useCallback, useRef, useState } from "react";
import { MessageSquare, Plus, Search, X } from "lucide-react";
import { useSearchParams } from "react-router-dom";
import { identifierKey } from "@/lib/opaque-identifiers.mjs";
import PageHeader from "@/components/PageHeader";
import { Button } from "@/components/ui/button";
import { Dialog } from "@base-ui/react/dialog";
import useWorkspacePolling from "@/hooks/useWorkspacePolling";
import { messageDate, workspaceGet, workspacePost } from "@/lib/workspace-api";
import Conversation from "./Conversation";
import "./messages.css";

function ContactPicker({ choose, close }) {
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  const working = useRef(false);
  const fetchContacts = useCallback(async signal => {
    try {
      const data = await workspaceGet("contacts", { q: search, page }, signal);
      if (!signal.aborted) { setResult(data); setError(""); }
    } catch (error) {
      if (!signal.aborted) setError("Unable to find contacts. The list will retry shortly.");
      throw error;
    }
  }, [search, page]);
  useWorkspacePolling(fetchContacts);
  async function start(person) {
    if (working.current) return;
    working.current = true;
    setPending(true);
    try {
      const { data } = await workspacePost("conversations", { user_id: person.id });
      choose(data.id);
      close();
    } catch {
      setError("Unable to open the conversation. Try again.");
    } finally {
      working.current = false;
      setPending(false);
    }
  }
  return (
    <>
      <label className="search-field"><Search size={16} /><input aria-label="Find a contact" value={search} maxLength={100} placeholder="Search by name" onChange={event => { setSearch(event.target.value); setPage(1); }} /></label>
      {error && <p role="alert">{error}</p>}
      <div className="message-contact-list">
        {result?.data.map(person => <Button key={person.id} variant="ghost" disabled={pending} onClick={() => void start(person)}>{person.name} <span className="muted">{person.role}</span></Button>)}
        {result && !result.data.length && <p className="muted">No authorised contacts match your search.</p>}
      </div>
      <div className="message-pagination">
        <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
        <Button variant="ghost" disabled={!result?.more} onClick={() => setPage(page + 1)}>Next</Button>
      </div>
    </>
  );
}

export default function Messages() {
  const [params, setParams] = useSearchParams();
  const selected = params.get("conversation");
  const id = selected && /^(?:[1-9]\d{0,18}|ir1\.[a-f0-9]{32}\.[A-Za-z0-9_-]+)$/.test(selected) ? selected : null;
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");
  const [picker, setPicker] = useState(false);
  const [revision, setRevision] = useState(0);
  const refresh = useCallback(() => setRevision(n => n + 1), []);
  const load = useCallback(async signal => {
    try {
      const data = await workspaceGet("conversations", { q: query, page }, signal);
      if (!signal.aborted) { setResult(data); setError(""); }
    } catch (error) {
      if (!signal.aborted) setError("Unable to refresh conversations.");
      throw error;
    }
  }, [query, page]);
  useWorkspacePolling(load, true, revision);
  const select = next => setParams(next ? { conversation: next } : {});
  return (
    <>
      <PageHeader title="Messages" sub_text="Private conversations with authorised IntelliRide accounts." breadcrumbs={[{ label: "Messages" }]} />
      <div className={"message-workspace " + (id ? "has-conversation" : "")}>
        <section className="message-sidebar" aria-label="Conversations">
          <div className="message-sidebar-heading"><h2>Conversations</h2><Button type="button" size="icon" title="New conversation" aria-label="New conversation" onClick={() => setPicker(true)}><Plus size={17} /></Button></div>
          <label className="search-field"><Search size={16} /><input placeholder="Search conversations" aria-label="Search conversations" maxLength={100} value={query} onChange={event => { setQuery(event.target.value); setPage(1); }} /></label>
          {error && <p role="alert" className="message-notice">{error} <button type="button" onClick={refresh}>Retry</button></p>}
          <div className="message-conversation-list">
            {!result && !error && <p className="muted">Loading conversations…</p>}
            {result?.data.length === 0 && <p className="muted">{query ? "No matching conversations." : "Start a conversation to send a private message."}</p>}
            {result?.data.map(thread => (
              <button type="button" key={thread.id} aria-current={identifierKey(id) === String(identifierKey(thread.id)) ? "true" : undefined} onClick={() => select(thread.id)}>
                <span className="message-avatar" aria-hidden="true">{thread.participant.name.slice(0, 2).toUpperCase()}</span>
                <span className="message-thread-copy"><strong>{thread.participant.name}</strong><small>{thread.participant.role}</small><span>{thread.preview || "No messages yet"}</span></span>
                <span className="message-thread-meta">
                  {thread.at && <time dateTime={thread.at}>{messageDate(thread.at, { day: "numeric", month: "short" })}</time>}
                  {thread.unread > 0 && <span className="message-count" aria-label={thread.unread + " unread"}>{thread.unread}</span>}
                </span>
              </button>
            ))}
          </div>
          {(page > 1 || result?.more) && <div className="message-pagination">
            <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <Button variant="ghost" disabled={!result?.more} onClick={() => setPage(page + 1)}>Next</Button>
          </div>}
        </section>
        {id ? <Conversation key={id} id={id} onClose={() => select(null)} onChange={refresh} /> :
          <div className="message-empty"><MessageSquare size={26} /><p>Select a conversation or start a new one.</p></div>}
      </div>
      <Dialog.Root open={picker} onOpenChange={setPicker}>
        <Dialog.Portal>
          <Dialog.Backdrop className="dialog-backdrop" />
          <Dialog.Popup className="search-dialog">
            <div className="search-dialog-header"><Dialog.Title>New conversation</Dialog.Title><Dialog.Close render={<Button variant="ghost" size="icon" aria-label="Close"><X size={17} /></Button>} /></div>
            <Dialog.Description className="muted">Choose a contact you are authorised to message.</Dialog.Description>
            {picker && <ContactPicker choose={next => { select(next); refresh(); }} close={() => setPicker(false)} />}
          </Dialog.Popup>
        </Dialog.Portal>
      </Dialog.Root>
    </>
  );
}
