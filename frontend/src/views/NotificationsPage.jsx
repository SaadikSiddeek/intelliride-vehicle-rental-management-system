import { useState } from "react";
import { CheckCheck } from "lucide-react";
import PageHeader from "@/components/PageHeader";
import { Button } from "@/components/ui/button";
import { NotificationItems } from "@/components/Notifications";
import useNotifications from "@/hooks/useNotifications";

export default function NotificationsPage() {
  const [page, setPage] = useState(1);
  const { result, error, busy, mark } = useNotifications(page);
  return (
    <>
      <PageHeader title="Notifications" sub_text="Recent updates from your workspace." breadcrumbs={[{ label: "Notifications" }]}>
        <Button type="button" variant="outline" disabled={!result?.unread || busy} onClick={() => void mark()}><CheckCheck size={16} />Mark all as read</Button>
      </PageHeader>
      <section className="notification-page-list" aria-label="All notifications">
        {error && <p role="alert">{error}</p>}
        {!result && !error && <p className="muted">Loading notifications…</p>}
        {result && (result.data.length ? <NotificationItems items={result.data} mark={mark} busy={busy} /> : <p className="muted">No notifications yet.</p>)}
        {(page > 1 || result?.more) && <div className="notification-heading">
          <Button type="button" variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
          <Button type="button" variant="ghost" disabled={!result?.more} onClick={() => setPage(page + 1)}>Next</Button>
        </div>}
      </section>
    </>
  );
}
