import { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";
import { ArrowLeft, CircleAlert, Send } from "lucide-react";
import { Button } from "@/components/ui/button";
import useWorkspacePolling from "@/hooks/useWorkspacePolling";
import { messageDate, notifyWorkspace, workspaceGet, workspacePost } from "@/lib/workspace-api";

const time = { hour: "numeric", minute: "2-digit" };
const day = { dateStyle: "full" };
const nearBottom = node => !node || node.scrollHeight - node.scrollTop - node.clientHeight < 80;

function merge(previous, incoming) {
  const combined = new Map(previous.map(message => [message.cursor, message]));
  incoming.forEach(message => combined.set(message.cursor, message));
  return Array.from(combined.values()).sort((a, b) => a.cursor - b.cursor);
}

export default function Conversation({ id, onClose, onChange }) {
  const path = "conversations/" + id;
  const [messages, setMessages] = useState([]);
  const [peer, setPeer] = useState(null);
  const [more, setMore] = useState(false);
  const [canSend, setCanSend] = useState(false);
  const [draft, setDraft] = useState("");
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [sending, setSending] = useState(false);
  const [failed, setFailed] = useState(null);
  const [error, setError] = useState("");
  const [retry, setRetry] = useState(0);
  const [firstUnread, setFirstUnread] = useState(null);
  const [olderError, setOlderError] = useState("");
  const last = useRef(null), read = useRef(0), viewport = useRef(null);
  const preserve = useRef(null), follow = useRef(true), posting = useRef(false), paging = useRef(false);
  const manual = useRef(new Set());
  useEffect(() => {
    const controllers = manual.current;
    return () => controllers.forEach(controller => controller.abort());
  }, []);

  useLayoutEffect(() => {
    const node = viewport.current;
    if (!node) return;
    if (preserve.current !== null) {
      node.scrollTop += node.scrollHeight - preserve.current;
      preserve.current = null;
    } else if (follow.current) {
      node.scrollTop = node.scrollHeight;
    }
  }, [messages]);

  const poll = useCallback(async signal => {
    try {
      const initial = last.current === null;
      const result = await workspaceGet(path + "/messages", initial ? {} : { after: last.current }, signal);
      if (signal.aborted) return;
      setPeer(result.participant);
      setCanSend(result.can_send);
      if (initial) {
        setMore(result.more);
        setFirstUnread(result.data.find(item => !item.mine && item.cursor > result.read_cursor)?.cursor ?? null);
      }
      if (result.data.length) {
        follow.current = nearBottom(viewport.current);
        setMessages(previous => merge(previous, result.data));
      }
      last.current = result.data.at(-1)?.cursor ?? last.current ?? 0;
      read.current = Math.max(read.current, result.read_cursor);
      if (last.current > read.current && !document.hidden) {
        const marked = await workspacePost(path + "/read", { cursor: last.current }, signal);
        if (signal.aborted) return;
        read.current = marked.data.read_cursor;
        onChange();
        notifyWorkspace();
      }
      setError("");
      return !initial && result.more;
    } catch (error) {
      if (!signal.aborted) setError(error.response?.status === 404 ? "This conversation is unavailable." : "Unable to refresh messages.");
      throw error;
    }
  }, [path, onChange]);
  useWorkspacePolling(poll, true, retry);

  async function older() {
    const before = messages[0]?.cursor;
    if (!before || paging.current) return;
    paging.current = true;
    setLoadingOlder(true);
    setOlderError("");
    const controller = new AbortController();
    manual.current.add(controller);
    try {
      const result = await workspaceGet(path + "/messages", { before }, controller.signal);
      if (controller.signal.aborted) return;
      if (result.data.length) {
        preserve.current = viewport.current?.scrollHeight ?? null;
        setMessages(previous => merge(previous, result.data));
      }
      setMore(result.more);
    } catch {
      if (!controller.signal.aborted) setOlderError("Unable to load older messages.");
    } finally {
      manual.current.delete(controller);
      paging.current = false;
      if (!controller.signal.aborted) setLoadingOlder(false);
    }
  }

  async function send(message = failed) {
    if (!canSend || posting.current || (!message && !draft.trim())) return;
    const request = message || { body: draft.trim(), request_key: crypto.randomUUID() };
    posting.current = true;
    setSending(true);
    setFailed(null);
    if (!message) setDraft("");
    const controller = new AbortController();
    manual.current.add(controller);
    try {
      const result = await workspacePost(path + "/messages", request, controller.signal);
      if (controller.signal.aborted) return;
      follow.current = true;
      setMessages(previous => merge(previous, [result.data]));
      onChange();
      setRetry(value => value + 1);
    } catch {
      if (!controller.signal.aborted) setFailed(request);
    } finally {
      manual.current.delete(controller);
      if (!controller.signal.aborted) setSending(false);
      posting.current = false;
    }
  }

  return (
    <section className="message-conversation" aria-label="Conversation">
      <header className="message-conversation-head">
        <Button type="button" variant="ghost" size="icon" className="message-back" title="Back to conversations" aria-label="Back to conversations" onClick={onClose}><ArrowLeft size={17} /></Button>
        <div><h2>{peer?.name ?? "Conversation"}</h2>{peer && <p>{peer.role}</p>}</div>
      </header>
      {error && <p role="alert" className="message-notice"><CircleAlert size={15} />{error} <button type="button" onClick={() => setRetry(n => n + 1)}>Retry</button></p>}
      <div className="message-history" ref={viewport} role="log" aria-label="Message history" aria-live="polite">
        {more && <Button variant="outline" type="button" onClick={older} disabled={loadingOlder}>{loadingOlder ? "Loading…" : "Load older messages"}</Button>}
        {olderError && <p role="alert">{olderError}</p>}
        {!messages.length && <p className="muted">{peer ? "No messages yet. Start the conversation below." : error ? "" : "Loading conversation…"}</p>}
        {messages.map((message, index) => {
          const date = messageDate(message.created_at, day);
          return (
            <div key={message.cursor}>
              {(index === 0 || messageDate(messages[index - 1].created_at, day) !== date) && <div className="message-date">{date}</div>}
              {message.cursor === firstUnread && <div className="message-date message-unread-divider">Unread messages</div>}
              <article className={message.mine ? "message-bubble is-mine" : "message-bubble"} aria-label={message.mine ? "Your message" : "Received message"}>
                <p>{message.body}</p>
                <time dateTime={message.created_at}>{messageDate(message.created_at, time)}</time>
              </article>
            </div>
          );
        })}
      </div>
      {failed && <div className="message-notice" role="alert">
        <span>Unable to send your message.</span>
        <button type="button" disabled={sending || !canSend} onClick={() => void send(failed)}>Retry</button>
        <button type="button" disabled={sending || Boolean(draft.trim())} onClick={() => { setDraft(failed.body); setFailed(null); }}>Restore draft</button>
      </div>}
      {peer && !canSend && <p className="message-notice">This participant is currently unavailable to message.</p>}
      <form className="message-composer" onSubmit={event => { event.preventDefault(); if (!failed) void send(); }}>
        <label htmlFor="message-body" className="sr-only">Message</label>
        <textarea id="message-body" rows={2} value={draft} maxLength={4000} disabled={!canSend || Boolean(failed)}
          placeholder="Write a message…" onChange={event => setDraft(event.target.value)} onKeyDown={event => {
            if (event.key === "Enter" && !event.shiftKey && !event.nativeEvent.isComposing) {
              event.preventDefault();
              event.currentTarget.form.requestSubmit();
            }
          }} />
        <Button type="submit" disabled={!canSend || !draft.trim() || sending || Boolean(failed)} aria-label="Send message" title="Send message">
          <Send size={17} />{sending ? "Sending…" : "Send"}
        </Button>
      </form>
    </section>
  );
}
