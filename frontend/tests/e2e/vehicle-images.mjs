import { randomInt } from "node:crypto";
import { writeFile } from "node:fs/promises";
import { join } from "node:path";

if (process.env.INTELLIRIDE_VEHICLE_IMAGE_ISOLATED_QA !== "1") {
  throw new Error("Use a disposable QA database and an isolated registered vehicle photo disk.");
}

const { browser, clients, login, output } = await import("./browser-session.mjs");
const suffix = randomInt(100000, 999999);
const prefix = "QA-PHOTO-" + suffix;
const drawer = ".form-drawer-body";
const saved = 'img[alt="Saved vehicle photograph"]';

let client;
try {
  client = await browser("VehicleImages");
  await login(client, "Admin");
  await client.navigate("/register-vehicle-management/manage");
  await client.wait("document.body.innerText.includes('QA-001')", "Vehicle register loaded");

  const files = [];
  for (const [index, color] of ["#496daa", "#e5a950", "#569873"].entries()) {
    const data = await client.evaluate("(" + ((color) => {
      const canvas = document.createElement("canvas");
      canvas.width = 64; canvas.height = 64;
      const ctx = canvas.getContext("2d");
      ctx.fillStyle = color;
      ctx.fillRect(0, 0, 64, 64);
      return canvas.toDataURL("image/png").split(",")[1];
    }).toString() + ")(" + JSON.stringify(color) + ")");
    const path = join(output, "photo-" + index + ".png");
    await writeFile(path, Buffer.from(data, "base64"));
    files.push(path);
  }

  async function choose(id, label) {
    await client.pointerClick("#" + id);
    await client.wait("[...document.querySelectorAll('.select2__option')].some(node=>node.innerText.trim()===" + JSON.stringify(label) + ")", label + " option loaded");
    await client.text(".select2__option", label);
  }
  async function upload(paths) {
    const { root } = await client.call("DOM.getDocument");
    const { nodeId } = await client.call("DOM.querySelector", { nodeId: root.nodeId, selector: "#registered_vehicle_images" });
    await client.call("DOM.setFileInputFiles", { nodeId, files: paths });
  }
  async function save(label, plate) {
    await client.text("button", label);
    await client.wait("!document.querySelector('.form-drawer-body') && document.body.innerText.includes(" + JSON.stringify(plate) + ")", plate + " saved through the vehicle form", 30);
  }
  async function create(plate, paths) {
    await client.text("button", "Add Vehicle");
    await client.wait("!!document.querySelector('#vehicle_number_plate')", "Registration drawer opened");
    await client.fill("#vehicle_number_plate", plate);
    await choose("category", "Sedan");
    await choose("brand", "QA Brand");
    await choose("model", "QA Model");
    await client.wait("!!document.querySelector('#fuel_type') && !!document.querySelector('#transmission') && !!document.querySelector('#vehicle_daily_rental_rate')", "Model and rate fields ready");
    if (!(await client.evaluate("document.querySelector('#fuel_type').closest('.select2__control')?.innerText.includes('Petrol')"))) await choose("fuel_type", "Petrol");
    if (!(await client.evaluate("document.querySelector('#transmission').closest('.select2__control')?.innerText.includes('Manual')"))) await choose("transmission", "Manual");
    await client.fill("#vehicle_daily_rental_rate", "1200");
    await client.evaluate("(() => {const field=document.querySelector('#vehicle_vehicle_status');field.value='Available';field.dispatchEvent(new Event('change',{bubbles:true}));})()");
    if (paths.length) await upload(paths);
    await client.wait("document.body.innerText.includes(" + JSON.stringify(paths.length + "/10 photos selected") + ")", "Selected photo count is " + paths.length);
    await save("Save Vehicle", plate);
  }
  async function open(plate, count, width = 64) {
    await client.evaluate("(" + ((plate) => {
      const row = [...document.querySelectorAll(".tabulator-row")].find(el => el.innerText.includes(plate));
      if (!row) throw new Error("Missing " + plate);
      row.querySelector('button[aria-label="Edit vehicle"]').click();
    }).toString() + ")(" + JSON.stringify(plate) + ")");
    await client.wait("document.querySelector('#vehicle_number_plate')?.value === " + JSON.stringify(plate), "Reopened " + plate);
    await client.wait("(() => {const images=[...document.querySelectorAll(" + JSON.stringify(saved) + ")];return images.length===" + count + " && images.every(img=>img.complete&&img.naturalWidth===" + width + ");})()", "All " + count + " saved images are decoded by Chrome");
  }

  await create(prefix + "-NONE", []);
  await create(prefix + "-ONE", files.slice(0, 1));
  await create(prefix + "-MULTI", files.slice(0, 2));
  await open(prefix + "-MULTI", 2);
  await client.evaluate("document.querySelector('#registered_vehicle_images').scrollIntoView({block:'center'})");
  await client.screenshot("stored-photos");
  const before = await client.evaluate("[...document.querySelectorAll(" + JSON.stringify(saved) + ")].map(img=>img.src)");
  await client.text(drawer + " button", "Remove");
  await upload(files.slice(2));
  await save("Update Vehicle", prefix + "-MULTI");
  await open(prefix + "-MULTI", 2);
  await client.wait("document.querySelector(" + JSON.stringify(saved) + ").complete", "Replacement photos reloaded");
  const stale = await fetch(before[0]);
  if (stale.status !== 404) throw new Error("Removed image is still served");
  console.log("PASS Removed photo URL returns 404");
  await client.evaluate("document.querySelector('#registered_vehicle_images').scrollIntoView({block:'center'})");
  await client.screenshot("replacement");
  const largePhoto = await client.evaluate("(" + (() => {
    const canvas = document.createElement("canvas");
    canvas.width = 700; canvas.height = 700;
    const ctx = canvas.getContext("2d");
    const pixels = ctx.createImageData(700, 700);
    for (let offset = 0; offset < pixels.data.length; offset += 4) {
      pixels.data[offset] = Math.random() * 256;
      pixels.data[offset + 1] = Math.random() * 256;
      pixels.data[offset + 2] = Math.random() * 256;
      pixels.data[offset + 3] = 255;
    }
    ctx.putImageData(pixels, 0, 0);
    return canvas.toDataURL("image/png").split(",")[1];
  }).toString() + ")()");
  const bytes = Buffer.from(largePhoto, "base64");
  if (bytes.length > 2 * 1024 * 1024 || bytes.length * 10 <= 8 * 1024 * 1024) {
    throw new Error("Large photo fixture must exercise the former 8 MiB aggregate limit.");
  }
  const largeFiles = [];
  for (let index = 0; index < 10; index++) {
    const path = join(output, "large-photo-" + index + ".png");
    await writeFile(path, bytes);
    largeFiles.push(path);
  }
  await client.text("button", "Cancel");
  await client.wait("!document.querySelector('.form-drawer-body')", "Edit drawer closed");
  await create(prefix + "-TEN", largeFiles);
  await open(prefix + "-TEN", 10, 700);
  console.log("PASS Ten actual PNG files, " + (bytes.length * 10) + " aggregate bytes, uploaded and reopened");

  if (client.statuses.some(({status})=>status>=500) || client.failures.length) throw new Error(JSON.stringify({api:client.statuses.filter(({status})=>status>=400),console:client.failures}));
  console.log("Vehicle QA marker " + prefix);
} catch (error) {
  if (client) {
    console.error(await client.evaluate("document.querySelector('.form-drawer-body')?.innerText.slice(-2500) || document.body.innerText.slice(-1500)").catch(()=> ""));
    await client.screenshot("failure").catch(()=>{});
  }
  throw error;
} finally {
  console.log("Browser evidence " + output);
  clients.forEach(client=>client.close());
}
