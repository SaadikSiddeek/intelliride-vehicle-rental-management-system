import { useEffect, useRef } from "react";
import { useLocation, useNavigate } from "react-router-dom";

export default function useAgentCreate(allowed, openForm) {
  const { key, state, pathname, search, hash } = useLocation();
  const navigate = useNavigate();
  const consumed = useRef(null);

  useEffect(() => {
    if (!allowed || state?.agentCreate !== true || consumed.current === key) return;
    consumed.current = key;
    void openForm();
    void navigate(pathname + search + hash, { replace: true, state: { ...state, agentCreate: false } });
  }, [allowed, hash, key, navigate, openForm, pathname, search, state]);
}
