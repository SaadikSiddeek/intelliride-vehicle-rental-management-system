import { readFile, readdir } from "node:fs/promises";
import { join } from "node:path";
if (process.env.INTELLIRIDE_COMMUNICATIONS_ISOLATED_QA !== "1" || !process.env.INTELLIRIDE_QA_VERIFICATION) {
  throw new Error("Use an isolated QA schema with all live delivery disabled.");
}
const { browser, clients, login, output, sleep } = await import("./browser-session.mjs");
const fixture = JSON.parse(await readFile(process.env.INTELLIRIDE_QA_VERIFICATION, "utf8"));
try {
  const customer=await browser("CustomerVerification");
  await customer.navigate("/verify/"+fixture.token);
  await customer.wait("document.body?.innerText.includes('Authentic IntelliRide document')", "Public QR verification works");
  await customer.wait("!document.body?.innerText.includes('Synthetic browser customer') && !document.body?.innerText.includes('Current payments')", "Public visitor cannot see customer or payment details");
  await customer.call("Emulation.setDeviceMetricsOverride",{width:390,height:844,deviceScaleFactor:1,mobile:true});
  await customer.screenshot("public-mobile");
  await customer.navigate("/verify/"+fixture.token+"#access="+fixture.access);
  await customer.reload();
  await customer.wait("document.body?.innerText.includes('Synthetic browser customer') && document.body?.innerText.includes('Current payments')","Private email-link authentication restores the authorized details");
  await customer.wait("document.documentElement.scrollWidth <= innerWidth","Private customer layout fits a mobile screen");
  await customer.screenshot("private-mobile");
  await customer.call("Page.setDownloadBehavior",{behavior:"allow",downloadPath:output});
  await customer.text("button","Booking confirmation");
  let file;
  for(let i=0;i<50&&!file;i++){await sleep(200);file=(await readdir(output)).find(name=>name.endsWith(".pdf"));}
  if(!file || !(await readFile(join(output,file))).subarray(0,5).equals(Buffer.from("%PDF-"))) throw new Error("Browser did not receive the real authorized PDF.");
  console.log("PASS Customer — PDF downloaded");
  const admin=await browser("StaffCommunications");
  await login(admin,"Admin");
  await admin.navigate("/customer-communications");
  await admin.wait("document.body?.innerText.toLowerCase().includes('customer communications') && document.body?.innerText.toLowerCase().includes('booking confirmed')","Authorized staff can see the new communication event");
  await admin.evaluate("document.querySelector('input[placeholder=BKG-000001]').scrollIntoView()");
  await admin.fill('input[placeholder="BKG-000001"]','BKG-000001');
  await admin.text('button','Generate available documents');
  await admin.wait("document.body?.innerText.includes('Available documents recorded without sending email')","Staff generation reuses the existing document without email");
  await admin.call('Page.setDownloadBehavior',{behavior:'allow',downloadPath:output});
  await admin.wait("[...document.querySelectorAll('button')].some(button=>button.textContent.trim()==='PDF')", "Staff document actions reload after generation");
  const previousFiles = new Set(await readdir(output));
  await admin.text('button','PDF');
  let staffFile;
  for(let i=0;i<50&&!staffFile;i++){await sleep(200);staffFile=(await readdir(output)).find(name=>name.endsWith('.pdf')&&!previousFiles.has(name));}
  if(!staffFile || !(await readFile(join(output,staffFile))).subarray(0,5).equals(Buffer.from('%PDF-'))) throw new Error('Staff did not receive the authorized PDF.');
  console.log('PASS Staff — PDF downloaded');
  await admin.screenshot("staff");
  if(customer.failures.length || admin.failures.length) throw new Error("Unexpected browser console errors.");
} catch(error) {
  for(const client of clients) await client.screenshot("failure").catch(()=>{});
  throw error;
} finally {
  console.log("Evidence "+output);
  clients.forEach(client=>client.close());
}
