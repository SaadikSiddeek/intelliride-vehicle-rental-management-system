import { spawn } from "node:child_process";
import { mkdtemp, readFile, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join } from "node:path";

const accountsPath = process.env.INTELLIRIDE_QA_ACCOUNTS;
if (!accountsPath) throw new Error("Set INTELLIRIDE_QA_ACCOUNTS to the isolated fixture account file.");
const credentials = JSON.parse(await readFile(accountsPath, "utf8"));
for (const role of ["Admin", "Staff", "Observer"]) {
  const account = credentials[role];
  if (!account?.email?.endsWith("@intelliride-qa.example.test") || !account.password) {
    throw new Error("Only synthetic IntelliRide QA accounts are supported.");
  }
}
const web = process.env.INTELLIRIDE_QA_WEB || "http://localhost:5173";
const api = process.env.INTELLIRIDE_QA_API || "http://localhost:8001";
if (![web, api].every(value => ["localhost", "127.0.0.1"].includes(new URL(value).hostname))) {
  throw new Error("The browser regression requires loopback-only QA endpoints.");
}
const chrome = process.env.CHROME_PATH || "C:/Program Files/Google/Chrome/Application/chrome.exe";
const output = await mkdtemp(join(tmpdir(), "intelliride-browser-qa-"));
const clients = [];
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

async function eventually(check, seconds = 15) {
  const deadline = Date.now() + seconds * 1000;
  while (Date.now() < deadline) {
    try { if (await check()) return; } catch (error) {
      if (!String(error.message).includes("context")) throw error;
    }
    await sleep(170);
  }
  throw new Error("Timed out after " + seconds + " seconds");
}

