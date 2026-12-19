import { randomInt } from "node:crypto";
import { readdir, readFile } from "node:fs/promises";
import { join } from "node:path";

if (process.env.INTELLIRIDE_AGENT_ISOLATED_QA !== "1" || !process.env.INTELLIRIDE_QA_ACCOUNTS) {
  throw new Error("Set INTELLIRIDE_AGENT_ISOLATED_QA=1 and provide accounts for an isolated test database.");
}

const { browser, clients, login, output, sleep } = await import("./browser-session.mjs");
const workspace = ".agent-workspace";
const report = ".agent-message > .agent-report";
const suffix = randomInt(1000000, 9999999);

try {
  const admin = await browser("Analytics");
  await login(admin, "Admin");
  await admin.navigate("/ai/agent");
  await admin.wait("document.body.textContent.includes('Agent ready')", "Agent online");
  await admin.pointerClick(workspace + " .page-help-trigger");
  await admin.wait("!!document.querySelector('.page-help-dialog')", "Contextual Agent help opens");
  await admin.pointerClick(".page-help-dialog [aria-label='Close help']");
  const checkReport = (visible, label) => admin.wait(
    "Array.from(document.querySelectorAll(" + JSON.stringify(report) + ")).at(-1)?.innerText.includes(" + JSON.stringify(visible) + ")",
    label, 55,
  );
  const send = async message => {
    await admin.fill(".agent-composer textarea", message);
    await admin.wait("!!document.querySelector('.agent-composer button:enabled')", "Message ready to send");
    await admin.pointerClick(".agent-composer button");
  };

  await send("Which customer has generated the highest revenue?");
  await checkReport("Recognized Revenue", "Live customer revenue ranking displays");
  await admin.pointerClick(report + " td button");
  await checkReport("RNT-", "Ranked customer opens the associated rental history");

  await send("Show customers who have rented QA Brand vehicles");
  await checkReport("Brand is QA Brand", "The named brand is the only requested filter");
  await checkReport("2 rows", "Both matching customers appear in the live cohort");

  await send("Break down collected payments by transmission and payment method");
  await checkReport("Rental Cash Received", "Collected payments grouped by the two requested dimensions");
  await checkReport("9,500", "The cash receipt total matches the seeded payment");
  await admin.call("Page.setDownloadBehavior", { behavior: "allow", downloadPath: output });
  await admin.text(report + " button", "Download CSV");
  let csv;
  for (let attempt = 0; attempt < 60 && !csv; attempt += 1) {
    await sleep(200);
    csv = (await readdir(output)).find(file => file.endsWith(".csv"));
  }
  const contents = csv ? await readFile(join(output, csv), "utf8") : "";
  if (!contents.includes("Transmission") || !contents.includes("Payment method") || !contents.includes("9500")) {
    throw new Error("The downloaded report is missing the expected columns or amount.");
  }
  console.log("PASS Analytics — CSV contains the live grouped payment");

  await send("Compare recognized revenue this month versus last month");
  await checkReport("Month", "Monthly comparison displays");
  await checkReport("18,500", "Monthly recognized revenue reflects both invoices");
  await admin.call("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
  await admin.wait("document.querySelector('.agent-composer').getBoundingClientRect().bottom <= innerHeight", "Report keeps the composer visible on mobile");
  await admin.evaluate("document.querySelector('.agent-thread').scrollTop = document.querySelector('.agent-thread').scrollHeight");
  await admin.screenshot("report-mobile");
  await admin.call("Emulation.clearDeviceMetricsOverride");

  for (const [name, verb] of [["fuel type", "Add a new"], ["transmission type", "Create a"], ["vehicle feature", "Add a new"], ["vehicle category", "Create a"]]) {
    const value = "QA " + name + " " + suffix;
    await send(verb + " " + name + " called " + value);
    const form = "form[aria-label='New " + name + "']";
    await admin.wait("!!document.querySelector(" + JSON.stringify(form) + ")", "Shows the " + name + " form", 55);
    await admin.wait("document.querySelector(" + JSON.stringify(form + " input") + ")?.value === " + JSON.stringify(value), "Preserves " + name + " text");
    await admin.pointerClick(form + " button[type=submit]");
    const confirmation = "[aria-label='Confirm " + name + " creation']";
    await admin.wait("!!document.querySelector(" + JSON.stringify(confirmation) + ")", "Previews " + name + " before saving");
    const success = name[0].toUpperCase() + name.slice(1) + " created.";
    await admin.text(confirmation + " button", "Confirm and create");
    await admin.wait("document.querySelector(" + JSON.stringify(workspace) + ")?.textContent.includes(" + JSON.stringify(success) + ")", "Confirms the " + name + " save");
  }
  await admin.reload();
  await admin.wait("document.body.textContent.includes('Vehicle category created.')", "Saved conversation restores report and confirmation history", 35);
  if (admin.failures.length || admin.statuses.some(({ status }) => status >= 500)) {
    throw new Error(JSON.stringify({ console: admin.failures, requests: admin.statuses.filter(({ status }) => status >= 500) }));
  }
} catch (error) {
  for (const client of clients) {
    await client.screenshot("failure").catch(() => {});
    console.error(client.name, await client.evaluate("document.querySelector('.agent-workspace')?.innerText.slice(-1800)").catch(() => ""));
  }
  throw error;
} finally {
  console.log("Browser evidence: " + output);
  clients.forEach(client => client.close());
}
