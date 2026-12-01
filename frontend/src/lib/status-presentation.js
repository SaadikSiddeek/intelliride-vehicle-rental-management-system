import { __iconNode as check } from "lucide-react/dist/esm/icons/circle-check.mjs";
import { __iconNode as minus } from "lucide-react/dist/esm/icons/circle-minus.mjs";
import { __iconNode as deny } from "lucide-react/dist/esm/icons/circle-x.mjs";
import { __iconNode as calendar } from "lucide-react/dist/esm/icons/calendar-check.mjs";
import { __iconNode as clock } from "lucide-react/dist/esm/icons/clock-3.mjs";
import { __iconNode as file } from "lucide-react/dist/esm/icons/file-pen.mjs";
import { __iconNode as car } from "lucide-react/dist/esm/icons/car-front.mjs";
import { __iconNode as arrow } from "lucide-react/dist/esm/icons/arrow-right-left.mjs";
import { __iconNode as undo } from "lucide-react/dist/esm/icons/undo-2.mjs";
import { __iconNode as wallet } from "lucide-react/dist/esm/icons/wallet.mjs";
import { __iconNode as wrench } from "lucide-react/dist/esm/icons/wrench.mjs";
import { __iconNode as alert } from "lucide-react/dist/esm/icons/circle-alert.mjs";
import { __iconNode as other } from "lucide-react/dist/esm/icons/circle-question-mark.mjs";

const groups = [
  ["success", check, ["Active", "Available", "Confirmed", "Completed", "Finalized", "Paid", "Enabled", "Success", "Current"]],
  ["neutral", minus, ["Inactive", "Superseded", "Disabled"]],
  ["neutral", file, ["Draft", "Draft Assessment"]],
  ["info", calendar, ["Booked", "Scheduled"]],
  ["purple", calendar, ["Reserved"]],
  ["info", car, ["Rented", "Ongoing Rental"]],
  ["purple", arrow, ["Converted to Rental", "Refunded"]],
  ["teal", undo, ["Returned"]],
  ["warning", clock, ["Pending", "Pending Review", "Expiring", "Inspection Required", "Cleaning", "Not connected"]],
  ["warning", wallet, ["Partially Paid", "Partial"]],
  ["orange", wrench, ["Maintenance", "Under Maintenance"]],
  ["danger", deny, ["Unavailable", "Out of Service", "Cancelled", "No-show"]],
  ["danger", alert, ["Overdue", "Unpaid", "Failed", "Expired"]],
];
const statuses = new Map(groups.flatMap(([tone, icon, labels]) =>
  labels.map(label => [label.toLowerCase(), { label, tone, icon }]),
));

export function statusPresentation(value) {
  const label = (typeof value === "string" || typeof value === "number") ? String(value).trim() : "";
  return statuses.get(label.toLowerCase()) ?? { label: label || "Unknown", tone: "neutral", icon: other };
}

export const statusIconAttributes = {
  viewBox: "0 0 24 24", width: 13, height: 13, fill: "none", stroke: "currentColor",
  strokeWidth: 2, strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": true,
};

export function createStatusBadge(value) {
  const { label, tone, icon } = statusPresentation(value);
  const badge = document.createElement("span");
  badge.className = "status-badge status-" + tone;
  const makeSvg = (tag, attributes) => {
    const node = document.createElementNS("http://www.w3.org/2000/svg", tag);
    for (const [key, attr] of Object.entries(attributes)) {
      if (key !== "key") node.setAttribute(key === "viewBox" ? key : key.replace(/[A-Z]/g, char => "-" + char.toLowerCase()), attr);
    }
    return node;
  };
  const svg = makeSvg("svg", statusIconAttributes);
  svg.append(...icon.map(([tag, attrs]) => makeSvg(tag, attrs)));
  badge.append(svg, document.createTextNode(label));
  return badge;
}

export const formatStatusCell = cell => createStatusBadge(cell.getValue());
