import assert from "node:assert/strict";
import { browser, clients, login, output, sleep } from "./browser-session.mjs";

async function settings(client) {
  await client.navigate("/settings");
  await client.wait("!!document.querySelector('.settings-rail')", "Settings loaded");
  await client.text(".settings-rail button", "Floating Tools");
  await client.wait("document.querySelector('[aria-label=\"Enable Floating Calculator\"]')?.disabled === false", "Preferences loaded from Laravel and MySQL");
}
async function launcher(client, tool, value) {
  const name = tool === "calculator" ? "Calculator" : "AI Chatbot";
  await client.click('[aria-label="Enable Floating ' + name + '"]');
  await client.wait("!!document.querySelector('.floating-tool-" + tool + "') === " + value, name + " visibility updated");
  await client.wait("!document.querySelector('[aria-label=\"Enable Floating " + name + "\"]').disabled", name + " preference request completed");
}
async function send(client, text, useEnter = false) {
  await client.fill("#message-body", text);
  await client.wait("!document.querySelector('.message-composer button').disabled", "Message composer enabled");
  if (useEnter) {
    await client.evaluate("document.querySelector('#message-body').focus()");
    await client.call("Input.dispatchKeyEvent", { type: "keyDown", key: "Enter", code: "Enter", windowsVirtualKeyCode: 13 });
    await client.call("Input.dispatchKeyEvent", { type: "keyUp", key: "Enter", code: "Enter", windowsVirtualKeyCode: 13 });
  } else {
    await client.click(".message-composer button[type=submit]");
  }
  await client.wait("document.querySelector('.message-history')?.textContent.includes(" + JSON.stringify(text) + ")", "Sent message visible");
}

