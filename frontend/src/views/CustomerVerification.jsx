import { useEffect, useState } from "react";
import { useParams } from "react-router-dom";
import { CarFront, CheckCircle2, FileDown, ShieldCheck, Mail, AlertCircle } from "lucide-react";
import { Button } from "@/components/ui/button";

const api = import.meta.env.VITE_API_BASE_URL.replace(/\/+$/, "") + "/api/customer-verification";
const money = (currency, value) => currency + " " + Number(value).toLocaleString("en-LK", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const publicRequest = async (token, suffix = "", options = {}) => {
  const response = await fetch(api + "/" + encodeURIComponent(token) + suffix, { cache: "no-store", referrerPolicy: "no-referrer", ...options });
  if (!response.ok) {
    const error = new Error((await response.json().catch(() => ({}))).message || "This document is unavailable.");
    error.status = response.status;
    throw error;
  }
  return response;
};

export default function CustomerVerification() {
  const { token } = useParams();
  const [access] = useState(() => new URLSearchParams(window.location.hash.slice(1)).get("access") || "");
  const [publicData, setPublicData] = useState(null);
  const [details, setDetails] = useState(null);
  const [selectedPhoto, setSelectedPhoto] = useState(0);
  const [loading, setLoading] = useState(true);
  const [notice, setNotice] = useState("");
  const [failure, setFailure] = useState("");
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (window.location.hash) window.history.replaceState(window.history.state, "", window.location.pathname);
    const abort = new AbortController();
    const load = async () => {
      try {
        const result = await publicRequest(token, "", { signal: abort.signal });
        setPublicData(await result.json());
        if (access) {
          try {
            const privateResult = await publicRequest(token, "/details", { signal: abort.signal, headers: { "X-Document-Access": access } });
            setDetails(await privateResult.json());
          } catch (error) {
            if (!abort.signal.aborted) setNotice(error.status === 403 ? "Your private link has expired. Request a new link below." : error.message);
          }
        }
      } catch (error) {
        if (!abort.signal.aborted) setFailure(error.status === 410 ? "This verification link has expired or been revoked." : "This verification reference could not be found.");
      } finally {
        if (!abort.signal.aborted) setLoading(false);
      }
    };
    void load();
    return () => abort.abort();
  }, [token, access]);
  async function requestAccess() {
    setBusy(true); setNotice("");
    try {
      const response = await publicRequest(token, "/access", { method: "POST" });
      setNotice((await response.json()).message);
    } catch (error) {
      setNotice(error.message);
    } finally { setBusy(false); }
  }
  async function download(path, name) {
    try {
      const response = await publicRequest(token, path, { headers: { "X-Document-Access": access } });
      const url = URL.createObjectURL(await response.blob());
      const link = document.createElement("a");
      link.href = url; link.download = name;
      link.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) { setNotice(error.message); }
  }
  const gallery = details?.vehicle.gallery?.length ? details.vehicle.gallery : details?.vehicle.image ? [details.vehicle.image] : [];
  return <main className="min-h-screen bg-slate-100 text-slate-900 px-4 py-8 sm:py-12">
    <div className="mx-auto max-w-4xl space-y-5">
      <header className="flex items-center justify-between text-slate-800"><a href="/" className="flex gap-2 items-center font-bold tracking-tight text-xl"><CarFront size={27}/>IntelliRide</a><span className="flex gap-1.5 items-center text-xs font-medium"><ShieldCheck size={16}/>Document verification</span></header>
      {loading ? <section aria-busy="true" className="rounded-2xl bg-white p-8 animate-pulse"><div className="bg-slate-200 h-8 w-2/3 rounded"/><div className="bg-slate-100 h-32 mt-5 rounded"/></section> :
      failure ? <section className="rounded-2xl bg-white border p-8 space-y-3"><AlertCircle className="text-amber-600" size={32}/><h1 className="text-2xl font-semibold">Verification unavailable</h1><p>{failure}</p></section> :
      <>
        <section className="rounded-2xl overflow-hidden bg-white border border-slate-200">
          <div className="bg-[#17396f] text-white p-6 sm:p-9"><div className="flex gap-2 items-center text-sm text-blue-100"><CheckCircle2 size={18}/>{publicData.valid ? "Authentic IntelliRide document" : "Cancelled document"}</div><h1 className="text-3xl font-semibold mt-3">{publicData.title}</h1><p className="mt-2 text-blue-100">{publicData.reference}</p></div>
          <div className="grid grid-cols-2 sm:grid-cols-3 gap-5 p-6"><div><span className="text-xs text-slate-500">Vehicle</span><p className="font-semibold">{publicData.vehicle}</p></div><div><span className="text-xs text-slate-500">Booking status</span><p className="font-semibold">{publicData.status}</p></div><div><span className="text-xs text-slate-500">Issued (Sri Lanka time)</span><p className="font-semibold">{publicData.issue_date}</p></div></div>
        </section>
        {!details && <section className="rounded-2xl bg-white border border-slate-200 p-6 sm:p-8"><h2 className="text-xl font-semibold">Access your booking and documents</h2><p className="text-slate-600 my-3">A private link can be sent to the email address registered for this booking.</p><Button disabled={busy} onClick={requestAccess}><Mail size={16}/>{busy ? "Requesting…" : "Send secure access link"}</Button></section>}
        {notice && <p role="status" className="rounded-xl bg-blue-50 border border-blue-200 p-4 text-sm text-blue-900">{notice}</p>}
        {details && <>
          <section className="rounded-2xl bg-white border overflow-hidden">
            {!!gallery.length && <><img className="w-full max-h-80 object-contain bg-slate-50" alt={details.vehicle.name} src={gallery[selectedPhoto] || gallery[0]}/>{gallery.length>1 && <div className="flex gap-2 overflow-x-auto p-3">{gallery.map((photo,index)=><button key={index} type="button" aria-label={"Show vehicle photograph "+(index+1)} aria-pressed={selectedPhoto===index} onClick={()=>setSelectedPhoto(index)} className={"shrink-0 rounded-lg overflow-hidden border-2 "+(selectedPhoto===index?"border-blue-800":"border-transparent")}><img src={photo} alt="" className="h-16 w-24 object-cover"/></button>)}</div>}</>}
            <div className="p-6"><h2 className="text-xl font-semibold">{details.vehicle.name}</h2><p className="text-slate-600 mt-1">{[details.vehicle.registration,details.vehicle.year,details.vehicle.category,details.vehicle.fuel,details.vehicle.transmission,details.vehicle.seats && details.vehicle.seats+" seats"].filter(Boolean).join(" · ") }</p><p className="mt-4">{details.message}</p></div>
          </section>
          <div className="grid gap-5 md:grid-cols-2">
            <section className="rounded-2xl bg-white border p-6"><h2 className="font-semibold text-lg mb-4">Rental details</h2><p className="text-xs text-slate-500 mb-3">All rental times are Asia/Colombo.</p><dl className="space-y-3"><div><dt className="text-slate-500 text-xs">Customer</dt><dd>{details.customer.name}</dd></div>{Object.entries(details.details).map(([key, value]) => <div key={key}><dt className="text-slate-500 text-xs">{key}</dt><dd>{value}</dd></div>)}</dl></section>
            <section className="rounded-2xl bg-white border p-6"><h2 className="font-semibold text-lg mb-2">Financial summary</h2><span className="text-sm font-semibold text-[#17396f]">{details.payment_status} at document issue</span><dl className="mt-4 divide-y">{Object.entries(details.financial).map(([key,value]) => <div key={key} className={"flex justify-between gap-2 py-3 text-sm "+(key === "Outstanding balance" ? "font-bold text-[#17396f]" : "")}><dt>{key}</dt><dd>{money(details.company.currency || "LKR", value)}</dd></div>)}</dl>{!!Object.entries(details.charge_breakdown || {}).length && <><h3 className="font-semibold mt-4">Included charge details</h3><dl className="divide-y">{Object.entries(details.charge_breakdown).map(([label,value])=><div key={label} className="flex justify-between py-2 text-sm"><dt>{label}</dt><dd>{money(details.company.currency || "LKR",value)}</dd></div>)}</dl></>}</section>
          </div>
          <section className="rounded-2xl bg-white border p-6"><h2 className="font-semibold text-lg mb-4">Current payments</h2><p className="text-sm text-slate-500">Current booking status: {details.current_status}</p><p className="text-lg font-bold mt-2">Outstanding {money(details.company.currency || "LKR", details.current_balance)}</p>{details.payment_history.map((payment,index)=><div key={index} className="flex justify-between border-b py-2 text-sm"><span>{payment.date} · {payment.method}</span><strong>{money(details.company.currency || "LKR",payment.amount)}</strong></div>)}</section>
          <section className="rounded-2xl bg-white border p-6"><h2 className="font-semibold text-lg mb-4">Your documents</h2>{!details.documents.length && <p className="text-sm text-slate-500">No documents are available yet.</p>}{details.documents.map(document => <button key={document.id} onClick={() => download("/documents/" + document.id, "IntelliRide-" + document.title + ".pdf")} className="w-full flex items-center justify-between p-3 border-b text-left hover:bg-slate-50"><span>{document.title}</span><FileDown size={18}/></button>)}
          {!!details.identity_documents.length && <><h3 className="font-semibold mt-5 mb-2">Private identification documents</h3>{details.identity_documents.map(document => <button key={document.id} onClick={() => download("/identity/" + document.id, document.kind)} className="w-full flex justify-between items-center p-3 border-b text-left"><span>{document.kind.replaceAll("_"," ")}</span><FileDown size={18}/></button>)}</>}
          </section>
          {details.company.phone && <a className="underline text-sm" href={"tel:" + details.company.phone}>Contact IntelliRide support</a>}
        </>}
      </>}
      <footer className="text-center text-xs text-slate-500 py-3">IntelliRide · Vehicle rental documents</footer>
    </div>
  </main>;
}