async function browser(name, { acceptDialog = () => false } = {}) {
  const profile = join(output, name);
  const child = spawn(chrome, ["--headless=new", "--disable-gpu", "--no-first-run", "--no-default-browser-check", "--remote-debugging-port=0", "--user-data-dir=" + profile, "about:blank"], { windowsHide: true, stdio: "ignore" });
  const client = { name, close: () => child.kill(), failures: [], statuses: [], requests: [] };
  clients.push(client);
  let port;
  await eventually(async () => {
    try { port = (await readFile(join(profile, "DevToolsActivePort"), "utf8")).split(/\r?\n/)[0]; return true; } catch { return false; }
  });
  const [tab] = (await (await fetch("http://127.0.0.1:" + port + "/json/list")).json()).filter(target => target.type === "page");
  const socket = new WebSocket(tab.webSocketDebuggerUrl);
  client.close = () => { socket.close(); child.kill(); };
  await new Promise((resolve, reject) => { socket.addEventListener("open", resolve, { once: true }); socket.addEventListener("error", reject, { once: true }); });
  let sequence = 0;
  const waiting = new Map();
  socket.onmessage = event => {
    const data = JSON.parse(event.data);
    if (data.method === "Page.javascriptDialogOpening") {
      void call("Page.handleJavaScriptDialog", { accept: acceptDialog(data.params.message) });
    }
    if (data.method === "Runtime.exceptionThrown") client.failures.push("Uncaught exception: " + data.params.exceptionDetails.text);
    if (data.method === "Runtime.consoleAPICalled" && ["error", "warning"].includes(data.params.type)) {
      client.failures.push((client.path || "") + " " + data.params.type + ": " + data.params.args.map(arg => (typeof arg.value === "string" ? arg.value : arg.type)).join(" ").slice(0, 220));
    }
    if (data.method === "Network.responseReceived" && data.params.response.url.startsWith(api + "/api/")) {
      const { status, url } = data.params.response;
      const path = new URL(url).pathname;
      client.statuses.push({ status, path: path.replace(/ir1\.[^/]+/g, "{id}") });
    }
    if (data.method === "Network.requestWillBeSent" && data.params.request.url.startsWith(api + "/api/")) {
      const { method, url } = data.params.request;
      const path = new URL(url).pathname.replace(/ir1\.[^/]+/g, "{id}");
      client.requests.push({ method, path });
    }
    if (data.id && waiting.has(data.id)) { waiting.get(data.id)(data); waiting.delete(data.id); }
  };
  const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    const timer = setTimeout(() => {
      waiting.delete(id);
      reject(new Error("Browser did not respond to " + method));
    }, 10000);
    waiting.set(id, data => {
      clearTimeout(timer);
      if (data.error) reject(new Error(data.error.message));
      else resolve(data.result);
    });
    try {
      socket.send(JSON.stringify({ id, method, params }));
    } catch (error) {
      clearTimeout(timer);
      waiting.delete(id);
      reject(error);
    }
  });
  await call("Runtime.enable");
  await call("Network.enable");
  await call("Page.enable");
  const evaluate = async expression => {
    const result = await call("Runtime.evaluate", { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description ?? result.exceptionDetails.text);
    return result.result.value;
  };
  Object.assign(client, {
    evaluate, call,
    reload: async () => {
      const timeOrigin = await evaluate("performance.timeOrigin");
      await call("Page.reload");
      await eventually(async () => (await evaluate("performance.timeOrigin")) !== timeOrigin);
    },
    navigate: path => { client.path = path; return call("Page.navigate", { url: web + path }); },
    click: selector => evaluate("document.querySelector(" + JSON.stringify(selector) + ").click()"),
    pointerClick: async selector => {
      const query = "document.querySelector(" + JSON.stringify(selector) + ")";
      await eventually(() => evaluate("Boolean(" + query + ")"));
      await evaluate(query + ".scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'instant' })");
      const hitTest = "(" + (selector => {
        const target = document.querySelector(selector);
        if (!target) return null;
        const box = target.getBoundingClientRect();
        const x = (box.left + box.right) / 2;
        const y = (box.top + box.bottom) / 2;
        return target.contains(document.elementFromPoint(x, y)) ? { x, y } : null;
      }).toString() + ")(" + JSON.stringify(selector) + ")";
      let point;
      await eventually(async () => { point = await evaluate(hitTest); return Boolean(point); });
      await call("Input.dispatchMouseEvent", { type: "mouseMoved", ...point });
      await call("Input.dispatchMouseEvent", { type: "mousePressed", ...point, button: "left", buttons: 1, clickCount: 1 });
      await call("Input.dispatchMouseEvent", { type: "mouseReleased", ...point, button: "left", buttons: 0, clickCount: 1 });
    },
    text: (selector, label) => evaluate("(" + ((selector, label) => {
      const node = [...document.querySelectorAll(selector)].find(item => item.textContent.trim() === label);
      if (!node) throw new Error("Missing control: " + label);
      node.click();
    }).toString() + ")(" + JSON.stringify(selector) + "," + JSON.stringify(label) + ")"),
    fill: (selector, value) => evaluate("(" + ((selector, value) => {
      const field = document.querySelector(selector);
      const proto = field instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
      Object.getOwnPropertyDescriptor(proto, "value").set.call(field, value);
      field.dispatchEvent(new Event("input", { bubbles: true }));
    }).toString() + ")(" + JSON.stringify(selector) + "," + JSON.stringify(value) + ")"),
    wait: async (expression, label, seconds) => {
      try { await eventually(() => evaluate(expression), seconds); }
      catch (error) { throw new Error(name + ": " + label + " (" + error.message + ")"); }
      console.log("PASS " + name + " — " + label);
    },
    screenshot: async label => {
      const shot = await call("Page.captureScreenshot", { format: "png" });
      await writeFile(join(output, name + "-" + label + ".png"), Buffer.from(shot.data, "base64"));
    },
  });
  return client;
}

async function login(client, role) {
  await client.navigate("/login");
  await client.wait("!!document.querySelector('#login-email')", "Login form opened");
  await client.fill("#login-email", credentials[role].email);
  await client.fill("#login-password", credentials[role].password);
  await client.click("form button[type=submit]");
  await client.wait("!!document.querySelector('.app-header')", "Password login succeeded");
}

export { browser, clients, login, output, sleep };
