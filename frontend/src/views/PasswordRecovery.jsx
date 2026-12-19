import { useState, useEffect } from "react";
import { Link, useLocation } from "react-router-dom";
import { Button } from "@/components/ui/button";

const base = import.meta.env.VITE_API_BASE_URL.replace(/\/+$/, "") + "/api";
export default function PasswordRecovery() {
  const resetting = useLocation().pathname === "/reset-password";
  const [params] = useState(() => new URLSearchParams(window.location.hash.slice(1)));
  const [email,setEmail] = useState(params.get("email") || "");
  const [password,setPassword] = useState("");
  const [confirmation,setConfirmation] = useState("");
  const [notice,setNotice] = useState("");
  const [busy,setBusy] = useState(false);
  useEffect(() => { if(window.location.hash) window.history.replaceState(window.history.state,"",window.location.pathname); },[]);
  async function submit(event) {
    event.preventDefault(); setBusy(true); setNotice("");
    const body=resetting?{email,token:params.get("token"),password,password_confirmation:confirmation}:{email};
    try {
      const response=await fetch(base + (resetting?"/password/reset":"/password/request"),{method:"POST",headers:{"Content-Type":"application/json","Accept":"application/json"},body:JSON.stringify(body),referrerPolicy:"no-referrer"});
      const data=await response.json();
      setNotice(data.message || "Request could not be completed.");
    } catch { setNotice("The service is unavailable. Please retry."); }
    finally { setBusy(false); }
  }
  return <main className="min-h-screen grid place-items-center bg-slate-100 p-5 text-slate-900"><form onSubmit={submit} className="w-full max-w-md bg-white border border-slate-200 rounded-2xl p-8 space-y-5"><Link to="/" className="font-bold text-[#17396f] text-xl">IntelliRide</Link><h1 className="text-2xl font-semibold">{resetting?"Reset your password":"Recover your account"}</h1><label className="block text-sm font-medium">Email address<input required type="email" value={email} onChange={e=>setEmail(e.target.value)} className="w-full border rounded-lg p-3 mt-2"/></label>{resetting && <><label className="block text-sm font-medium">New password<input required minLength={12} type="password" value={password} onChange={e=>setPassword(e.target.value)} className="w-full border rounded-lg p-3 mt-2"/></label><label className="block text-sm font-medium">Confirm password<input required minLength={12} type="password" value={confirmation} onChange={e=>setConfirmation(e.target.value)} className="w-full border rounded-lg p-3 mt-2"/></label></>}<Button type="submit" disabled={busy || (resetting && !params.get("token"))} className="w-full">{busy?"Please wait…":resetting?"Reset password":"Send reset link"}</Button>{notice && <p role="status" className="text-sm">{notice}</p>}<Link to="/login" className="block text-sm underline">Back to sign in</Link></form></main>;
}
