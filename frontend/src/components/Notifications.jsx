import { useEffect, useRef } from "react";
import { Bell, Check, CheckCheck, MessageSquare } from "lucide-react";
import { Link } from "react-router-dom";
import { Button } from "@/components/ui/button";
import useNotifications from "@/hooks/useNotifications";
import { messageDate } from "@/lib/workspace-api";
import "./notifications.css";

const notificationDestination = item => "/messages?conversation=" + encodeURIComponent(item.conversation_id);

export function NotificationItems({ items, mark, busy, close }) {
  return (
    <ul className="notification-items">
      {items.map(item => (
        <li key={item.id} className={item.read ? "" : "is-unread"}>
          <Link to={notificationDestination(item)} onClick={() => { void mark(item); close?.(); }}>
            <MessageSquare size={17} aria-hidden="true" />
            <span><strong>{item.title}{!item.read && <span className="sr-only">, unread</span>}</strong><span>{item.description}</span>
              <time dateTime={item.at}>{messageDate(item.at, { dateStyle: "medium", timeStyle: "short" })}</time>
            </span>
          </Link>
          {!item.read && <Button variant="ghost" type="button" size="icon" title="Mark as read" aria-label={"Mark notification from " + item.description.replace(/^From /, "") + " as read"} disabled={busy} onClick={() => void mark(item)}><Check size={16} /></Button>}
        </li>
      ))}
    </ul>
  );
}

export default function Notifications() {
  const { result, error, busy, mark } = useNotifications();
  const menu = useRef(null);
  const unread = result?.unread ?? 0;
  const close = () => { if (menu.current) menu.current.open = false; };
  useEffect(() => {
    const dismiss = event => { if (!menu.current?.contains(event.target)) close(); };
    window.addEventListener("pointerdown", dismiss);
    return () => window.removeEventListener("pointerdown", dismiss);
  }, []);
  return (
    <details ref={menu} className="notification-menu" onKeyDown={event => {
      if (event.key === "Escape") { close(); menu.current?.querySelector("summary")?.focus(); }
    }}>
      <summary title="Notifications" aria-label={unread ? "Notifications, " + unread + " unread" : "Notifications"}>
        <Bell size={18} />
        {unread > 0 && <span className="notification-count" key={unread} aria-hidden="true">{unread > 99 ? "99+" : unread}</span>}
      </summary>
      <section className="notification-popover" aria-label="Recent notifications">
        <div className="notification-heading"><strong>Notifications</strong>
          <Button variant="ghost" type="button" size="icon" title="Mark all as read" aria-label="Mark all notifications as read" disabled={!unread || busy} onClick={() => void mark()}><CheckCheck size={16} /></Button>
        </div>
        {error && <p role="alert">{error}</p>}
        {!result && !error && <p className="muted">Loading notifications…</p>}
        {result && !result.data.length && <p className="muted">You’re all caught up.</p>}
        {!!result?.data.length && <NotificationItems items={result.data.slice(0, 5)} mark={mark} busy={busy} close={close} />}
        <Link className="notification-all" to="/notifications" onClick={close}>View all notifications</Link>
      </section>
    </details>
  );
}
