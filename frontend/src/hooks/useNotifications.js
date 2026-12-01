import { useCallback, useEffect, useRef, useState } from "react";
import useWorkspacePolling from "./useWorkspacePolling";
import { notifyWorkspace, workspaceGet, workspacePost } from "@/lib/workspace-api";

export default function useNotifications(page = 1) {
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [revision, setRevision] = useState(0);
  const updating = useRef(false);
  useEffect(() => {
    const invalidate = () => setRevision(value => value + 1);
    window.addEventListener("workspace-notifications-changed", invalidate);
    return () => window.removeEventListener("workspace-notifications-changed", invalidate);
  }, []);

  const load = useCallback(async signal => {
    try {
      const data = await workspaceGet("notifications", { page }, signal);
      if (!signal.aborted && !updating.current) { setResult(data); setError(""); }
    } catch (error) {
      if (!signal.aborted) setError("Unable to refresh notifications.");
      throw error;
    }
  }, [page]);
  useWorkspacePolling(load, true, revision);
  async function mark(item) {
    if (updating.current || item?.read) return;
    updating.current = true;
    setBusy(true);
    try {
      await workspacePost("notifications/read", item ? { id: item.id } : { all: true });
      setResult(previous => previous && ({
        ...previous,
        unread: item ? Math.max(0, previous.unread - 1) : 0,
        data: previous.data.map(row => !item || row.id === item.id ? { ...row, read: true } : row),
      }));
      setError("");
      notifyWorkspace();
    } catch {
      setError("Unable to mark notifications as read. Try again.");
    } finally {
      updating.current = false;
      setBusy(false);
    }
  }

  return { result, error, busy, mark };
}
