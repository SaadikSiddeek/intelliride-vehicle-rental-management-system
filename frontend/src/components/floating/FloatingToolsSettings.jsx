import { BotMessageSquare, Calculator, RotateCcw, Bot } from "lucide-react";
import { Button } from "../ui/button";
import { useWorkspaceTools } from "./workspace-tools-context";

const rows = [
  ["calculator", "Floating Calculator", "Run quick calculations while staying on your current page.", Calculator],
  ["chatbot", "Floating AI Chatbot", "Ask IntelliRide Assistant for guidance from any workspace page.", BotMessageSquare],
  ["agent", "Floating AI Agent", "Ask about live operations and review authorised actions.", Bot],
];

export default function FloatingToolsSettings() {
  const { settings, saving, loaded, error, toggle, resetPositions, retry, agent } = useWorkspaceTools();
  return (
    <section className="settings-panel" aria-labelledby="floating-settings-title">
      <div className="settings-panel-heading"><div><h3 id="floating-settings-title">Floating Tools</h3><p>Choose the tools you want at hand.</p></div></div>
      {error && <p className="form-alert" role="alert">{error} {!loaded && <button type="button" onClick={retry}>Retry</button>}</p>}
      {!loaded && !error && <p role="status" className="muted">Loading preferences…</p>}
      {rows.map(([tool, label, hint, Icon]) => (
        <div className="setting-field" key={tool}>
          <div><strong className="inline-flex items-center gap-2"><Icon size={16} aria-hidden="true" />{label}</strong><p>{hint}</p></div>
          <div className="setting-control">
            {tool === "agent" && !agent.capabilities?.available && <span className="muted text-xs">Unavailable</span>}
            <label className="setting-toggle">
              <input type="checkbox" role="switch" aria-label={"Enable " + label} checked={Boolean(settings[tool])}
                disabled={(tool === "agent" && !agent.capabilities?.available && !settings.agent) || !loaded || Boolean(saving)} onChange={event => void toggle(tool, event.target.checked)} />
              <span aria-hidden="true" />
            </label>
          </div>
        </div>
      ))}
      <Button type="button" variant="outline" onClick={resetPositions}><RotateCcw size={16} />Reset positions</Button>
    </section>
  );
}
