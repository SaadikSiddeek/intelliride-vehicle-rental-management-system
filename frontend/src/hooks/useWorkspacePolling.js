import { useEffect } from "react";

export default function useWorkspacePolling(work, enabled = true, revision = 0) {
  useEffect(() => {
    if (!enabled) return;
    const controller = new AbortController();
    let timer, running = false, failures = 0;
    async function poll() {
      if (running || controller.signal.aborted || document.hidden) return;
      running = true;
      try {
        const more = await work(controller.signal);
        failures = 0;
        if (more && !controller.signal.aborted && !document.hidden) {
          timer = window.setTimeout(poll, 250);
          return;
        }
      } catch {
        failures++;
      } finally {
        running = false;
      }
      if (!controller.signal.aborted && !document.hidden) {
        timer = window.setTimeout(poll, Math.min(60000, 10000 * 2 ** failures));
      }
    }
    const resume = () => {
      window.clearTimeout(timer);
      if (!document.hidden) void poll();
    };
    document.addEventListener("visibilitychange", resume);
    void poll();
    return () => {
      controller.abort();
      window.clearTimeout(timer);
      document.removeEventListener("visibilitychange", resume);
    };
  }, [work, enabled, revision]);
}
