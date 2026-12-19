import { useEffect, useId, useRef, useState } from "react";
import { GripHorizontal, Minus, X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useWorkspaceTools } from "./workspace-tools-context";
import "./floating-tools.css";

const size = 46;
const pad = 12;
const clamp = (value, max) => Math.max(pad, Math.min(value, max - pad));
const constrain = ({ x, y }) => ({ x: clamp(x, window.innerWidth - size), y: clamp(y, window.innerHeight - size) });

export default function FloatingTool({ tool, label, icon: Icon, shortcut, children, onKeyDown }) {
  const { account, active, setActive, positionVersion } = useWorkspaceTools();
  const key = "intelliride.tools." + account + "." + tool;
  const slot = { calculator: 0, chatbot: 1, agent: 2 }[tool];
  const open = active === tool;
  const [position, setPosition] = useState(() => {
    try {
      const saved = JSON.parse(localStorage.getItem(key));
      if (Number.isFinite(saved?.x) && Number.isFinite(saved?.y)) return { ...saved, version: positionVersion };
    } catch { /* The launcher remains usable without browser storage. */ }
    return null;
  });
  const [viewport, setViewport] = useState(() => ({ width: window.innerWidth, height: window.innerHeight }));
  const panel = useRef(null), launcher = useRef(null), gesture = useRef(null), suppress = useRef(false);
  const panelId = useId();
  const point = constrain(position?.version === positionVersion ? position : { x: viewport.width - 68, y: viewport.height - 68 - 58 * slot });
  useEffect(() => {
    const resize = () => setViewport({ width: window.innerWidth, height: window.innerHeight });
    window.addEventListener("resize", resize);
    return () => window.removeEventListener("resize", resize);
  }, []);
  useEffect(() => { if (open) panel.current?.focus({ preventScroll: true }); }, [open]);

  function start(event) {
    if (!event.isPrimary || event.button !== 0 || event.target.closest("[data-float-controls]")) return;
    suppress.current = false;
    gesture.current = { id: event.pointerId, x: event.clientX, y: event.clientY, origin: point, moved: false };
    event.currentTarget.setPointerCapture(event.pointerId);
  }

  function move(event) {
    const drag = gesture.current;
    if (!drag || drag.id !== event.pointerId) return;
    const dx = event.clientX - drag.x, dy = event.clientY - drag.y;
    if (!drag.moved && Math.hypot(dx, dy) < 7) return;
    drag.moved = true;
    drag.point = constrain({ x: drag.origin.x + dx, y: drag.origin.y + dy });
    setPosition({ ...drag.point, version: positionVersion });
  }

  function finish(event) {
    const drag = gesture.current;
    if (!drag || drag.id !== event.pointerId) return;
    gesture.current = null;
    if (!drag.moved) return;
    suppress.current = true;
    try { localStorage.setItem(key, JSON.stringify(drag.point)); } catch { /* Optional browser storage. */ }
  }

  function close() {
    setActive(null);
    launcher.current?.focus({ preventScroll: true });
  }

  const handles = { onPointerDown: start, onPointerMove: move, onPointerUp: finish, onPointerCancel: finish, onLostPointerCapture: finish };
  const width = Math.min(tool === "calculator" ? 288 : 380, viewport.width - 2 * pad);
  const height = Math.min(tool === "calculator" ? 375 : 470, viewport.height - 2 * pad);
  const panelLeft = clamp(point.x + size - width, viewport.width - width);
  const panelTop = clamp(point.y >= height + pad ? point.y - height - 8 : point.y + size + 8, viewport.height - height);

  return (
    <>
      <button ref={launcher} type="button" className={"floating-tool-launcher floating-tool-" + tool} title={label + " · drag to move"} aria-label={label} aria-controls={open ? panelId : undefined} aria-expanded={open}
        style={{ left: point.x, top: point.y }} {...handles} onClick={event => {
          if (event.detail && suppress.current) { suppress.current = false; return; }
          if (open) close(); else setActive(tool);
        }}><Icon size={21} aria-hidden="true" /></button>
      {open && <section ref={panel} id={panelId} className="floating-tool-panel" role="dialog" aria-label={label} tabIndex={-1}
        style={{ width, height, top: panelTop, left: panelLeft }}
        onKeyDown={event => {
          if (event.key === "Escape") { event.preventDefault(); close(); }
          else onKeyDown?.(event);
        }}>
        <header className="floating-panel-handle" {...handles}>
          <span><GripHorizontal size={14} aria-hidden="true" />{label}</span>
          <div data-float-controls>
            {shortcut}
            <Button title={tool === "calculator" ? "Close" : "Minimise"} aria-label={tool === "calculator" ? "Close calculator" : "Minimise " + (tool === "agent" ? "agent" : "chatbot")} type="button" variant="ghost" size="icon" onClick={close}>
              {tool === "calculator" ? <X size={16} /> : <Minus size={16} />}
            </Button>
          </div>
        </header>
        <div className="floating-tool-content">{children}</div>
      </section>}
    </>
  );
}
