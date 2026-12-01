import assert from "node:assert/strict";
import { browser, clients, login, output, sleep } from "./browser-session.mjs";

const wall = date => {
  const parts = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Colombo", year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).formatToParts(date);
  const p = Object.fromEntries(parts.map(({type,value}) => [type,value]));
  return p.year + "-" + p.month + "-" + p.day + "T" + p.hour + ":" + p.minute;
};
const find = (selector, needle) => "Array.from(document.querySelectorAll(" + JSON.stringify(selector) + ")).some(node => node.textContent.includes(" + JSON.stringify(needle) + "))";

try {
  const admin = await browser("Rental", { acceptDialog: message => message.startsWith("Change this booking to Confirmed?") });
  await admin.call("Emulation.setDeviceMetricsOverride", { width: 1366, height: 850, deviceScaleFactor: 1, mobile: false });
  await login(admin, "Admin");
  const open = async (path, text) => {
    await admin.navigate(path);
    await admin.wait(find("button",text), "Opened " + path);
    await admin.text("button", text);
    await admin.wait("!!document.querySelector('.form-drawer-body')", text + " form opened");
  };
  const field = async (id, value) => admin.fill("#" + id, value);
  const date = async (id, value) => admin.evaluate("document.getElementById(" + JSON.stringify(id) + ")._flatpickr.setDate(" + JSON.stringify(value) + ", true)");
  const select = async (id, value) => admin.evaluate("(" + ((id, value) => {
    const field = document.getElementById(id);
    Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, "value").set.call(field, value);
    field.dispatchEvent(new Event("change", { bubbles: true }));
  }).toString() + ")(" + JSON.stringify(id) + "," + JSON.stringify(value) + ")");
  const activateSelect = async id => {
    const selector = '#'+id;
    const point=await admin.evaluate("(() => { const node=document.querySelector(" + JSON.stringify(selector) + ").closest('.select2__control'); node.scrollIntoView({block:'center'}); const b=node.getBoundingClientRect(); return {x:b.right-20,y:(b.top+b.bottom)/2}; })()");
    await admin.call("Input.dispatchMouseEvent",{type:"mousePressed",...point,button:"left",buttons:1,clickCount:1});
    await admin.call("Input.dispatchMouseEvent",{type:"mouseReleased",...point,button:"left",buttons:0,clickCount:1});
  };
  const choose = async (id, snippet) => {
    await admin.wait("document.getElementById(" + JSON.stringify(id) + ")?.disabled === false", id + " selector enabled");
    await sleep(380);
    await activateSelect(id);
    await admin.wait(find(".select2__option", snippet), id + " option listed");
    await admin.evaluate("Array.from(document.querySelectorAll('.select2__option')).find(node => node.textContent.includes(" + JSON.stringify(snippet) + ")).click()");
  };
  const drawer = label => admin.text(".form-drawer-footer button", label);
  const tick = name => admin.click("input[name='" + name + "']");
  const awaitChange = async (selector, needle, label) => admin.wait(find(selector,needle),label);
  const latestRow = selector => admin.evaluate("document.querySelector(" + JSON.stringify(selector + " .tabulator-row") + ")?.innerText");
  const openRow = (selector, action) => admin.pointerClick(selector + " .tabulator-row:first-child button[data-action='" + action + "']");
  const cust = "QA Rental " + Date.now().toString(36);
  await open("/customer-management/manage", "Add Customer");
  await field("full_name", cust);
  await field("mobile", "0770000000");
  await drawer("Save Customer");
  await awaitChange(".tabulator-row", cust, "Customer persisted in MySQL");
  await open("/booking-management/manage", "Add Booking");
  await choose("customer_id", cust);
  const start = Date.now() + 5 * 60000;
  const pickup = wall(new Date(start)), expected = wall(new Date(start + 86400000));
  await date("pickup_at",pickup);
  await date("expected_return_at",expected);
  await choose("vehicle_id","QA-001");
  await choose("package_id","QA Daily");
  await admin.wait("document.querySelector('.form-drawer-body')?.textContent.includes('Estimated total') || !!document.querySelector('#agreed_rate')","Quote fields shown");
  await drawer("Save Booking");
  await awaitChange(".tabulator-row",cust,"Draft booking persisted");
  assert((await latestRow("#booking-tb")).includes("Draft"),"Draft status missing");
  await openRow("#booking-tb","open");
  await admin.wait(find("button","Confirm saved booking"),"Draft reopened for confirmation");
  await admin.text("button","Confirm saved booking");
  await awaitChange("#booking-tb .tabulator-row","Confirmed","Booking confirmed");
  await open("/booking-management/manage", "Add Booking");
  await choose("customer_id",cust);
  await date("pickup_at",pickup);
  await date("expected_return_at",expected);
  await activateSelect("vehicle_id");
  await admin.wait("!!document.querySelector('.select2__menu') && !document.querySelector('.select2__menu')?.textContent.includes('QA-001') && !document.querySelector('.select2__menu')?.textContent.includes('Loading')","Overlapping reservation excludes vehicle");
  await admin.click("button[aria-label='Close form']");
  await open("/active-rental-management/manage","New Handover");
  await choose("booking_id",cust);
  await admin.wait(find("button", "Refresh eligibility"), "Server returned the handover eligibility window");
  await admin.wait("!!document.querySelector('#driver_name')", "Handover driver fields loaded");
  for(const [id,value] of Object.entries({driver_name:cust,driver_document_number:"QA-NIC",driver_licence_number:"QA-LIC",starting_odometer:"1000",pickup_fuel_litres:"20.000",condition_notes:"Synthetic QA inspection",agreement_reference:"QA Agreement"})) await field(id,value);
  await date("driver_licence_expiry",wall(new Date(start + 86400000*180)).slice(0,10));
  for(const name of ["identity_verified","licence_verified","agreement_accepted"]) await tick(name);
  await admin.wait(find(".form-drawer-body", "up to 30 minutes before"), "Pickup guidance matches the allowed window");
  await field("starting_odometer", "1001");
  await admin.text("button", "Refresh eligibility");
  await admin.wait("Array.from(document.querySelectorAll('button')).some(button => button.textContent.trim() === 'Refresh eligibility' && !button.disabled)", "Refreshed server eligibility");
  await admin.wait("document.querySelector('#starting_odometer')?.value === '1001'", "Eligibility refresh preserves entered odometer");
  await field("starting_odometer", "1000");
  const actualPickup = wall(new Date());
  assert(actualPickup < pickup, "The end-to-end fixture should exercise a pickup before the reserved start.");
  await date("actual_pickup_at", actualPickup);
  await drawer("Activate Rental");
  await awaitChange("#rental-tb .tabulator-row",cust,"Rental became active");
  await open("/return-management/manage","New Return Assessment");
  await choose("rental_id",cust);
  await date("actual_return_at",wall(new Date()));
  await field("ending_odometer","1120");
  await field("return_fuel_litres","20.000");
  await field("condition_notes","Synthetic QA return inspection");
  await select("status","Pending Review");
  await drawer("Save Assessment");
  await awaitChange("#return-tb .tabulator-row","Pending Review","Return saved for review");
  await admin.pointerClick("#return-tb .tabulator-row:first-child button");
  await admin.wait("!!document.querySelector('#review_notes')","Return review and charge breakdown opened");
  await awaitChange(".form-drawer-body","1,500","Extra mileage charge reconciled");
  await field("review_notes","Synthetic QA approval of observed mileage and charges.");
  await tick("review_approved");
  await admin.text("button","Finalize Reviewed Return");
  await awaitChange("#return-tb .tabulator-row","Finalized","Reviewed return finalised");
  await admin.navigate("/invoice-management/manage");
  await awaitChange("#finance-tb .tabulator-row",cust,"Invoice issued automatically");
  await awaitChange("#finance-tb .tabulator-row","Unpaid","Invoice initially unpaid");
  await open("/payment-management/manage","Record Payment");
  await choose("invoice_id",cust);
  await admin.wait(find(".form-drawer-body","9,500"),"Invoice balance reflects stored rental and mileage charges");
  await field("amount","9500.00");
  await date("paid_on",wall(new Date()).slice(0,10));
  await tick("approved");
  await drawer("Record Authorized Entry");
  await awaitChange("#finance-tb .tabulator-row","9,500","Payment recorded");
  await admin.navigate("/invoice-management/manage");
  await awaitChange("#finance-tb .tabulator-row","Paid","Invoice shows paid");
  await admin.navigate("/dashboard");
  await admin.wait(find(".ops-money-card","9,500"),"Dashboard reflects completed transaction");
  await admin.screenshot("completed-dashboard");
  await admin.navigate("/reports/financial");
  await admin.wait("Boolean(document.querySelector('#report_period')?._flatpickr)","Financial report loaded");
  const today=wall(new Date()).slice(0,10);
  await date("report_period",[today,today]);
  await admin.text("button","Apply Filters");
  await awaitChange("#report-tb","9,500","Financial report reconciles the completed payment");
  assert.equal(admin.failures.length, 0, "Unexpected browser error or warning.");
  assert.equal(admin.statuses.filter(item => item.status >= 500).length, 0, "Unexpected API server error.");
} catch(error) {
  await Promise.allSettled(clients.map(client => client.screenshot?.("failure")));
  for (const client of clients) {
    const context = await client.evaluate?.("Array.from(document.querySelectorAll('.form-drawer-body [role=alert],.form-drawer-body [aria-invalid=true],[role=alert]')).slice(0,10).map(node => node.textContent || node.id).filter(Boolean)").catch(() => []);
    if(context?.length) console.log("Form observations " + JSON.stringify(context));
  }
  console.error(error.message);
  process.exitCode=1;
} finally {
  for(const client of clients) {
    console.log(client.name + " API " + JSON.stringify({requests:client.requests.length, nonOk:client.statuses.filter(item=>item.status>=400).slice(-15), last:client.statuses.slice(-8)}));
    console.log("Console observations " + JSON.stringify(client.failures.slice(0,15)));
    client.close();
  }
  console.log("Browser evidence directory " + output);
}
