import { useCallback, useEffect, useState } from "react";
import { Download, RefreshCw, ShieldOff } from "lucide-react";
import axiosClient from "@/axios-client";
import PageHeader from "@/components/PageHeader";
import { Button } from "@/components/ui/button";

const sqlTime = value => new Date(value.includes("T") ? value : value.replace(" ","T")+"Z");
const colomboTime = value => new Intl.DateTimeFormat("en-LK",{dateStyle:"medium",timeStyle:"short",timeZone:"Asia/Colombo"}).format(sqlTime(value));

export default function CustomerCommunications() {
  const [rows,setRows] = useState([]);
  const [loading,setLoading] = useState(true);
  const [error,setError] = useState("");
  const [working,setWorking] = useState("");
  const [reference,setReference] = useState("");
  const [notice,setNotice] = useState("");
  const load = useCallback(async () => {
    setLoading(true); setError("");
    try { const { data } = await axiosClient.get("/customer-communications"); setRows(data); }
    catch (fault) { setError(fault.response?.data?.message || "Communication history could not be loaded."); }
    finally { setLoading(false); }
  },[]);
  useEffect(() => {
    const controller = new AbortController();
    axiosClient.get("/customer-communications", { signal:controller.signal }).then(({data}) => {
      if (!controller.signal.aborted) setRows(data);
    }).catch(fault => {
      if (!controller.signal.aborted) setError(fault.response?.data?.message || "Communication history could not be loaded.");
    }).finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  },[]);
  const action = async (row, type) => {
    setWorking(row.id); setError(""); setNotice("");
    try {
      if (type === "pdf") {
        const response = await axiosClient.get("/customer-communications/" + row.id + "/pdf",{responseType:"blob"});
        const url = URL.createObjectURL(response.data);
        const link = document.createElement("a"); link.href=url; link.download="IntelliRide-"+row.kind+".pdf"; link.click(); setTimeout(()=>URL.revokeObjectURL(url),1000);
      } else if (type === "verification") {
        const {data}=await axiosClient.get("/customer-communications/"+row.id+"/verification");
        await navigator.clipboard.writeText(data.url); setNotice("Verification link copied.");
      } else { await axiosClient.post("/customer-communications/"+row.id+"/"+type); await load(); if(type === "access") setNotice("Customer access email queued."); }
    } catch (fault) { setError(fault.response?.data?.message || "The requested action could not be completed."); }
    finally { setWorking(""); }
  };
  const generate = async event => {
    event.preventDefault(); setWorking("generate"); setError(""); setNotice("");
    try { const {data}=await axiosClient.post("/customer-communications/generate",{reference:reference.trim().toUpperCase()}); setNotice(data.message); await load(); }
    catch(fault){setError(fault.response?.data?.message || "Unable to generate documents.");}
    finally{setWorking("");}
  };
  const pdfTypes = ["booking_confirmed","rental_activated","advance_received","payment_received","rental_completed","invoice_paid","refund_recorded"];
  return <div className="p-4 sm:p-6 space-y-5">
    <PageHeader title="Customer communications" description="Transaction documents, email delivery attempts and verification access."/>
    <form onSubmit={generate} className="flex flex-wrap gap-2 items-end"><label className="text-sm">Booking reference<input value={reference} onChange={e=>setReference(e.target.value)} placeholder="BKG-000001" className="block border rounded-md p-2 bg-background mt-1" required/></label><Button type="submit" disabled={working==="generate"}>Generate available documents</Button></form>
    {notice && <p role="status" className="text-sm text-muted-foreground">{notice}</p>}
    <div className="flex justify-end"><Button variant="outline" disabled={loading} onClick={load}><RefreshCw size={16}/>Refresh</Button></div>
    {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
    <div className="rounded-xl border bg-card overflow-x-auto">
      {loading ? <p className="p-5 text-sm text-muted-foreground">Loading communications…</p> : !rows.length ? <p className="p-5 text-sm text-muted-foreground">No communication events have been recorded.</p> :
      <table className="w-full text-left text-sm"><thead className="text-muted-foreground border-b"><tr>{["Event","Booking","Delivery","Attempts","Recorded","Verification","Actions"].map(label=><th key={label} className="p-3 font-medium whitespace-nowrap">{label}</th>)}</tr></thead><tbody>{rows.map(row=><tr key={row.id} className="border-b last:border-0"><td className="p-3 capitalize">{row.kind.replaceAll("_"," ")}</td><td className="p-3">{row.booking_reference}</td><td className="p-3 capitalize">{row.status.replaceAll("_"," ")}{row.failure_code && <div className="text-muted-foreground text-xs">{row.failure_code.replaceAll("_"," ")}</div>}</td><td className="p-3">{row.attempts}</td><td className="p-3 whitespace-nowrap">{colomboTime(row.created_at)}</td><td className="p-3">{row.revoked_at ? "Revoked" : sqlTime(row.verification_expires_at) <= new Date() ? "Expired" : "Active"}</td><td className="p-3"><div className="flex gap-2">{pdfTypes.includes(row.kind) && <Button size="sm" variant="outline" disabled={working===row.id} onClick={()=>action(row,"pdf")}><Download size={15}/>PDF</Button>}{!row.revoked_at && <><Button size="sm" variant="outline" disabled={working===row.id} onClick={()=>action(row,"verification")}>Copy link</Button><Button size="sm" variant="outline" disabled={working===row.id} onClick={()=>{if(window.confirm("Email a fresh private access link to the recorded customer?")) void action(row,"access");}}>Send access</Button><Button size="sm" variant="outline" disabled={working===row.id} onClick={()=>{if(window.confirm("Revoke this document verification and private access?")) void action(row,"revoke");}}><ShieldOff size={15}/>Revoke</Button></>}{row.status==="failed" && row.failure_code==="preparation_failed" && row.attempts<3 && <Button size="sm" disabled={working===row.id} onClick={()=>action(row,"retry")}>Retry</Button>}</div></td></tr>)}</tbody></table>}
    </div>
  </div>;
}
