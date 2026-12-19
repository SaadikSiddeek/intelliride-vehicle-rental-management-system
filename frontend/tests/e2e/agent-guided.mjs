import { randomUUID } from "node:crypto";
import { browser, clients, login, output } from "./browser-session.mjs";

if (process.env.INTELLIRIDE_AGENT_ISOLATED_QA !== "1") throw Error("Use the isolated synthetic IntelliRide QA database.");

const date = offset => new Intl.DateTimeFormat("sv-SE", { timeZone: "Asia/Colombo", dateStyle: "short" }).format(new Date(Date.now() + offset * 86400000));
const marker = "Agent guided QA " + randomUUID().slice(0, 8);
let a;
try {
  a = await browser("GuidedAgent");
  await a.call("Emulation.setDeviceMetricsOverride", { width: 1366, height: 850, deviceScaleFactor: 1, mobile: false });
  await login(a, "Admin");
  await a.navigate("/ai/agent");
  const text = (selector, fragment) => `document.querySelector(${JSON.stringify(selector)})?.innerText.includes(${JSON.stringify(fragment)})`;
  const visible = selector => `!!document.querySelector(${JSON.stringify(selector)})`;
  const last = fragment => `Array.from(document.querySelectorAll('.agent-timeline > article.agent')).at(-1)?.innerText.includes(${JSON.stringify(fragment)})`;
  const ask = async (message, expected) => {
    await a.fill(".agent-composer textarea", message);
    await a.wait("document.querySelector('.agent-composer button')?.disabled === false", "Composer ready for the next request");
    await a.click(".agent-composer button");
    await a.wait(last(expected) + " && document.querySelector('.agent-composer textarea')?.value === ''", message, 85);
  };
  const select = (selector, value) => a.evaluate(`((selector, value) => {
    const element = document.querySelector(selector);
    Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, "value").set.call(element, value);
    element.dispatchEvent(new Event("change", { bubbles: true }));
  })(${JSON.stringify(selector)}, ${JSON.stringify(value)})`);
  const picker = (selector, value) => a.evaluate(`document.querySelector(${JSON.stringify(selector)})._flatpickr.setDate(${JSON.stringify(value)}, true)`);
  const choose = async (selector, value, name) => {
    const target = `${selector} .select2__control`;
    await a.pointerClick(target);
    await a.wait(`Array.from(document.querySelectorAll(${JSON.stringify(selector + ' .select2__option')})).some(node => node.innerText.includes(${JSON.stringify(value)}))`, name);
    await a.evaluate(`Array.from(document.querySelectorAll(${JSON.stringify(selector + ' .select2__option')})).find(node => node.innerText.includes(${JSON.stringify(value)})).click()`);
  };
  await a.wait(text(".agent-workspace", "Agent ready"), "Connected to Laravel, FastAPI and Ollama");
  await ask("How do I give you a return date?", "using the calendar");
  await ask("Show me payments between two dates", "Choose report filters");
  const range = 'form[aria-label="Choose report filters"]';
  await a.text(range + " button", "Generate report");
  await a.wait(text(range, "Choose a start date."), "Missing date gets field-level guidance");
  await a.pointerClick(range + ' input[aria-label="From date"]');
  await a.wait(visible(".flatpickr-calendar.open"), "Opens the real calendar");
  await picker(range + ' input[aria-label="From date"]', date(-7));
  await a.call("Input.dispatchKeyEvent", { type: "keyDown", key: "Escape", code: "Escape", windowsVirtualKeyCode: 27 });
  await picker(range + ' input[aria-label="To date"]', date(0));
  await select(range + ' select[name="payment_method"]', "cash");
  await a.text(range + " button", "Generate report");
  await a.wait(text(".agent-message > .agent-report", "Collected rental payments"), "Runs the payment report from selected dates and method");
  await a.screenshot("payments");
  await ask("Generate a report between two dates", "Choose report filters");

  await ask("Check availability pickup tomorrow at ten and return the following afternoon", "Choose the pickup");
  const window = 'form[aria-label="Check vehicle availability"]';
  await picker(window + ' input[aria-label="Pickup date and time"]', date(10) + "T11:00");
  await picker(window + ' input[aria-label="Expected return date and time"]', date(11) + "T11:00");
  await a.text(window + " button", "Check availability");
  await a.wait("document.querySelector('.agent-message > .agent-report h3')?.innerText === 'Available vehicles' && " + text(".agent-message > .agent-report", "QA-AGENT-02"), "Selected calendar window returns the real available vehicle");

  await ask("Who currently has the QA Brand QA Model?", "Several vehicles match");
  const vehicleChoice = 'form[aria-label="Choose a vehicle"]';
  await a.wait(text(vehicleChoice, "QA-001") + " && " + text(vehicleChoice, "QA-AGENT-02"), "The Agent offers both matching real vehicles");
  const selected = await a.evaluate(`Array.from(document.querySelector(${JSON.stringify(vehicleChoice + " select")}).options).find(option=>option.textContent.includes('QA-001'))?.value`);
  await select(vehicleChoice + " select", selected);
  await a.text(vehicleChoice + " button", "Find vehicle");
  await a.wait(last("no active rental") + " && " + text(".agent-message > .agent-report", "Inspection Required"), "Selected vehicle shows its actual status without a fabricated renter");
  await ask("Create a booking for tomorrow", "draft booking");
  const booking = ".agent-booking-form";
  await a.wait(visible(booking), "Opens a booking form in the conversation");
  await a.wait(`Array.from(document.querySelectorAll('${booking} input')).some(input=>input.value === ${JSON.stringify(date(1))})`, "Tomorrow is prefilled in Sri Lanka time");
  await a.text(booking + " button", "Review draft booking");
  await a.wait(text(booking, "Choose an active customer."), "Booking highlights the missing customer");
  await choose(booking + " > div:nth-of-type(1)", "QA", "Loads actual customer options");
  await picker(booking + ' input[placeholder="Select date"]', date(10));
  await a.fill(booking + ' input[type="time"]', "11:00");
  await picker(booking + ' input[placeholder="Select date and time"]', date(11) + "T11:00");
  await choose(booking + " > div:nth-of-type(4)", "QA-AGENT-02", "Loads available vehicles for the schedule");
  await choose(booking + " > div:nth-of-type(5)", "QA Agent Daily", "Loads the actual vehicle package");
  await a.fill(booking + ' textarea[name="notes"]', marker);
  await a.text(booking + " button", "Review draft booking");
  const confirmation = 'section[aria-label="Confirm draft booking"]';
  await a.wait(text(confirmation, "Rental total"), "Shows the server quote before saving");
  await a.screenshot("draft-preview");
  await a.text(confirmation + " button", "Edit details");
  await a.wait(visible(booking), "Editing restores the in-chat booking form");
  await a.wait(`document.querySelector('${booking} textarea').value === ${JSON.stringify(marker)}`, "Editing preserves entered notes");
  await a.text(booking + " button", "Review draft booking");
  await a.wait(visible(confirmation), "Quotes again after editing");
  await a.text(confirmation + " button", "Confirm and save draft");
  await a.wait(last("Draft booking created."), "Persists the confirmed draft in MySQL");
  const code = await a.evaluate("document.querySelector('.agent-action-summary') && Array.from(document.querySelectorAll('.agent-action-summary')).at(-1)?.innerText.match(/BKG-[0-9]+/)?.[0]");
  if (!code) throw Error("Missing saved booking reference");
  await ask("Show bookings from " + date(10) + " to " + date(11), "Booking History");
  await a.wait(text(".agent-message > .agent-report", code), "The live booking report contains the saved draft");
  await a.reload();
  await a.wait(text(".agent-thread", code), "Saved booking and reports survive reload");
  await a.screenshot("saved");
  const unexpected = a.statuses.filter(row => row.status >= 400 && row.status !== 422);
  if (unexpected.length || a.failures.length) throw Error(JSON.stringify({ unexpected, console: a.failures }));
} catch (error) {
  console.error(error.message);
  if (a) {
    console.log(await a.evaluate("document.querySelector('.agent-workspace')?.innerText.slice(-3600) || ''").catch(() => ""));
    await a.screenshot("failure").catch(() => {});
  }
  process.exitCode = 1;
} finally {
  for (const client of clients) client.close();
  console.log("Evidence " + output);
}
