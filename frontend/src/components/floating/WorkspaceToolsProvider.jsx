import { useEffect, useRef, useState } from "react";
import { useLocation } from "react-router-dom";
import useConversation from "@/hooks/useConversation";
import useBusinessAgent from "@/hooks/useBusinessAgent";
import { workspaceGet, workspacePatch } from "@/lib/workspace-api";
import { WorkspaceToolsContext } from "./workspace-tools-context";

const defaults = { calculator: true, chatbot: false, agent: false };

export default function WorkspaceToolsProvider({ account, children }) {
  const { pathname } = useLocation();
  const [settings, setSettings] = useState(defaults);
  const [active, setActive] = useState(null);
  const [loaded, setLoaded] = useState(false);
  const [saving, setSaving] = useState(null);
  const [error, setError] = useState("");
  const [attempt, setAttempt] = useState(0);
  const [positionVersion, setPositionVersion] = useState(0);
  const request = useRef(null);
  const agent = useBusinessAgent(settings.agent || pathname === "/ai/agent" || pathname === "/settings", account);
  const chat = useConversation({ enabled: pathname === "/ai/chatbot" || (settings.chatbot && active === "chatbot") });

  useEffect(() => {
    const controller = new AbortController();
    workspaceGet("preferences", {}, controller.signal).then(result => {
      if (!controller.signal.aborted) {
        setSettings(result.data);
        setLoaded(true);
        setError("");
      }
    }).catch(() => {
      if (!controller.signal.aborted) setError("Unable to load your floating tool settings.");
    });
    return () => {
      controller.abort();
      request.current?.abort();
    };
  }, [attempt]);

  async function toggle(tool, value) {
    if (!loaded || request.current) return;
    const controller = new AbortController();
    request.current = controller;
    const previous = settings;
    setSettings({ ...settings, [tool]: value });
    if (!value) setActive(current => current === tool ? null : current);
    setSaving(tool);
    setError("");
    try {
      const result = await workspacePatch("preferences", { [tool]: value }, controller.signal);
      if (!controller.signal.aborted) setSettings(result.data);
    } catch {
      if (!controller.signal.aborted) { setSettings(previous); setError("Unable to save the change. Try again."); }
    } finally {
      if (request.current === controller) {
        request.current = null;
        if (!controller.signal.aborted) setSaving(null);
      }
    }
  }

  function resetPositions() {
    try {
      for (const tool of Object.keys(defaults)) localStorage.removeItem("intelliride.tools." + account + "." + tool);
    } catch { /* Positions only persist when browser storage is available. */ }
    setPositionVersion(value => value + 1);
  }

  const value = { account, settings, active, setActive, loaded, saving, error, toggle, positionVersion, resetPositions, retry: () => setAttempt(n => n + 1), chat, agent };
  return <WorkspaceToolsContext.Provider value={value}>{children}</WorkspaceToolsContext.Provider>;
}