try {
  const landing = await browser("Local");
  await landing.call("Emulation.setDeviceMetricsOverride", { width: 1366, height: 850, deviceScaleFactor: 1, mobile: false });
  await landing.call("Page.navigate", { url: "http://localhost:3000" });
  await landing.wait("!!document.querySelector('h1') && document.body?.innerText.includes('IntelliRide')", "Actual local landing page rendered");
  await landing.screenshot("landing");

  const admin = await browser("Admin");
  const staff = await browser("Staff");
  await admin.call("Emulation.setDeviceMetricsOverride", { width: 1366, height: 850, deviceScaleFactor: 1, mobile: false });
  await login(admin, "Admin");
  await admin.wait("!!document.querySelector('.ops-kpis')", "Dashboard renders authorised MySQL data");
  await admin.click(".page-help-trigger");
  await admin.wait("!!document.querySelector('.page-help-dialog ol li')", "Dashboard contextual help opened");
  await admin.click(".page-help-dialog button[aria-label='Close help']");
  await settings(admin);
  const expectAgent = process.env.INTELLIRIDE_QA_AGENT === "1";
  await admin.wait("document.querySelector('[aria-label=\"Enable Floating AI Agent\"]').disabled === " + !expectAgent,
    expectAgent ? "Connected Agent is available" : "Unconnected Agent is disabled");
  if (!await admin.evaluate("!!document.querySelector('.floating-tool-calculator')")) await launcher(admin, "calculator", true);
  await launcher(admin, "calculator", false);
  await settings(admin);
  await admin.wait("!document.querySelector('.floating-tool-calculator')", "Disabled preference survives refresh");
  await launcher(admin, "calculator", true);
  if (await admin.evaluate("!!document.querySelector('.floating-tool-chatbot')")) await launcher(admin, "chatbot", false);
  await launcher(admin, "chatbot", true);
  await admin.click(".floating-tool-calculator");
  await admin.wait("!!document.querySelector('.calculator-keys')", "Calculator opens");
  await admin.click(".calculator-keys button[aria-label='7']");
  await admin.click(".calculator-keys button[aria-label='Add']");
  await admin.click(".calculator-keys button[aria-label='8']");
  await admin.click(".calculator-keys button[aria-label='Equals']");
  await admin.wait("document.querySelector('.calculator-display')?.textContent === '15'", "Calculator result is correct");
  await admin.click("[aria-label='Close calculator']");
  const launcherRect = await admin.evaluate("(() => { const r = document.querySelector('.floating-tool-calculator').getBoundingClientRect(); return {x: r.x + 20, y: r.y + 20}; })()");
  for (const gesture of [
    { type: "mousePressed", ...launcherRect, button: "left", buttons: 1, clickCount: 1 },
    { type: "mouseMoved", x: launcherRect.x - 135, y: launcherRect.y - 70, button: "left", buttons: 1 },
    { type: "mouseReleased", x: launcherRect.x - 135, y: launcherRect.y - 70, button: "left", buttons: 0, clickCount: 1 },
  ]) {
    await admin.call("Input.dispatchMouseEvent", gesture);
  }
  await admin.wait("Math.abs(parseFloat(document.querySelector('.floating-tool-calculator').style.left) - " + (launcherRect.x - 155) + ") < 3", "Calculator launcher moved");
  await settings(admin);
  await admin.wait("Math.abs(parseFloat(document.querySelector('.floating-tool-calculator').style.left) - " + (launcherRect.x - 155) + ") < 3", "Calculator position survives reload");
  await admin.text("button", "Reset positions");
  await admin.wait("Math.abs(parseFloat(document.querySelector('.floating-tool-calculator').style.left) - " + (launcherRect.x - 20) + ") < 3", "Reset restores the default position");
  await admin.click("button[title='Sign out']");
  await admin.wait("!!document.querySelector('#login-password')", "Signed out through the UI");
  await login(admin, "Admin");
  await settings(admin);
  await admin.wait("!!document.querySelector('.floating-tool-chatbot')", "Saved chatbot preference survives logout and login");
  await login(staff, "Staff");
  await settings(staff);
  await staff.wait("!document.querySelector('.floating-tool-chatbot')", "Other account has independent preferences");

  await admin.navigate("/messages");
  await admin.wait("!!document.querySelector('[aria-label=\"New conversation\"]')", "Messages opened");
  await admin.click("[aria-label='New conversation']");
  await admin.wait("!!document.querySelector('.message-contact-list button')", "Authorised contact list loaded");
  await admin.evaluate("[...document.querySelectorAll('.message-contact-list button')].find(item => item.textContent.includes('QA Staff')).click()");
  await admin.wait("!!document.querySelector('#message-body') && !document.querySelector('#message-body').disabled", "Conversation started");
  const thread = await admin.evaluate("location.search");
  const stamp = Date.now().toString(36);
  const initial = "Live QA " + stamp + " administrator message";
  const reply = "Live QA " + stamp + " staff reply";
  await send(admin, initial);
  await staff.wait("!!document.querySelector('.notification-count')", "Notification arrived without refresh", 18);
  await staff.click(".notification-menu summary");
  await staff.wait("!!document.querySelector('.notification-popover .notification-items a')", "Notification preview opened");
  await staff.click(".notification-popover .notification-items a");
  await staff.wait("document.querySelector('.message-history')?.textContent.includes(" + JSON.stringify(initial) + ")", "Notification opens the stored conversation");
  await staff.wait("!document.querySelector('.notification-count')", "Viewing the message clears its unread notification", 18);
  await send(staff, reply, true);
  await admin.wait("document.querySelector('.message-history')?.textContent.includes(" + JSON.stringify(reply) + ")", "Reply appeared through polling without refresh", 18);
  await Promise.all([staff.reload(), admin.reload()]);
  await Promise.all([admin, staff].map(client => client.wait("document.querySelector('.message-history')?.textContent.includes(" + JSON.stringify(reply) + ")", "Conversation persisted through refresh")));
  await staff.call("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
  await staff.wait("getComputedStyle(document.querySelector('.message-back')).display !== 'none' && document.documentElement.scrollWidth <= innerWidth", "Mobile conversation controls fit");
  await staff.screenshot("mobile-messages");
  await admin.fill('[aria-label="Search conversations"]', "No user matches this QA query");
  await admin.wait("document.body?.innerText.includes('No matching conversations')", "Conversation search filters the list");
  await admin.fill('[aria-label="Search conversations"]', "QA Staff");
  await admin.wait("!!document.querySelector('.message-conversation-list button')", "Conversation search restores the correct contact");
  const matches = await admin.evaluate("Array.from(document.querySelectorAll('.message-history .message-bubble p')).filter(node => node.textContent === " + JSON.stringify(reply) + ").length");
  assert.equal(matches, 1, "Reply was rendered more than once");
  assert(await admin.evaluate("!!document.querySelector('.message-history time[datetime]')"), "Message timestamps are missing");
  console.log("PASS Admin — Reply is unique and timestamped");
  await staff.navigate("/settings");
  await staff.wait("!!document.querySelector('.settings-rail')", "Staff left the conversation open state");
  await send(admin, "Live QA " + stamp + " notification read one");
  await send(admin, "Live QA " + stamp + " notification read all");
  await staff.wait("Number(document.querySelector('.notification-count')?.textContent) === 2", "Two new notifications counted", 18);
  await staff.click(".notification-menu summary");
  await staff.click(".notification-popover .notification-items li.is-unread button");
  await staff.wait("Number(document.querySelector('.notification-count')?.textContent) === 1", "Individual notification marked read");
  await staff.click(".notification-popover button[title='Mark all as read']");
  await staff.wait("!document.querySelector('.notification-count')", "All notifications marked read");
  await staff.navigate("/notifications");
  await staff.wait("document.querySelectorAll('.notification-page-list li').length >= 3", "Notification history loads after navigation");
  await staff.reload();
  await staff.wait("document.querySelectorAll('.notification-page-list li').length >= 3 && !document.querySelector('.notification-count')", "Notification read state and history persist");

  const observer = await browser("Observer");
  await login(observer, "Observer");
  await observer.navigate("/messages" + thread);
  await observer.wait("document.body?.innerText.includes('This conversation is unavailable')", "Server denies the private conversation to a non-member");
  await observer.navigate("/user-management/manage");
  await observer.wait("document.body?.innerText.includes('Access denied')", "Regular role cannot open user administration");

  if (process.env.INTELLIRIDE_QA_AI === "1") {
    await admin.navigate("/settings");
    await admin.wait("!!document.querySelector('.floating-tool-chatbot')", "Chatbot launcher restored");
    await admin.click(".floating-tool-chatbot");
    await admin.wait("!!document.querySelector('.compact-chat textarea')", "Compact assistant opened");
    await admin.fill(".compact-chat textarea", "In one sentence, when does IntelliRide generate an invoice?");
    await admin.click(".compact-chat form button[type=submit]");
    await admin.wait("!!document.querySelector('.compact-chat .ir-chat-assistant') || !!document.querySelector('.compact-chat .ir-chat-error')", "Real assistant request settled", 55);
    assert(await admin.evaluate("!!document.querySelector('.compact-chat .ir-chat-assistant')"), "Real provider did not return a displayed reply");
    console.log("PASS Admin — Real provider response rendered");
    await admin.click("[aria-label='Minimise chatbot']");
    await admin.wait("!document.querySelector('.compact-chat')", "Compact assistant minimises");
    await admin.click(".floating-tool-chatbot");
    await admin.wait("!!document.querySelector('.compact-chat .ir-chat-assistant')", "Reopened assistant keeps the real response");
    await admin.click("[aria-label='Open full AI Chatbot']");
    await admin.wait("location.pathname === '/ai/chatbot' && !!document.querySelector('.ir-chat-assistant')", "Full assistant retains the same response");
  }
  assert.equal(clients.flatMap(client => client.failures).length, 0, "See browser console observations below.");
  assert.equal(clients.flatMap(client => client.statuses).filter(item => item.status >= 500).length, 0, "Unexpected API server error.");
} catch (error) {
  await Promise.allSettled(clients.map(client => client.screenshot?.("failure")));
  console.error(error.message);
  process.exitCode = 1;
} finally {
  for (const client of clients) {
    if (client.failures.length) console.log(client.name + " console " + JSON.stringify(client.failures.slice(0, 15)));
    const nonOk = client.statuses.filter(item => item.status >= 400);
    console.log(client.name + " API " + JSON.stringify({ requests: client.requests.length, nonOk: nonOk.slice(-20) }));
    client.close();
  }
  console.log("Browser evidence directory " + output);
}
