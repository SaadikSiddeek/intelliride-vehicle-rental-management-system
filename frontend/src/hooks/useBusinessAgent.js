import { useEffect, useRef, useState } from "react";
import axiosClient from "@/axios-client";

const base = "/ai/agent";
const config = signal => ({ signal, timeout: 100000, handleErrorsLocally: true, preserveIdentifierText: ["text", "title", "reference"] });
const reportKey = report => report.report_id || "latest";

export default function useBusinessAgent(enabled, account) {
  const storageKey = "intelliride-agent-conversation." + account;
  const [capabilities, setCapabilities] = useState(null);
  const [healthRevision, setHealthRevision] = useState(0);
  const [messages, setMessages] = useState([]);
  const [conversation, setConversation] = useState(null);
  const [resumeId, setResumeId] = useState(() => sessionStorage.getItem(storageKey));
  const [draft, setDraft] = useState("");
  const [reports, setReports] = useState({});
  const [latest, setLatest] = useState(null);
  const [form, setForm] = useState(null);
  const [pending, setPending] = useState(null);
  const [phase, setPhase] = useState("");
  const [error, setError] = useState("");
  const [fieldErrors, setFieldErrors] = useState({});
  const [errorCard, setErrorCard] = useState(null);
  const [threads, setThreads] = useState([]);
  const running = useRef(null);

  useEffect(() => {
    if (!enabled) return;
    const controller = new AbortController();
    axiosClient.get(base + "/capabilities", config(controller.signal)).then(({ data }) => {
      if (!controller.signal.aborted) setCapabilities(data);
    }).catch(() => {
      if (!controller.signal.aborted) setCapabilities({ available: false, tools: [] });
    });
    return () => controller.abort();
  }, [enabled, healthRevision]);

  useEffect(() => {
    if (!enabled || !resumeId) return;
    const controller = new AbortController();
    axiosClient.get(base + "/conversations/" + resumeId, config(controller.signal)).then(({ data }) => {
      if (controller.signal.aborted) return;
      sessionStorage.setItem(storageKey, resumeId);
      setConversation(resumeId);
      setMessages(data.messages);
      setReports(data.report ? { [reportKey(data.report)]: data.report } : {});
      setLatest(data.report ? reportKey(data.report) : null);
      setForm(data.form);
      setPending(data.pending);
    }).catch(fault => {
      if (controller.signal.aborted) return;
      if ([403, 404].includes(fault.response?.status) && sessionStorage.getItem(storageKey) === resumeId) sessionStorage.removeItem(storageKey);
      setError("The previous conversation could not be reopened.");
    }).finally(() => {
      if (!controller.signal.aborted) setResumeId(null);
    });
    return () => controller.abort();
  }, [enabled, resumeId, storageKey]);

  useEffect(() => () => running.current?.abort(), []);

  const thread = () => base + "/conversations/" + conversation;
  const remember = entries => setMessages(previous => {
    const known = new Set(previous.map(message => message.id));
    return [...previous, ...entries.filter(message => !known.has(message.id))];
  });

  function show(result) {
    if (result.conversation_id) {
      sessionStorage.setItem(storageKey, result.conversation_id);
      setConversation(result.conversation_id);
    }
    remember(result.entries || []);
    if (result.type === "report") {
      const key = reportKey(result.data);
      setReports(previous => ({ ...previous, [key]: result.data }));
      setLatest(key);
    }
    if (["customer_form", "brand_form", "booking_form", "registry_form"].includes(result.type)) setForm({ tool: result.tool || result.type, fields: result.fields, schema: result.schema });
    if (["workflow", "action_cancelled", "action_success"].includes(result.type)) setForm(null);
    if (["customer_form", "brand_form", "booking_form", "registry_form", "workflow", "action_cancelled", "action_success"].includes(result.type)) setPending(null);
  }

  async function run(label, operation, onError) {
    if (running.current || resumeId) return;
    const controller = new AbortController();
    running.current = controller;
    setPhase(label);
    setError("");
    setFieldErrors({});
    setErrorCard(null);
    try {
      await operation(controller.signal);
    } catch (fault) {
      if (!controller.signal.aborted) {
        const details = fault.response?.data?.errors;
        if (details) setFieldErrors(Object.fromEntries(Object.entries(details).map(([key, value]) => [key, Array.isArray(value) ? value[0] : value])));
        const explanation = details ? "Check the highlighted details and try again." :
          fault.response?.data?.message || "The agent request could not reach the workspace. Please retry.";
        setError(explanation);
        onError?.(explanation, fault.response?.data);
      }
    } finally {
      if (running.current === controller) {
        running.current = null;
        if (!controller.signal.aborted) setPhase("");
      }
    }
  }

  function send(value = draft) {
    const message = value.trim();
    if (!message) return;
    return run("Processing your request", async signal => {
      const result = await axiosClient.post(base + "/chat", { message, conversation_id: conversation }, config(signal));
      if (signal.aborted) return;
      setDraft(previous => previous.trim() === message ? "" : previous);
      show(result.data);
    }, (explanation, failure) => {
      if (failure?.entries) show(failure);
      else remember([{ id: crypto.randomUUID(), role: "agent", text: explanation, failed: true }]);
    });
  }

  const drilldown = token => run("Loading rental history", async signal => {
    const { data } = await axiosClient.post(thread() + "/drilldown", { token }, config(signal));
    if (!signal.aborted) show(data);
  });
  const applyFilters = (card, fields) => run("Checking the report filters", async signal => {
    const { data } = await axiosClient.post(thread() + "/filters", { ...fields, card_id: card }, config(signal));
    if (!signal.aborted) show(data);
  }, () => setErrorCard(card));
  const prepare = fields => run("Validating the form", async signal => {
    const { data } = await axiosClient.post(thread() + "/prepare", { ...fields, tool: form.tool }, config(signal));
    if (!signal.aborted) { setPending(data); setForm(null); }
  });
  const resolve = decision => run(decision === "confirm" ? "Saving the record" : "Cancelling the action", async signal => {
    try {
      const { data } = await axiosClient.post(thread() + "/resolve", { action_id: pending.action_id, decision }, config(signal));
      if (!signal.aborted) { setPending(null); show(data); }
    } catch (fault) {
      if (!signal.aborted && fault.response?.status === 409) setPending(null);
      throw fault;
    }
  });
  const page = (key, number = 1) => run("Loading the report", async signal => {
    const { data } = await axiosClient.get(thread() + "/report", { ...config(signal), params: { page: number, report_id: key === "latest" ? undefined : key } });
    if (!signal.aborted) setReports(previous => ({ ...previous, [key]: data.data }));
  });
  const download = key => run("Preparing the CSV", async signal => {
    const { data, headers } = await axiosClient.get(thread() + "/report", { ...config(signal), params: { format: "csv", report_id: key === "latest" ? undefined : key }, responseType: "blob" });
    if (signal.aborted) return;
    const url = URL.createObjectURL(data);
    const anchor = document.createElement("a");
    anchor.href = url;
    anchor.download = headers["content-disposition"]?.match(/filename="([a-z0-9.-]+)"/)?.[1] || "intelliride-agent-report.csv";
    anchor.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  });
  const history = () => run("Loading conversations", async signal => {
    const { data } = await axiosClient.get(base + "/conversations", config(signal));
    if (!signal.aborted) setThreads(data.conversations);
  });
  function restart() {
    running.current?.abort();
    running.current = null;
    setPhase("");
    setResumeId(null);
    sessionStorage.removeItem(storageKey);
    setMessages([]);
    setConversation(null);
    setLatest(null);
    setReports({});
    setForm(null);
    setPending(null);
    setDraft("");
    setError("");
  }
  function open(id) {
    if (id === conversation) return;
    restart();
    setResumeId(id);
  }
  return { capabilities, check: () => setHealthRevision(n => n + 1), restoring: !!resumeId, messages, draft, setDraft,
    conversation, busy: !!phase, phase, error, fieldErrors, errorCard, applyFilters, drilldown, reports, latest, form, pending, threads, send, prepare, resolve, page, download, history, open, restart };
}
