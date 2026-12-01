import { lazy, Suspense } from "react";
import { ArrowUpRight, BotMessageSquare } from "lucide-react";
import { Link, useLocation } from "react-router-dom";
import FloatingCalculator from "../calculator/FloatingCalculator";
import FloatingTool from "./FloatingTool";
import { useWorkspaceTools } from "./workspace-tools-context";

const CompactChat = lazy(() => import("@/views/ai/AIChatbot").then(module => ({ default: module.ChatWorkspace })));

export default function FloatingTools() {
  const { settings, chat, setActive } = useWorkspaceTools();
  const { pathname } = useLocation();
  return (
    <>
      {settings.calculator && <FloatingCalculator />}
      {settings.chatbot && pathname !== "/ai/chatbot" && <FloatingTool tool="chatbot" label="AI Chatbot" icon={BotMessageSquare}
        shortcut={<Link to="/ai/chatbot" onClick={() => setActive(null)} title="Open full AI Chatbot" aria-label="Open full AI Chatbot"><ArrowUpRight size={17} /></Link>}>
        <Suspense fallback={<p className="muted px-4 py-3">Loading assistant…</p>}><CompactChat conversation={chat} compact /></Suspense>
      </FloatingTool>}
    </>
  );
}
