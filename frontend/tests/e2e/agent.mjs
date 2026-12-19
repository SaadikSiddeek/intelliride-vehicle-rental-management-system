import { randomInt } from "node:crypto";
import { readdir, readFile } from "node:fs/promises";
import { join } from "node:path";
if (process.env.INTELLIRIDE_AGENT_ISOLATED_QA !== "1" || !process.env.INTELLIRIDE_QA_ACCOUNTS) {
  throw new Error("Use an isolated disposable IntelliRide database and set INTELLIRIDE_AGENT_ISOLATED_QA=1 and INTELLIRIDE_QA_ACCOUNTS.");
}
const { browser, clients, login, output, sleep } = await import("./browser-session.mjs");
const suffix = randomInt(1000000, 9999999);
const count = client => client.evaluate("[...document.querySelectorAll('.agent-message > .agent-report dt')].find(node=>node.textContent==='Registered customers')?.nextElementSibling?.textContent");

try {
 const a=await browser("BusinessAgent");
 await login(a,"Admin");
 await a.navigate("/ai/agent");
 await a.wait("document.body?.textContent.includes('Agent ready')","Agent online");
 async function ask(text, expected) {
   await a.fill(".agent-composer textarea",text);
   await a.click(".agent-composer button");
   await a.wait("document.querySelector(\".agent-thread article.user\") && Array.from(document.querySelectorAll(\".agent-thread article.user\")).at(-1)?.innerText.includes("+JSON.stringify(text)+") && document.querySelector(\".agent-workspace\")?.textContent.includes("+JSON.stringify(expected)+") && !document.body?.textContent.includes('Working on your request')",text,58);
 }
 const input = ".agent-composer textarea";
 await a.fill(input,"Hi");
 await a.evaluate("document.querySelector('.agent-composer textarea').focus()");
 const sendKey = async (shift = false) => {
   for (const type of ["keyDown", "keyUp"]) {
     await a.call("Input.dispatchKeyEvent", { type, key: "Enter", code: "Enter", windowsVirtualKeyCode: 13,
       ...(shift ? { modifiers: 8, ...(type === "keyDown" ? { text: "\r" } : {}) } : {}) });
   }
 };
 await sendKey();
 await a.wait("document.querySelector('.agent-thread')?.innerText.includes('Hello! How can I help') && !document.querySelector('.agent-customer')", "Enter sends a greeting without opening a creation form");
 await a.fill(input,"Hello");
 await a.evaluate("document.querySelector('.agent-composer textarea').focus()");
 const compactHeight = await a.evaluate("document.querySelector('.agent-composer textarea').offsetHeight");
 await sendKey(true);
 await a.wait("document.querySelector('.agent-composer textarea').value.endsWith(String.fromCharCode(10))", "Shift + Enter inserts a newline");
 await a.wait("document.querySelector('.agent-composer textarea').offsetHeight > " + compactHeight, "Multiline input grows");
 await sendKey();
 await a.wait("document.querySelectorAll('.agent-thread article.user').length === 2 && document.querySelector('.agent-composer textarea').value === ''", "Composer clears and preserves both turns");
 await ask("Good morning","How can I help");
 await ask("Thank you","You're welcome");
 await ask("What can you do?","Prepare vehicle brand");
 await ask("Create a customer","New customer");
 await ask("Actually, create a brand instead","New vehicle brand");
 await a.wait("document.querySelector('input[name=brand_name]') && !document.querySelector('input[name=full_name]')","Brand task replaces the active customer form");
 await ask("Cancel this action","pending action was cancelled");
 const brand = "QA Agent " + suffix;
 await ask("Add " + brand + " as a brand","New vehicle brand");
 await a.wait("document.querySelector('input[name=brand_name]')?.value === " + JSON.stringify(brand), "Brand name stays accurate");
 await a.text("button","Review brand");
 await a.wait("!!document.querySelector('[aria-label=\"Confirm vehicle brand creation\"]')","Real brand preview shown");
 await a.text("button","Confirm and create");
 await a.wait("document.querySelector('.agent-thread')?.textContent.includes('Vehicle brand created.')", "Confirmed brand written to MySQL");
 for (const [question, label, title] of [
   ["Create a vehicle", "Register a vehicle", "Register Vehicle"],
   ["Create a vehicle model", "Create a vehicle model", "Add Vehicle Model"],
   ["Create a rental package", "Create a rental package", "Add Rental Package"],
   ["Create a booking", "Create a booking in the full form", "Add Booking"],
 ]) {
   await ask(question,label);
   await a.text(".agent-workflow", label);
   await a.wait("!!document.querySelector('.form-drawer-body')", title + " opens the existing create drawer");
   await a.navigate("/ai/agent");
   await a.wait("document.body?.textContent.includes('Agent ready')", "Returned to the saved Agent conversation");
 }
 await ask("Show all brands","Vehicle brands");
 await a.wait("document.querySelector('.agent-report')?.textContent.includes(" + JSON.stringify(brand) + ")", "Brands report contains the saved brand");
 await ask("How many registered customers do we have?","Registered customers");
 const originalCount = Number(await count(a));
 await ask("Show all active rentals with customer names and expected return dates.","Active rentals");
 await ask("Only show rentals due today.","Asia/Colombo");
 const today = new Intl.DateTimeFormat("sv-SE", { timeZone: "Asia/Colombo", dateStyle: "short" }).format(new Date());
 await a.wait("Array.from(document.querySelectorAll('.agent-message > .agent-report p time')).filter(node => node.dateTime === " + JSON.stringify(today) + ").length === 2", "Due-today report uses the Colombo date");
 await ask("Export this report as CSV.","Download the current report as CSV.");
 await a.call("Page.setDownloadBehavior",{behavior:"allow",downloadPath:output});
 await a.text(".agent-message > .agent-report button","Download CSV");
 let csv;
 for(let i=0;i<50;i++){csv=(await readdir(output)).find(file=>file.endsWith(".csv")); if(csv)break;await sleep(200);}
 if(!csv || !(await readFile(join(output,csv),"utf8")).includes("Expected Return")) throw Error("Agent CSV was missing the rental columns");
 console.log("PASS CSV downloaded with expected headers");
 await ask("Create a customer.","New customer");
 await a.fill("input[name=full_name]","Synthetic agent browser customer " + suffix);
 await a.fill("input[name=mobile]","000" + suffix);
 await a.evaluate("(() => {const node=document.querySelector('[name=customer_type]'); node.value='Local';node.dispatchEvent(new Event('change',{bubbles:true}));})()");
 await a.text("button","Review customer");
 await a.wait("!!document.querySelector('[aria-label=\"Confirm customer creation\"]')","Customer preview shown");
 await a.text("button","Confirm and create");
 await a.wait("document.querySelector('.agent-thread')?.textContent.includes('Customer created.')","Customer created and reference displayed");
 await ask("How many registered customers do we have now?","Registered customers");
 if (Number(await count(a)) !== originalCount + 1) throw Error("The customer count did not increase by one");
 console.log("PASS customer count reflects the new database row");
 await a.wait("Array.from(document.querySelectorAll('.agent-thread details summary')).some(node => node.textContent.includes('Active rentals'))", "Earlier reports remain in the transcript");
 await a.evaluate("document.querySelector('.agent-thread').scrollTop = 0");
 await a.wait("!!document.querySelector('.agent-jump')", "Scrollable timeline offers Jump to latest");
 await a.click(".agent-jump");
 await a.wait("!document.querySelector('.agent-jump')", "Jump to latest returns to the composer");
 for (const [width, height] of [[1366, 850], [1024, 768], [768, 1024], [390, 844]]) {
   await a.call("Emulation.setDeviceMetricsOverride", { width, height, deviceScaleFactor: 1, mobile: width < 500 });
   await a.wait("(() => {const area=document.querySelector('.agent-thread'); const form=document.querySelector('.agent-composer'); const shell=document.querySelector('.workspace-content'); return area.clientHeight>0 && form.getBoundingClientRect().bottom<=innerHeight && shell.scrollHeight-shell.clientHeight<=2 && shell.scrollWidth-shell.clientWidth<=2;})()", "Composer and timeline fit " + width + "×" + height);
 }
 await a.wait("(() => { const button=document.querySelector('.agent-composer button').getBoundingClientRect(); return [...document.querySelectorAll('.floating-tool-launcher')].every(launcher => { const box=launcher.getBoundingClientRect(); return button.right<=box.left || box.right<=button.left || button.bottom<=box.top || box.bottom<=button.top; }); })()", "Mobile floating launchers do not cover Send");
 await a.screenshot("mobile");
 const themeToggle = 'button[aria-label="Switch to dark mode"]';
 if (await a.evaluate('!!document.querySelector(' + JSON.stringify(themeToggle) + ')')) await a.click(themeToggle);
 await a.wait("document.documentElement.classList.contains('dark') && !!document.querySelector('.agent-composer')", "Agent remains usable in dark mode");
 await a.screenshot("dark-mobile");
 await a.click('button[aria-label="Switch to light mode"]');
 await a.call("Emulation.clearDeviceMetricsOverride");
 const conversationId = await a.evaluate("Object.keys(sessionStorage).find(key => key.startsWith('intelliride-agent-conversation.')) && sessionStorage.getItem(Object.keys(sessionStorage).find(key => key.startsWith('intelliride-agent-conversation.')))");
 if (!conversationId) throw Error("The active conversation was not saved");
 await a.click('.agent-workspace button[aria-label="New conversation"]');
 await a.click('.agent-workspace button[aria-label="Conversation history"]');
 await a.wait("!!document.querySelector('.agent-history button')", "Recent conversations listed");
 await a.click('.agent-history button[data-conversation="' + conversationId + '"]');
 await a.wait("document.querySelector('.agent-thread')?.innerText.includes('Customer created.')", "Opened an earlier saved conversation from history");
 await a.navigate("/settings");
 await a.wait("!!document.querySelector('.settings-rail')","Settings opened");
 await a.text(".settings-rail button","Floating Tools");
 await a.wait("document.querySelector('[aria-label=\"Enable Floating AI Agent\"]')?.disabled === false","Agent toggle enabled");
 if(await a.evaluate("document.querySelector('[aria-label=\"Enable Floating AI Agent\"]').checked === false")) await a.click('[aria-label="Enable Floating AI Agent"]');
 await a.wait("!!document.querySelector('.floating-tool-agent')","Agent launcher shows");
 const launcher = await a.evaluate("(() => {const r=document.querySelector('.floating-tool-agent').getBoundingClientRect(); return {x:r.x+23,y:r.y+23};})()");
 const moved = { x: launcher.x - 105, y: launcher.y - 40 };
 for (const gesture of [
   { type: "mousePressed", ...launcher, button: "left", buttons: 1, clickCount: 1 },
   { type: "mouseMoved", ...moved, button: "left", buttons: 1 },
   { type: "mouseReleased", ...moved, button: "left", buttons: 0, clickCount: 1 },
 ]) await a.call("Input.dispatchMouseEvent", gesture);
 const position = "Math.abs(document.querySelector('.floating-tool-agent')?.getBoundingClientRect().x + 23 - " + moved.x + ") < 3";
 await a.wait(position, "Agent launcher moved");
 await a.click(".floating-tool-agent");
 await a.wait("document.querySelector('.agent-thread')?.textContent.includes('Customer created.')","Floating agent shares the active conversation");
 await a.reload();
 await a.wait("!!document.querySelector('.floating-tool-agent')","Agent preference persists through reload");
 await a.wait(position, "Dragged launcher position survives refresh");
 await a.click(".floating-tool-agent");
 await a.wait("document.querySelector('.agent-thread')?.textContent.includes('Customer created.')","Encrypted transcript restored after browser reload");
 await a.screenshot("agent");
 if(a.failures.length) console.log("Observed console messages "+JSON.stringify(a.failures));
}catch(error){
 console.error(error.message);
 for(const a of clients){ console.log("Visible error "+await a.evaluate("document.querySelector('.agent-workspace [role=alert]')?.textContent || ''").catch(()=>''));console.log('Thread '+await a.evaluate("document.querySelector('.agent-workspace')?.innerText?.slice(-3000) || ''")); console.log('Network '+JSON.stringify(a.statuses.filter(row=>JSON.stringify(row).includes('agent')))); await a.screenshot?.("failure"); }
 process.exitCode=1;
}finally{clients.forEach(a=>{console.log("API "+JSON.stringify(a.statuses.filter(row=>row.status>=400)));a.close();}); console.log("Evidence "+output);}

